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

namespace KreativSoehne\SuluRecaptchaBundle\Tests\Double;

use KreativSoehne\SuluRecaptchaBundle\Verification\VerificationResult;

/**
 * Short names for the answers of the siteverify endpoint, so the tests read as
 * decisions and not as JSON.
 */
final class Result
{
    public static function score(float $score, string $action): VerificationResult
    {
        return VerificationResult::fromResponse([
            'success' => true,
            'score' => $score,
            'action' => $action,
            'hostname' => 'www.example.com',
        ]);
    }

    /**
     * The v2 checkbox answers without a score.
     */
    public static function success(): VerificationResult
    {
        return VerificationResult::fromResponse([
            'success' => true,
            'hostname' => 'www.example.com',
        ]);
    }

    /**
     * @param string[] $errorCodes
     */
    public static function rejected(array $errorCodes): VerificationResult
    {
        return VerificationResult::fromResponse([
            'success' => false,
            'error-codes' => $errorCodes,
        ]);
    }

    public static function unavailable(): VerificationResult
    {
        return VerificationResult::unavailable('Connection timed out.');
    }
}
