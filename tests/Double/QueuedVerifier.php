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

use KreativSoehne\SuluRecaptchaBundle\Verification\RecaptchaVerifierInterface;
use KreativSoehne\SuluRecaptchaBundle\Verification\VerificationResult;

/**
 * Hands out prepared results and records what it was asked, so a test can check
 * both the decision and which secret was used for it.
 */
final class QueuedVerifier implements RecaptchaVerifierInterface
{
    /**
     * @var list<array{secret: string, token: string}>
     */
    public array $calls = [];

    /**
     * @var list<VerificationResult>
     */
    private array $results;

    public function __construct(VerificationResult ...$results)
    {
        $this->results = \array_values($results);
    }

    public function verify(string $secret, string $token): VerificationResult
    {
        $this->calls[] = ['secret' => $secret, 'token' => $token];

        return \array_shift($this->results) ?? VerificationResult::unavailable('no result queued');
    }
}
