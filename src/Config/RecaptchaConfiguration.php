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

namespace KreativSoehne\SuluRecaptchaBundle\Config;

/**
 * The settings of the bundle as one object, so form type, validator and Twig
 * runtime read the same answers instead of each juggling container parameters.
 *
 * The object is immutable. Settings maintained per website branch in the backend
 * do not change it, they produce a copy through "withOverrides()".
 */
final readonly class RecaptchaConfiguration
{
    private LoadingMode $loading;

    private MissingTokenBehaviour $onMissingToken;

    private BadgeVisibility $badge;

    /**
     * @param array<string, float> $thresholds score thresholds per action
     * @param string $loading value of a LoadingMode case
     */
    public function __construct(
        private bool $enabled,
        private string $v3SiteKey,
        private string $v3Secret,
        private string $v2SiteKey,
        private string $v2Secret,
        private float $defaultThreshold,
        private array $thresholds,
        string $loading,
        private string $consentEvent,
        string $onMissingToken,
        string $badge = BadgeVisibility::DEFAULT_VALUE,
    ) {
        $this->loading = LoadingMode::from($loading);
        $this->onMissingToken = MissingTokenBehaviour::from($onMissingToken);
        $this->badge = BadgeVisibility::from($badge);
    }

    /**
     * A copy with the values of a single website branch laid over it. Everything
     * that is null or empty there keeps what the configuration files say, so a
     * branch can override the keys alone and inherit the rest.
     */
    public function withOverrides(
        ?bool $enabled = null,
        ?string $v3SiteKey = null,
        ?string $v3Secret = null,
        ?string $v2SiteKey = null,
        ?string $v2Secret = null,
        ?float $defaultThreshold = null,
    ): self {
        return new self(
            enabled: $enabled ?? $this->enabled,
            v3SiteKey: $this->orKeep($v3SiteKey, $this->v3SiteKey),
            v3Secret: $this->orKeep($v3Secret, $this->v3Secret),
            v2SiteKey: $this->orKeep($v2SiteKey, $this->v2SiteKey),
            v2Secret: $this->orKeep($v2Secret, $this->v2Secret),
            defaultThreshold: $defaultThreshold ?? $this->defaultThreshold,
            thresholds: $this->thresholds,
            loading: $this->loading->value,
            consentEvent: $this->consentEvent,
            onMissingToken: $this->onMissingToken->value,
            badge: $this->badge->value,
        );
    }

    private function orKeep(?string $value, string $fallback): string
    {
        $value = null !== $value ? \trim($value) : '';

        return '' !== $value ? $value : $fallback;
    }

    /**
     * Whether the bundle takes part at all. Without a v3 key pair there is
     * nothing to check, and an unconfigured project should get a working form
     * rather than a broken one.
     */
    public function isActive(): bool
    {
        return $this->enabled && '' !== $this->v3SiteKey && '' !== $this->v3Secret;
    }

    /**
     * Whether the borderline case can escalate to the v2 checkbox. Without a v2
     * key pair a low score has no second chance, so the submission passes and
     * the rate limiting of the project carries it.
     */
    public function hasChallenge(): bool
    {
        return '' !== $this->v2SiteKey && '' !== $this->v2Secret;
    }

    /**
     * The threshold that applies to an action: what the form itself asks for
     * wins, then the configured value for that action, then the default.
     */
    public function thresholdFor(string $action, ?float $override = null): float
    {
        return $override ?? $this->thresholds[$action] ?? $this->defaultThreshold;
    }

    public function getV3SiteKey(): string
    {
        return $this->v3SiteKey;
    }

    public function getV3Secret(): string
    {
        return $this->v3Secret;
    }

    public function getV2SiteKey(): string
    {
        return $this->v2SiteKey;
    }

    public function getV2Secret(): string
    {
        return $this->v2Secret;
    }

    public function getLoading(): LoadingMode
    {
        return $this->loading;
    }

    public function getConsentEvent(): string
    {
        return $this->consentEvent;
    }

    public function getOnMissingToken(): MissingTokenBehaviour
    {
        return $this->onMissingToken;
    }

    public function getBadge(): BadgeVisibility
    {
        return $this->badge;
    }
}
