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

use KreativSoehne\SuluRecaptchaBundle\Entity\RecaptchaSettings;
use KreativSoehne\SuluRecaptchaBundle\Repository\RecaptchaSettingsRepository;
use KreativSoehne\SuluRecaptchaBundle\Webspace\CurrentWebspaceResolver;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Lays the settings of the current website branch over those of the
 * configuration files.
 *
 * The lookup runs once per request. A database that cannot answer, most often a
 * migration that has not run yet, must never take a contact form down with it,
 * so the failure is logged and the configuration files carry the request.
 */
final class WebspaceConfigurationProvider implements RecaptchaConfigurationProviderInterface, ResetInterface
{
    private readonly LoggerInterface $logger;

    private ?RecaptchaConfiguration $resolved = null;

    public function __construct(
        private readonly RecaptchaConfiguration $defaults,
        private readonly CurrentWebspaceResolver $webspaceResolver,
        private readonly ?RecaptchaSettingsRepository $repository = null,
        ?LoggerInterface $logger = null,
    ) {
        $this->logger = $logger ?? new NullLogger();
    }

    public function current(): RecaptchaConfiguration
    {
        return $this->resolved ??= $this->resolve();
    }

    public function reset(): void
    {
        $this->resolved = null;
    }

    private function resolve(): RecaptchaConfiguration
    {
        $settings = $this->settings();

        if (!$settings instanceof RecaptchaSettings) {
            return $this->defaults;
        }

        return $this->defaults->withOverrides(
            enabled: $settings->isEnabled() ? null : false,
            v3SiteKey: $settings->getV3SiteKey(),
            v3Secret: $settings->getV3Secret(),
            v2SiteKey: $settings->getV2SiteKey(),
            v2Secret: $settings->getV2Secret(),
            defaultThreshold: $settings->getThreshold(),
        );
    }

    private function settings(): ?RecaptchaSettings
    {
        if (!$this->repository instanceof RecaptchaSettingsRepository) {
            return null;
        }

        $webspaceKey = $this->webspaceResolver->currentKey();

        if (null === $webspaceKey) {
            return null;
        }

        try {
            return $this->repository->findByWebspaceKey($webspaceKey);
        } catch (\Throwable $exception) {
            $this->logger->error('reCAPTCHA settings of the website branch could not be read; the configuration files apply.', [
                'webspace' => $webspaceKey,
                'reason' => $exception->getMessage(),
            ]);

            return null;
        }
    }
}
