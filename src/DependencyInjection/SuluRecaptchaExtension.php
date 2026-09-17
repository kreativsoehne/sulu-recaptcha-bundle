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

use KreativSoehne\SuluRecaptchaBundle\Admin\RecaptchaAdmin;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Loader\YamlFileLoader;

final class SuluRecaptchaExtension extends Extension implements PrependExtensionInterface
{
    /**
     * Registers form theme, log channel, entity mapping and backend metadata, so
     * a project neither has to remember the theme nor repeat the mapping.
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

        if ($container->hasExtension('doctrine')) {
            $container->prependExtensionConfig('doctrine', [
                'orm' => [
                    'mappings' => [
                        'SuluRecaptchaBundle' => [
                            'is_bundle' => false,
                            'type' => 'attribute',
                            'dir' => \dirname(__DIR__) . '/Entity',
                            'prefix' => 'KreativSoehne\\SuluRecaptchaBundle\\Entity',
                            'alias' => 'SuluRecaptcha',
                        ],
                    ],
                ],
            ]);
        }

        if ($container->hasExtension('sulu_admin')) {
            $container->prependExtensionConfig('sulu_admin', [
                'forms' => [
                    'directories' => [\dirname(__DIR__) . '/Resources/config/forms'],
                ],
                'lists' => [
                    'directories' => [\dirname(__DIR__) . '/Resources/config/lists'],
                ],
                'resources' => [
                    RecaptchaAdmin::RESOURCE_KEY => [
                        'routes' => [
                            'list' => 'sulu_recaptcha.cget_settings',
                            'detail' => 'sulu_recaptcha.get_settings',
                        ],
                    ],
                ],
            ]);
        }
    }

    /**
     * @param array<mixed> $configs
     */
    public function load(array $configs, ContainerBuilder $container): void
    {
        /** @var array{enabled: bool, v3: array{site_key: string, secret: string}, v2: array{site_key: string, secret: string}, default_threshold: float, thresholds: array<string, float>, loading: string, consent_event: string, consentmanager: array{enabled: bool, vendor: string, preview: string, preview_bgcolor: string}, on_missing_token: string, badge: string, verify_url: string, timeout: float} $config */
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
        $container->setParameter('sulu_recaptcha.consentmanager.enabled', $config['consentmanager']['enabled']);
        $container->setParameter('sulu_recaptcha.consentmanager.vendor', $config['consentmanager']['vendor']);
        $container->setParameter('sulu_recaptcha.consentmanager.preview', $config['consentmanager']['preview']);
        $container->setParameter('sulu_recaptcha.consentmanager.preview_bgcolor', $config['consentmanager']['preview_bgcolor']);
        $container->setParameter('sulu_recaptcha.on_missing_token', $config['on_missing_token']);
        $container->setParameter('sulu_recaptcha.badge', $config['badge']);
        $container->setParameter('sulu_recaptcha.verify_url', $config['verify_url']);
        $container->setParameter('sulu_recaptcha.timeout', $config['timeout']);

        $loader = new YamlFileLoader($container, new FileLocator(\dirname(__DIR__) . '/Resources/config'));
        $loader->load('services.yaml');

        // The backend part only makes sense where Sulu and Doctrine are present.
        // A plain Symfony application gets the rest and works.
        //
        // Asked over "kernel.bundles" and not with hasExtension(): while load()
        // runs, the container is a wrapper that knows only this extension, so
        // hasExtension() would answer no for every other bundle.
        $bundles = $container->hasParameter('kernel.bundles') ? $container->getParameter('kernel.bundles') : [];

        if (\is_array($bundles) && \array_key_exists('SuluAdminBundle', $bundles) && \array_key_exists('DoctrineBundle', $bundles)) {
            $loader->load('services_admin.yaml');
        }
    }

    public function getAlias(): string
    {
        return 'sulu_recaptcha';
    }
}
