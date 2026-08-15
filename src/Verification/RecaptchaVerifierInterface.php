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

interface RecaptchaVerifierInterface
{
    /**
     * Checks a token against the siteverify endpoint. Never throws: an
     * unreachable endpoint comes back as an unavailable result, and the caller
     * decides what that means.
     *
     * The secret is passed in because v3 and v2 are separate registrations at
     * Google with separate key pairs.
     */
    public function verify(string $secret, string $token): VerificationResult;
}
