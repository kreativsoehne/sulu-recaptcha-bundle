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

namespace KreativSoehne\SuluRecaptchaBundle\Validator\Constraints;

use Symfony\Component\Validator\Constraint;

/**
 * Checks the reCAPTCHA answers of a submission.
 *
 * There is no violation for "score too low". A borderline score asks for the v2
 * checkbox, and only a demanded checkbox that is missing or wrong keeps the
 * submission out. Both states are separate error codes, because the form type
 * has to recognise them to render the checkbox on the next attempt.
 */
#[\Attribute(\Attribute::TARGET_PROPERTY | \Attribute::TARGET_METHOD | \Attribute::IS_REPEATABLE)]
final class Recaptcha extends Constraint
{
    /** The score was not enough; the visitor has to tick the v2 checkbox. */
    public const CHALLENGE_REQUIRED_ERROR = 'e0a4f0e1-4a6f-4b2b-9a3e-2d1c8f7b5a10';

    /** A v2 answer was sent along but Google did not accept it. */
    public const CHALLENGE_FAILED_ERROR = '7b2c9d31-8f45-4c6a-b0d2-6e9a3f18c742';

    /** No token at all, and the project does not let those through. */
    public const CONSENT_REQUIRED_ERROR = 'd4f6a2b8-3c17-4e59-8b0a-5f2d9c4e1b63';

    /** A token was there, but the check could not be carried out. */
    public const UNVERIFIABLE_ERROR = '9c3e5a17-6b24-4d8f-a1c0-7e5b2d9f4a86';

    /** Action reported to Google when a form does not name its own. */
    public const DEFAULT_ACTION = 'form';

    protected const ERROR_NAMES = [
        self::CHALLENGE_REQUIRED_ERROR => 'CHALLENGE_REQUIRED_ERROR',
        self::CHALLENGE_FAILED_ERROR => 'CHALLENGE_FAILED_ERROR',
        self::CONSENT_REQUIRED_ERROR => 'CONSENT_REQUIRED_ERROR',
        self::UNVERIFIABLE_ERROR => 'UNVERIFIABLE_ERROR',
    ];

    /** The action this form reports to Google; also the key of the threshold. */
    public string $action = self::DEFAULT_ACTION;

    public string $challengeMessage = 'Bitte bestätige noch kurz, dass du kein Roboter bist.';

    public string $challengeFailedMessage = 'Die Bestätigung hat nicht geklappt. Bitte versuche es noch einmal.';

    public string $consentRequiredMessage = 'Zum Absenden brauchst du den Spam-Schutz. Bitte erlaube reCAPTCHA in den Datenschutz-Einstellungen.';

    public string $unverifiableMessage = 'Die Prüfung ist gerade nicht möglich. Bitte versuche es in einem Moment noch einmal.';

    /**
     * @param string[]|null $groups
     */
    public function __construct(
        /** Overrides the threshold configured for the action. */
        public ?float $threshold = null,
        ?string $action = null,
        ?string $challengeMessage = null,
        ?string $challengeFailedMessage = null,
        ?string $consentRequiredMessage = null,
        ?string $unverifiableMessage = null,
        ?array $groups = null,
        mixed $payload = null,
    ) {
        parent::__construct([], $groups, $payload);
        $this->action = $action ?? $this->action;
        $this->challengeMessage = $challengeMessage ?? $this->challengeMessage;
        $this->challengeFailedMessage = $challengeFailedMessage ?? $this->challengeFailedMessage;
        $this->consentRequiredMessage = $consentRequiredMessage ?? $this->consentRequiredMessage;
        $this->unverifiableMessage = $unverifiableMessage ?? $this->unverifiableMessage;
    }

    /**
     * Whether this error code means the v2 checkbox has to be rendered.
     */
    public static function demandsChallenge(?string $code): bool
    {
        return self::CHALLENGE_REQUIRED_ERROR === $code || self::CHALLENGE_FAILED_ERROR === $code;
    }
}
