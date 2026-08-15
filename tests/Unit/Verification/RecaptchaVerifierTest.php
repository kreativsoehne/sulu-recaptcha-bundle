<?php

declare(strict_types=1);

/*
 * This file is part of the kreativsoehne/sulu-recaptcha-bundle package.
 *
 * (c) Kreativ&Söhne GmbH
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace KreativSoehne\SuluRecaptchaBundle\Tests\Unit\Verification;

use KreativSoehne\SuluRecaptchaBundle\Verification\RecaptchaVerifier;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class RecaptchaVerifierTest extends TestCase
{
    public function testSecretAndTokenAreSentAsFormFields(): void
    {
        $httpClient = new MockHttpClient(static function (string $method, string $url, array $options): MockResponse {
            self::assertSame('POST', $method);
            self::assertSame(RecaptchaVerifier::DEFAULT_VERIFY_URL, $url);
            self::assertIsString($options['body']);
            self::assertStringContainsString('secret=v3-secret', $options['body']);
            self::assertStringContainsString('response=the-token', $options['body']);

            return new MockResponse((string) \json_encode([
                'success' => true,
                'score' => 0.9,
                'action' => 'contact',
                'hostname' => 'www.example.com',
            ]));
        });

        $result = $this->verifier($httpClient)->verify('v3-secret', 'the-token');

        $this->assertTrue($result->success);
        $this->assertFalse($result->unavailable);
        $this->assertEqualsWithDelta(0.9, $result->score, \PHP_FLOAT_EPSILON);
        $this->assertSame('contact', $result->action);
        $this->assertSame('www.example.com', $result->hostname);
    }

    public function testTheVisitorIpIsNeverSentAlong(): void
    {
        $httpClient = new MockHttpClient(static function (string $method, string $url, array $options): MockResponse {
            self::assertIsString($options['body']);
            self::assertStringNotContainsString('remoteip', $options['body']);

            return new MockResponse((string) \json_encode(['success' => true, 'score' => 0.9]));
        });

        $this->verifier($httpClient)->verify('v3-secret', 'the-token');
    }

    public function testErrorCodesAreKept(): void
    {
        $httpClient = new MockHttpClient(new MockResponse((string) \json_encode([
            'success' => false,
            'error-codes' => ['timeout-or-duplicate'],
        ])));

        $result = $this->verifier($httpClient)->verify('v3-secret', 'the-token');

        $this->assertFalse($result->success);
        $this->assertFalse($result->unavailable);
        $this->assertSame(['timeout-or-duplicate'], $result->errorCodes);
        $this->assertTrue($result->isTokenExpiredOrUsed());
        $this->assertFalse($result->isConfigurationFailure());
    }

    public function testAWrongSecretIsRecognisedAsAConfigurationFailure(): void
    {
        $httpClient = new MockHttpClient(new MockResponse((string) \json_encode([
            'success' => false,
            'error-codes' => ['invalid-input-secret'],
        ])));

        $this->assertTrue($this->verifier($httpClient)->verify('wrong', 'the-token')->isConfigurationFailure());
    }

    public function testANetworkErrorEndsAsUnavailableInsteadOfRejected(): void
    {
        $httpClient = new MockHttpClient(static function (): MockResponse {
            throw new TransportException('Connection timed out.');
        });

        $result = $this->verifier($httpClient)->verify('v3-secret', 'the-token');

        $this->assertTrue($result->unavailable);
        $this->assertFalse($result->success);
        $this->assertSame('Connection timed out.', $result->unavailableReason);
    }

    public function testAnErrorStatusEndsAsUnavailable(): void
    {
        $httpClient = new MockHttpClient(new MockResponse('nope', ['http_code' => 503]));

        $result = $this->verifier($httpClient)->verify('v3-secret', 'the-token');

        $this->assertTrue($result->unavailable);
        $this->assertSame('siteverify answered with HTTP 503', $result->unavailableReason);
    }

    public function testAResponseThatIsNotJsonEndsAsUnavailable(): void
    {
        $httpClient = new MockHttpClient(new MockResponse('<html>service down</html>'));

        $this->assertTrue($this->verifier($httpClient)->verify('v3-secret', 'the-token')->unavailable);
    }

    public function testNoRequestIsSentWithoutSecretOrToken(): void
    {
        $httpClient = new MockHttpClient(static function (): MockResponse {
            self::fail('No request must be sent without secret and token.');
        });

        $verifier = $this->verifier($httpClient);

        $this->assertSame(['missing-input-secret'], $verifier->verify('', 'the-token')->errorCodes);
        $this->assertSame(['missing-input-response'], $verifier->verify('v3-secret', '')->errorCodes);
    }

    public function testTheConfiguredTimeoutIsPassedOn(): void
    {
        $httpClient = new MockHttpClient(static function (string $method, string $url, array $options): MockResponse {
            self::assertSame(2.5, $options['timeout']);
            self::assertSame(2.5, $options['max_duration']);

            return new MockResponse((string) \json_encode(['success' => true, 'score' => 0.9]));
        });

        (new RecaptchaVerifier($httpClient, RecaptchaVerifier::DEFAULT_VERIFY_URL, 2.5))->verify('v3-secret', 'the-token');
    }

    private function verifier(HttpClientInterface $httpClient): RecaptchaVerifier
    {
        return new RecaptchaVerifier($httpClient);
    }
}
