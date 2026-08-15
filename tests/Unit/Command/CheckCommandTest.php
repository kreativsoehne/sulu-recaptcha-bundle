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

namespace KreativSoehne\SuluRecaptchaBundle\Tests\Unit\Command;

use KreativSoehne\SuluRecaptchaBundle\Command\CheckCommand;
use KreativSoehne\SuluRecaptchaBundle\Config\RecaptchaConfiguration;
use KreativSoehne\SuluRecaptchaBundle\Tests\Double\QueuedVerifier;
use KreativSoehne\SuluRecaptchaBundle\Tests\Double\Result;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class CheckCommandTest extends TestCase
{
    public function testAnAcceptedSecretIsRecognisedByTheAnswerAboutTheToken(): void
    {
        // Google complains about the token, not about the secret. That is the
        // whole check: the secret got through.
        $verifier = new QueuedVerifier(
            Result::rejected(['invalid-input-response']),
            Result::rejected(['invalid-input-response']),
        );

        $tester = $this->execute($verifier);

        $this->assertSame(Command::SUCCESS, $tester->getStatusCode());
        $this->assertStringContainsString('v3: Secret akzeptiert', $tester->getDisplay());
        $this->assertStringContainsString('v2: Secret akzeptiert', $tester->getDisplay());
    }

    public function testAWrongSecretFailsTheCommand(): void
    {
        $verifier = new QueuedVerifier(
            Result::rejected(['invalid-input-secret']),
            Result::rejected(['invalid-input-response']),
        );

        $tester = $this->execute($verifier);

        $this->assertSame(Command::FAILURE, $tester->getStatusCode());
        $this->assertStringContainsString('Secret abgelehnt', $tester->getDisplay());
    }

    public function testAnUnreachableGoogleIsAWarningAndNoFailure(): void
    {
        $tester = $this->execute(new QueuedVerifier(Result::unavailable(), Result::unavailable()));

        $this->assertSame(Command::SUCCESS, $tester->getStatusCode());
        $this->assertStringContainsString('nicht erreichbar', $tester->getDisplay());
    }

    public function testAnUnconfiguredBundleSaysSoInsteadOfAskingGoogle(): void
    {
        $verifier = new QueuedVerifier();
        $tester = $this->execute($verifier, $this->configuration(v3Secret: ''));

        $this->assertSame(Command::SUCCESS, $tester->getStatusCode());
        $this->assertStringContainsString('Kein v3-Schlüsselpaar', $tester->getDisplay());
        $this->assertSame([], $verifier->calls);
    }

    public function testAMissingCheckboxPairIsPointedOut(): void
    {
        $verifier = new QueuedVerifier(Result::rejected(['invalid-input-response']));
        $tester = $this->execute($verifier, $this->configuration(v2Secret: ''));

        $this->assertStringContainsString('Kein v2-Schlüsselpaar', $tester->getDisplay());
        $this->assertCount(1, $verifier->calls);
    }

    private function execute(QueuedVerifier $verifier, ?RecaptchaConfiguration $config = null): CommandTester
    {
        $tester = new CommandTester(new CheckCommand($verifier, $config ?? $this->configuration()));
        $tester->execute([]);

        return $tester;
    }

    private function configuration(
        string $v3Secret = 'v3-secret',
        string $v2Secret = 'v2-secret',
    ): RecaptchaConfiguration {
        return new RecaptchaConfiguration(
            enabled: true,
            v3SiteKey: 'v3-site-key',
            v3Secret: $v3Secret,
            v2SiteKey: 'v2-site-key',
            v2Secret: $v2Secret,
            defaultThreshold: 0.5,
            thresholds: [],
            loading: 'on_interaction',
            consentEvent: 'sulu-recaptcha:consent',
            onMissingToken: 'pass',
        );
    }
}
