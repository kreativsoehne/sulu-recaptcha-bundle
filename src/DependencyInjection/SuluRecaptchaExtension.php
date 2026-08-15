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

namespace KreativSoehne\SuluRecaptchaBundle\DependencyInjection;

use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Loader\YamlFileLoader;

final class SuluRecaptchaExtension extends Extension implements PrependExtensionInterface
{
    /**
     * Registers the form theme and an own log channel, so a project neither has
     * to remember the theme nor dig the reCAPTCHA lines out of the main log.
     */
    public function prepend(ContainerBuilder $container): void
    {
        if ($container->hasExtension('twig')) {
            $container->prependExtensionConfig('twig', [
                'form_themes' => ['@SuluRecaptcha/form/recaptcha.html.twig'],
            ]);
        }

        if ($container->hasExtension('monolog')) {
            $container->prependExtensionConfig('monolog', [
                'channels' => ['sulu_recaptcha'],
            ]);
        }
    }

    /**
     * @param array<mixed> $configs
     */
    public function load(array $configs, ContainerBuilder $container): void
    {
        /** @var array{enabled: bool, v3: array{site_key: string, secret: string}, v2: array{site_key: string, secret: string}, default_threshold: float, thresholds: array<string, float>, loading: string, consent_event: string, on_missing_token: string, verify_url: string, timeout: float} $config */
        $config = $this->processConfiguration(new Configuration(), $configs);

        $container->setParameter('sulu_recaptcha.enabled', $config['enabled']);
        $container->setParameter('sulu_recaptcha.v3_site_key', $config['v3']['site_key']);
        $container->setParameter('sulu_recaptcha.v3_secret', $config['v3']['secret']);
        $container->setParameter('sulu_recaptcha.v2_site_key', $config['v2']['site_key']);
        $container->setParameter('sulu_recaptcha.v2_secret', $config['v2']['secret']);
        $container->setParameter('sulu_recaptcha.default_threshold', $config['default_threshold']);
        $container->setParameter('sulu_recaptcha.thresholds', $config['thresholds']);
        $container->setParameter('sulu_recaptcha.loading', $config['loading']);
        $container->setParameter('sulu_recaptcha.consent_event', $config['consent_event']);
        $container->setParameter('sulu_recaptcha.on_missing_token', $config['on_missing_token']);
        $container->setParameter('sulu_recaptcha.verify_url', $config['verify_url']);
        $container->setParameter('sulu_recaptcha.timeout', $config['timeout']);

        $loader = new YamlFileLoader($container, new FileLocator(\dirname(__DIR__) . '/Resources/config'));
        $loader->load('services.yaml');
    }

    public function getAlias(): string
    {
        return 'sulu_recaptcha';
    }
}
