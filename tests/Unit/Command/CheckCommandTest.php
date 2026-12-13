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
    public function testItShowsWhatIsConfiguredAndThatGoogleAnswers(): void
    {
        $tester = $this->execute(new QueuedVerifier(Result::rejected(['invalid-input-response'])));

        $this->assertSame(Command::SUCCESS, $tester->getStatusCode());
        $this->assertStringContainsString('Konfigurationsdateien', $tester->getDisplay());
        $this->assertStringContainsString('vollständig', $tester->getDisplay());
        $this->assertStringContainsString('antwortet', $tester->getDisplay());
    }

    /**
     * The whole point of the closing note: nobody may read a green command as
     * proof that the secrets are right.
     */
    public function testItSaysPlainlyThatASecretCannotBeProvenHere(): void
    {
        $display = $this->execute(new QueuedVerifier(Result::rejected(['invalid-input-response'])))->getDisplay();

        $this->assertStringContainsString('nicht feststellen', $display);
        $this->assertStringContainsString('token_invalid', $display);
    }

    public function testAHalfKeyPairFailsTheCommand(): void
    {
        $tester = $this->execute(
            new QueuedVerifier(Result::rejected(['invalid-input-response'])),
            $this->configuration(v3Secret: ''),
        );

        $this->assertSame(Command::FAILURE, $tester->getStatusCode());
        $this->assertStringContainsString('Secret fehlt', $tester->getDisplay());
        $this->assertStringContainsString('halb gepflegt', $tester->getDisplay());
    }

    public function testAnEmptyPairIsNoError(): void
    {
        $tester = $this->execute(
            new QueuedVerifier(Result::rejected(['invalid-input-response'])),
            $this->configuration(v2SiteKey: '', v2Secret: ''),
        );

        $this->assertSame(Command::SUCCESS, $tester->getStatusCode());
        $this->assertStringContainsString('leer', $tester->getDisplay());
    }

    public function testAnUnreachableEndpointIsAWarningAndNoFailure(): void
    {
        $tester = $this->execute(new QueuedVerifier(Result::unavailable()));

        $this->assertSame(Command::SUCCESS, $tester->getStatusCode());
        $this->assertStringContainsString('nicht erreichbar', $tester->getDisplay());
    }

    public function testAnInactiveBundleIsReportedAsSuch(): void
    {
        $tester = $this->execute(
            new QueuedVerifier(Result::rejected(['invalid-input-response'])),
            $this->configuration(enabled: false),
        );

        $this->assertStringContainsString('nein', $tester->getDisplay());
    }

    /**
     * Der Widerspruch, den vorher niemand sah: Die Checkbox ist verlangt, aber
     * nicht zu haben, und damit geht jede Einsendung ohne Token durch.
     */
    public function testChallengeOnMissingTokenWithoutCheckboxKeysFailsTheCommand(): void
    {
        $tester = $this->execute(
            new QueuedVerifier(Result::rejected(['invalid-input-response'])),
            $this->configuration(v2SiteKey: '', v2Secret: '', onMissingToken: 'challenge'),
        );

        $this->assertSame(Command::FAILURE, $tester->getStatusCode());
        $this->assertStringContainsString('keine Wirkung', $tester->getDisplay());
    }

    public function testChallengeOnMissingTokenWithCheckboxKeysIsFine(): void
    {
        $tester = $this->execute(
            new QueuedVerifier(Result::rejected(['invalid-input-response'])),
            $this->configuration(onMissingToken: 'challenge'),
        );

        $this->assertSame(Command::SUCCESS, $tester->getStatusCode());
        $this->assertStringNotContainsString('keine Wirkung', $tester->getDisplay());
    }

    /**
     * Ohne den Schalter ist ein fehlendes v2-Paar der dokumentierte Normalfall:
     * Der Grenzbereich lässt durch, das steht so im README.
     */
    public function testWithoutTheSwitchMissingCheckboxKeysAreNoComplaint(): void
    {
        $tester = $this->execute(
            new QueuedVerifier(Result::rejected(['invalid-input-response'])),
            $this->configuration(v2SiteKey: '', v2Secret: ''),
        );

        $this->assertSame(Command::SUCCESS, $tester->getStatusCode());
        $this->assertStringNotContainsString('keine Wirkung', $tester->getDisplay());
    }

    private function execute(QueuedVerifier $verifier, ?RecaptchaConfiguration $config = null): CommandTester
    {
        $tester = new CommandTester(new CheckCommand($verifier, $config ?? $this->configuration()));
        $tester->execute([]);

        return $tester;
    }

    private function configuration(
        bool $enabled = true,
        string $v3Secret = 'v3-secret',
        string $v2SiteKey = 'v2-site-key',
        string $v2Secret = 'v2-secret',
        string $onMissingToken = 'pass',
    ): RecaptchaConfiguration {
        return new RecaptchaConfiguration(
            enabled: $enabled,
            v3SiteKey: 'v3-site-key',
            v3Secret: $v3Secret,
            v2SiteKey: $v2SiteKey,
            v2Secret: $v2Secret,
            defaultThreshold: 0.5,
            thresholds: [],
            loading: 'on_interaction',
            consentEvent: 'sulu-recaptcha:consent',
            onMissingToken: $onMissingToken,
        );
    }
}
