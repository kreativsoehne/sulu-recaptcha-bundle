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

/**
 * The answer of the siteverify endpoint.
 *
 * "Unavailable" is deliberately a third state next to success and rejection:
 * a failed request says nothing about the visitor, and treating it as a
 * rejection would lock everyone out whenever Google has a bad day.
 */
final readonly class VerificationResult
{
    /**
     * @param string[] $errorCodes error codes as returned by Google
     */
    private function __construct(
        public bool $success,
        public ?float $score,
        public ?string $action,
        public ?string $hostname,
        public array $errorCodes,
        public bool $unavailable,
        public ?string $unavailableReason,
    ) {
    }

    /**
     * The endpoint could not be asked: timeout, network error, error status or a
     * body that is not the documented JSON.
     */
    public static function unavailable(string $reason): self
    {
        return new self(false, null, null, null, [], true, $reason);
    }

    /**
     * Rejected without asking, because a required input was missing.
     *
     * @param string[] $errorCodes
     */
    public static function rejected(array $errorCodes): self
    {
        return new self(false, null, null, null, $errorCodes, false, null);
    }

    /**
     * @param array<array-key, mixed> $data decoded siteverify response
     */
    public static function fromResponse(array $data): self
    {
        $errorCodes = [];

        if (\is_array($data['error-codes'] ?? null)) {
            foreach ($data['error-codes'] as $code) {
                if (\is_string($code)) {
                    $errorCodes[] = $code;
                }
            }
        }

        $score = $data['score'] ?? null;
        $action = $data['action'] ?? null;
        $hostname = $data['hostname'] ?? null;

        return new self(
            true === ($data['success'] ?? false),
            \is_int($score) || \is_float($score) ? (float) $score : null,
            \is_string($action) && '' !== $action ? $action : null,
            \is_string($hostname) && '' !== $hostname ? $hostname : null,
            $errorCodes,
            false,
            null,
        );
    }

    /**
     * Whether Google says the token itself is unusable: expired, already used or
     * malformed. Those are everyday cases on a slow form, not an attack.
     */
    public function isTokenExpiredOrUsed(): bool
    {
        return \in_array('timeout-or-duplicate', $this->errorCodes, true);
    }

    /**
     * Whether the failure points at the installation rather than the visitor.
     */
    public function isConfigurationFailure(): bool
    {
        foreach (['invalid-input-secret', 'missing-input-secret', 'bad-request'] as $code) {
            if (\in_array($code, $this->errorCodes, true)) {
                return true;
            }
        }

        return false;
    }
}
