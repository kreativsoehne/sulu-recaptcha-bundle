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

namespace KreativSoehne\SuluRecaptchaBundle\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * The keys of one website branch, maintained in the backend.
 *
 * Every field may stay empty. What is empty here keeps whatever the
 * configuration files of the project say, so a branch can override the keys
 * alone.
 */
#[ORM\Entity]
#[ORM\Table(name: 'ks_recaptcha_settings')]
#[ORM\UniqueConstraint(name: 'ks_recaptcha_settings_webspace', columns: ['webspace_key'])]
class RecaptchaSettings
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\Column(name: 'enabled', type: 'boolean')]
    private bool $enabled = true;

    #[ORM\Column(name: 'v3_site_key', type: 'string', length: 255, nullable: true)]
    private ?string $v3SiteKey = null;

    #[ORM\Column(name: 'v3_secret', type: 'string', length: 255, nullable: true)]
    private ?string $v3Secret = null;

    #[ORM\Column(name: 'v2_site_key', type: 'string', length: 255, nullable: true)]
    private ?string $v2SiteKey = null;

    #[ORM\Column(name: 'v2_secret', type: 'string', length: 255, nullable: true)]
    private ?string $v2Secret = null;

    #[ORM\Column(name: 'threshold', type: 'float', nullable: true)]
    private ?float $threshold = null;

    public function __construct(
        #[ORM\Column(name: 'webspace_key', type: 'string', length: 191)]
        private string $webspaceKey,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getWebspaceKey(): string
    {
        return $this->webspaceKey;
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function setEnabled(bool $enabled): void
    {
        $this->enabled = $enabled;
    }

    public function getV3SiteKey(): ?string
    {
        return $this->v3SiteKey;
    }

    public function setV3SiteKey(?string $v3SiteKey): void
    {
        $this->v3SiteKey = $this->normalize($v3SiteKey);
    }

    public function getV3Secret(): ?string
    {
        return $this->v3Secret;
    }

    public function setV3Secret(?string $v3Secret): void
    {
        $this->v3Secret = $this->normalize($v3Secret);
    }

    public function getV2SiteKey(): ?string
    {
        return $this->v2SiteKey;
    }

    public function setV2SiteKey(?string $v2SiteKey): void
    {
        $this->v2SiteKey = $this->normalize($v2SiteKey);
    }

    public function getV2Secret(): ?string
    {
        return $this->v2Secret;
    }

    public function setV2Secret(?string $v2Secret): void
    {
        $this->v2Secret = $this->normalize($v2Secret);
    }

    public function getThreshold(): ?float
    {
        return $this->threshold;
    }

    public function setThreshold(?float $threshold): void
    {
        $this->threshold = $threshold;
    }

    private function normalize(?string $value): ?string
    {
        $value = \trim((string) $value);

        return '' !== $value ? $value : null;
    }
}
