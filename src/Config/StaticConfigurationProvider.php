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
 * Hands out one fixed set of settings. That is the whole story for a project
 * with a single website branch and keys in the configuration files.
 */
final readonly class StaticConfigurationProvider implements RecaptchaConfigurationProviderInterface
{
    public function __construct(
        private RecaptchaConfiguration $configuration,
    ) {
    }

    public function current(): RecaptchaConfiguration
    {
        return $this->configuration;
    }
}
