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

namespace KreativSoehne\SuluRecaptchaBundle\Verification;

use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpClientExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Checks tokens server side. The visitor IP is deliberately not sent along:
 * it is optional for Google and would hand over one more personal datum for a
 * marginal gain in score accuracy.
 */
final readonly class RecaptchaVerifier implements RecaptchaVerifierInterface
{
    public const DEFAULT_VERIFY_URL = 'https://www.google.com/recaptcha/api/siteverify';

    private LoggerInterface $logger;

    public function __construct(
        private HttpClientInterface $httpClient,
        private string $verifyUrl = self::DEFAULT_VERIFY_URL,
        private float $timeout = 5.0,
        ?LoggerInterface $logger = null,
    ) {
        $this->logger = $logger ?? new NullLogger();
    }

    public function verify(string $secret, string $token): VerificationResult
    {
        if ('' === $secret) {
            return VerificationResult::rejected(['missing-input-secret']);
        }

        if ('' === $token) {
            return VerificationResult::rejected(['missing-input-response']);
        }

        try {
            $response = $this->httpClient->request('POST', $this->verifyUrl, [
                'body' => ['secret' => $secret, 'response' => $token],
                'timeout' => $this->timeout,
                'max_duration' => $this->timeout,
            ]);

            $statusCode = $response->getStatusCode();
            $body = $response->getContent(false);
        } catch (HttpClientExceptionInterface $exception) {
            return $this->unavailable($exception->getMessage());
        }

        if ($statusCode >= 400) {
            return $this->unavailable('siteverify answered with HTTP ' . $statusCode);
        }

        $data = \json_decode($body, true);

        if (!\is_array($data)) {
            return $this->unavailable('siteverify answered with a body that is not JSON');
        }

        return VerificationResult::fromResponse($data);
    }

    private function unavailable(string $reason): VerificationResult
    {
        $this->logger->warning('reCAPTCHA verification could not be carried out.', ['reason' => $reason]);

        return VerificationResult::unavailable($reason);
    }
}
