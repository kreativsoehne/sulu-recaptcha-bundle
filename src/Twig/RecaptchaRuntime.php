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

namespace KreativSoehne\SuluRecaptchaBundle\Twig;

use KreativSoehne\SuluRecaptchaBundle\Config\RecaptchaConfiguration;
use Symfony\Component\Asset\Packages;
use Symfony\Contracts\Service\ResetInterface;
use Twig\Extension\RuntimeExtensionInterface;

/**
 * Prints the loader script. Doing it from the form theme keeps projects from
 * having to remember a tag in the layout, and the once-per-request guard makes
 * several protected forms on one page harmless.
 */
final class RecaptchaRuntime implements ResetInterface, RuntimeExtensionInterface
{
    /**
     * Path below the public directory, filled by "assets:install".
     */
    public const SCRIPT_PATH = 'bundles/sulurecaptcha/recaptcha.js';

    private bool $printed = false;

    public function __construct(
        private readonly RecaptchaConfiguration $config,
        private readonly ?Packages $packages = null,
    ) {
    }

    public function isActive(): bool
    {
        return $this->config->isActive();
    }

    public function scriptTag(): string
    {
        if ($this->printed || !$this->config->isActive()) {
            return '';
        }

        $this->printed = true;

        return \sprintf(
            '<script defer src="%s"></script>',
            \htmlspecialchars($this->scriptUrl(), \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8'),
        );
    }

    public function reset(): void
    {
        $this->printed = false;
    }

    private function scriptUrl(): string
    {
        return $this->packages instanceof Packages
            ? $this->packages->getUrl(self::SCRIPT_PATH)
            : '/' . self::SCRIPT_PATH;
    }
}
