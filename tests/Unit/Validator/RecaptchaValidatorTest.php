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

namespace KreativSoehne\SuluRecaptchaBundle\Tests\Unit\Validator;

use KreativSoehne\SuluRecaptchaBundle\Config\RecaptchaConfiguration;
use KreativSoehne\SuluRecaptchaBundle\Config\StaticConfigurationProvider;
use KreativSoehne\SuluRecaptchaBundle\Tests\Double\QueuedVerifier;
use KreativSoehne\SuluRecaptchaBundle\Tests\Double\Result;
use KreativSoehne\SuluRecaptchaBundle\Validator\Constraints\Recaptcha;
use KreativSoehne\SuluRecaptchaBundle\Validator\Constraints\RecaptchaValidator;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Test\ConstraintValidatorTestCase;

/**
 * @extends ConstraintValidatorTestCase<RecaptchaValidator>
 */
final class RecaptchaValidatorTest extends ConstraintValidatorTestCase
{
    private const CHALLENGE_MESSAGE = 'Bitte bestätige noch kurz, dass du kein Roboter bist.';
    private const CHALLENGE_FAILED_MESSAGE = 'Die Bestätigung hat nicht geklappt. Bitte versuche es noch einmal.';
    private const CONSENT_MESSAGE = 'Zum Absenden brauchst du den Spam-Schutz. Bitte erlaube reCAPTCHA in den Datenschutz-Einstellungen.';
    private const UNVERIFIABLE_MESSAGE = 'Die Prüfung ist gerade nicht möglich. Bitte versuche es in einem Moment noch einmal.';

    private QueuedVerifier $verifier;

    private RecaptchaConfiguration $config;

    protected function setUp(): void
    {
        $this->verifier = new QueuedVerifier();
        $this->config = $this->configuration();

        parent::setUp();
    }

    public function testAGoodScorePasses(): void
    {
        $this->useVerifier(new QueuedVerifier(Result::score(0.9, 'contact')));

        $this->validator->validate(['v3' => 'token', 'v2' => ''], new Recaptcha(action: 'contact'));

        $this->assertNoViolation();
        $this->assertSame('v3-secret', $this->verifier->calls[0]['secret']);
    }

    public function testAScoreExactlyOnTheThresholdPasses(): void
    {
        $this->useVerifier(new QueuedVerifier(Result::score(0.5, 'contact')));

        $this->validator->validate(['v3' => 'token', 'v2' => ''], new Recaptcha(action: 'contact'));

        $this->assertNoViolation();
    }

    public function testALowScoreAsksForTheCheckboxInsteadOfRejecting(): void
    {
        $this->useVerifier(new QueuedVerifier(Result::score(0.2, 'contact')));

        $this->validator->validate(['v3' => 'token', 'v2' => ''], new Recaptcha(action: 'contact'));

        $this->buildViolation(self::CHALLENGE_MESSAGE)
            ->setCode(Recaptcha::CHALLENGE_REQUIRED_ERROR)
            ->assertRaised();
    }

    public function testTheThresholdOfTheFormWinsOverTheConfiguredOne(): void
    {
        $this->useVerifier(new QueuedVerifier(Result::score(0.2, 'contact')));

        $this->validator->validate(['v3' => 'token', 'v2' => ''], new Recaptcha(threshold: 0.1, action: 'contact'));

        $this->assertNoViolation();
    }

    public function testTheConfiguredThresholdOfAnActionWinsOverTheDefault(): void
    {
        $this->config = $this->configuration(thresholds: ['domain_search' => 0.2]);
        $this->useVerifier(new QueuedVerifier(Result::score(0.3, 'domain_search')));

        $this->validator->validate(['v3' => 'token', 'v2' => ''], new Recaptcha(action: 'domain_search'));

        $this->assertNoViolation();
    }

    public function testAnActionMismatchAsksForTheCheckbox(): void
    {
        $this->useVerifier(new QueuedVerifier(Result::score(0.9, 'newsletter')));

        $this->validator->validate(['v3' => 'token', 'v2' => ''], new Recaptcha(action: 'contact'));

        $this->buildViolation(self::CHALLENGE_MESSAGE)
            ->setCode(Recaptcha::CHALLENGE_REQUIRED_ERROR)
            ->assertRaised();
    }

    public function testAnExpiredTokenAsksForTheCheckbox(): void
    {
        $this->useVerifier(new QueuedVerifier(Result::rejected(['timeout-or-duplicate'])));

        $this->validator->validate(['v3' => 'token', 'v2' => ''], new Recaptcha(action: 'contact'));

        $this->buildViolation(self::CHALLENGE_MESSAGE)
            ->setCode(Recaptcha::CHALLENGE_REQUIRED_ERROR)
            ->assertRaised();
    }

    public function testAValidCheckboxAnswerPassesAndTheScoreIsNotAskedFor(): void
    {
        $this->useVerifier(new QueuedVerifier(Result::success()));

        $this->validator->validate(['v3' => 'token', 'v2' => 'challenge-token'], new Recaptcha(action: 'contact'));

        $this->assertNoViolation();
        $this->assertCount(1, $this->verifier->calls);
        $this->assertSame('v2-secret', $this->verifier->calls[0]['secret']);
        $this->assertSame('challenge-token', $this->verifier->calls[0]['token']);
    }

    public function testAWrongCheckboxAnswerIsTheOnlyRejection(): void
    {
        $this->useVerifier(new QueuedVerifier(Result::rejected(['invalid-input-response'])));

        $this->validator->validate(['v3' => 'token', 'v2' => 'challenge-token'], new Recaptcha(action: 'contact'));

        $this->buildViolation(self::CHALLENGE_FAILED_MESSAGE)
            ->setCode(Recaptcha::CHALLENGE_FAILED_ERROR)
            ->assertRaised();
    }

    public function testAnUnreachableEndpointLetsTheSubmissionThrough(): void
    {
        $this->useVerifier(new QueuedVerifier(Result::unavailable()));

        $this->validator->validate(['v3' => 'token', 'v2' => ''], new Recaptcha(action: 'contact'));

        $this->assertNoViolation();
    }

    public function testAnUnreachableEndpointAlsoLetsACheckboxAnswerThrough(): void
    {
        $this->useVerifier(new QueuedVerifier(Result::unavailable()));

        $this->validator->validate(['v3' => 'token', 'v2' => 'challenge-token'], new Recaptcha(action: 'contact'));

        $this->assertNoViolation();
    }

    public function testAMissingTokenPassesByDefault(): void
    {
        $this->validator->validate(['v3' => '', 'v2' => ''], new Recaptcha(action: 'contact'));

        $this->assertNoViolation();
        $this->assertSame([], $this->verifier->calls);
    }

    public function testAMissingTokenCanAskForTheCheckboxInstead(): void
    {
        $this->config = $this->configuration(onMissingToken: 'challenge');
        $this->useVerifier(new QueuedVerifier());

        $this->validator->validate(['v3' => '', 'v2' => ''], new Recaptcha(action: 'contact'));

        $this->buildViolation(self::CHALLENGE_MESSAGE)
            ->setCode(Recaptcha::CHALLENGE_REQUIRED_ERROR)
            ->assertRaised();
    }

    public function testWithRejectAMissingTokenKeepsTheSubmissionOut(): void
    {
        $this->config = $this->configuration(onMissingToken: 'reject');
        $this->useVerifier(new QueuedVerifier());

        $this->validator->validate(['v3' => '', 'v2' => ''], new Recaptcha(action: 'contact'));

        $this->buildViolation(self::CONSENT_MESSAGE)
            ->setCode(Recaptcha::CONSENT_REQUIRED_ERROR)
            ->assertRaised();
    }

    /**
     * A project that submits nothing unchecked cannot have a mode in which an
     * outage at Google opens the door again.
     */
    public function testWithRejectAnUnreachableEndpointKeepsTheSubmissionOut(): void
    {
        $this->config = $this->configuration(onMissingToken: 'reject');
        $this->useVerifier(new QueuedVerifier(Result::unavailable()));

        $this->validator->validate(['v3' => 'token', 'v2' => ''], new Recaptcha(action: 'contact'));

        $this->buildViolation(self::UNVERIFIABLE_MESSAGE)
            ->setCode(Recaptcha::UNVERIFIABLE_ERROR)
            ->assertRaised();
    }

    public function testWithRejectAnUncheckableCheckboxAnswerIsNotEnoughEither(): void
    {
        $this->config = $this->configuration(onMissingToken: 'reject');
        $this->useVerifier(new QueuedVerifier(Result::unavailable()));

        $this->validator->validate(['v3' => 'token', 'v2' => 'challenge-token'], new Recaptcha(action: 'contact'));

        $this->buildViolation(self::UNVERIFIABLE_MESSAGE)
            ->setCode(Recaptcha::UNVERIFIABLE_ERROR)
            ->assertRaised();
    }

    /**
     * Without v2 keys the borderline case has nothing to escalate to. Under
     * "reject" it must not become a pass all the same.
     */
    public function testWithRejectALowScoreWithoutCheckboxKeysIsRejected(): void
    {
        $this->config = $this->configuration(v2SiteKey: '', v2Secret: '', onMissingToken: 'reject');
        $this->useVerifier(new QueuedVerifier(Result::score(0.1, 'contact')));

        $this->validator->validate(['v3' => 'token', 'v2' => ''], new Recaptcha(action: 'contact'));

        $this->buildViolation(self::CHALLENGE_FAILED_MESSAGE)
            ->setCode(Recaptcha::CHALLENGE_FAILED_ERROR)
            ->assertRaised();
    }

    public function testWithRejectAGoodScoreStillPasses(): void
    {
        $this->config = $this->configuration(onMissingToken: 'reject');
        $this->useVerifier(new QueuedVerifier(Result::score(0.9, 'contact')));

        $this->validator->validate(['v3' => 'token', 'v2' => ''], new Recaptcha(action: 'contact'));

        $this->assertNoViolation();
    }

    public function testWithoutAConfiguredCheckboxALowScoreStillPasses(): void
    {
        $this->config = $this->configuration(v2SiteKey: '', v2Secret: '');
        $this->useVerifier(new QueuedVerifier(Result::score(0.1, 'contact')));

        $this->validator->validate(['v3' => 'token', 'v2' => ''], new Recaptcha(action: 'contact'));

        $this->assertNoViolation();
    }

    /**
     * Without configured checkbox keys no widget can appear, so a submitted v2
     * field must not take over the decision. It would be a dead end nobody
     * could resolve.
     */
    public function testAnUnsolicitedCheckboxAnswerIsIgnoredWithoutV2Keys(): void
    {
        $this->config = self::configuration(v2SiteKey: '', v2Secret: '');
        $this->useVerifier(new QueuedVerifier(Result::score(0.9, 'contact')));

        $this->validator->validate(['v3' => 'token', 'v2' => 'untergeschoben'], new Recaptcha(action: 'contact'));

        $this->assertNoViolation();
        $this->assertSame('v3-secret', $this->verifier->calls[0]['secret']);
    }

    public function testAnInactiveBundleChecksNothing(): void
    {
        $this->config = $this->configuration(enabled: false);
        $this->useVerifier(new QueuedVerifier());

        $this->validator->validate(['v3' => 'token', 'v2' => 'challenge-token'], new Recaptcha(action: 'contact'));

        $this->assertNoViolation();
        $this->assertSame([], $this->verifier->calls);
    }

    public function testAMissingV3KeyPairSwitchesTheBundleOff(): void
    {
        $this->config = $this->configuration(v3Secret: '');
        $this->useVerifier(new QueuedVerifier());

        $this->validator->validate(['v3' => 'token', 'v2' => ''], new Recaptcha(action: 'contact'));

        $this->assertNoViolation();
        $this->assertSame([], $this->verifier->calls);
    }

    public function testAPlainStringCountsAsTheScoreToken(): void
    {
        $this->useVerifier(new QueuedVerifier(Result::score(0.9, 'contact')));

        $this->validator->validate('token', new Recaptcha(action: 'contact'));

        $this->assertNoViolation();
        $this->assertSame('token', $this->verifier->calls[0]['token']);
    }

    public function testAnEmptySubmissionIsTreatedAsAMissingToken(): void
    {
        $this->validator->validate(null, new Recaptcha(action: 'contact'));

        $this->assertNoViolation();
        $this->assertSame([], $this->verifier->calls);
    }

    public function testAForeignConstraintIsRefused(): void
    {
        $this->expectException(UnexpectedTypeException::class);

        $this->validator->validate('token', new class extends Constraint {});
    }

    protected function createValidator(): RecaptchaValidator
    {
        return new RecaptchaValidator($this->verifier, new StaticConfigurationProvider($this->config));
    }

    /**
     * Rebuilds the validator after a test has changed verifier or configuration.
     */
    private function useVerifier(QueuedVerifier $verifier): void
    {
        $this->verifier = $verifier;
        $this->validator = $this->createValidator();
        $this->validator->initialize($this->context);
    }

    /**
     * @param array<string, float> $thresholds
     */
    private function configuration(
        bool $enabled = true,
        string $v3Secret = 'v3-secret',
        string $v2SiteKey = 'v2-site-key',
        string $v2Secret = 'v2-secret',
        array $thresholds = [],
        string $onMissingToken = 'pass',
    ): RecaptchaConfiguration {
        return new RecaptchaConfiguration(
            enabled: $enabled,
            v3SiteKey: 'v3-site-key',
            v3Secret: $v3Secret,
            v2SiteKey: $v2SiteKey,
            v2Secret: $v2Secret,
            defaultThreshold: 0.5,
            thresholds: $thresholds,
            loading: 'on_interaction',
            consentEvent: 'sulu-recaptcha:consent',
            onMissingToken: $onMissingToken,
        );
    }
}
