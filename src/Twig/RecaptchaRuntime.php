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

use KreativSoehne\SuluRecaptchaBundle\Config\BadgeVisibility;
use KreativSoehne\SuluRecaptchaBundle\Config\ConsentManagerSettings;
use KreativSoehne\SuluRecaptchaBundle\Config\RecaptchaConfigurationProviderInterface;
use Symfony\Component\Asset\Packages;
use Symfony\Contracts\Service\ResetInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Extension\RuntimeExtensionInterface;

/**
 * Prints the loader script and the notice Google requires. Doing it from the
 * form theme keeps projects from having to remember a tag in the layout, and the
 * once-per-request guard makes several protected forms on one page harmless.
 */
final class RecaptchaRuntime implements ResetInterface, RuntimeExtensionInterface
{
    /**
     * Path below the public directory, filled by "assets:install".
     */
    public const SCRIPT_PATH = 'bundles/sulurecaptcha/recaptcha.js';

    /**
     * The consent block at the form. Separate from the loader script because it
     * has to run without consent, which is exactly what the other one must not.
     */
    public const CONSENT_SCRIPT_PATH = 'bundles/sulurecaptcha/consent.js';

    public const PRIVACY_URL = 'https://policies.google.com/privacy';

    public const TERMS_URL = 'https://policies.google.com/terms';

    /**
     * The sentence Google asks for when the badge is hidden. Kept as the
     * translation id as well, so a missing translation still prints German
     * rather than a key.
     */
    public const NOTICE = 'Diese Website ist durch reCAPTCHA geschützt. Es gelten die %privacy%Datenschutzerklärung%privacy_end% und die %terms%Nutzungsbedingungen%terms_end% von Google.';

    private bool $printed = false;

    public function __construct(
        private readonly RecaptchaConfigurationProviderInterface $configurationProvider,
        private readonly ?Packages $packages = null,
        private readonly ?TranslatorInterface $translator = null,
    ) {
    }

    public function isActive(): bool
    {
        return $this->configurationProvider->current()->isActive();
    }

    /**
     * The loader script, in the shape the consent solution of the project
     * expects. Where consentmanager is in use it must not load on its own, so
     * it goes out inert and consentmanager switches it on.
     */
    public function scriptTag(): string
    {
        if ($this->printed || !$this->isActive()) {
            return '';
        }

        $this->printed = true;

        $config = $this->configurationProvider->current();
        $consentManager = $config->getConsentManager();

        if (!$consentManager->isUsed()) {
            return \sprintf('<script defer src="%s"></script>', $this->escape($this->scriptUrl()));
        }

        $tag = \sprintf('<script %s></script>', $this->attributes($consentManager));

        if (!$config->requiresConsentAtTheForm()) {
            return $tag;
        }

        return \sprintf(
            '<script defer src="%s"></script>%s',
            $this->escape($this->url(self::CONSENT_SCRIPT_PATH)),
            $tag,
        );
    }

    /**
     * The notice with links to the Google privacy policy and terms.
     *
     * Google allows hiding the floating badge only if this sentence appears
     * instead. With "badge: visible" it returns nothing, because the badge
     * already carries the links.
     */
    public function notice(bool $force = false): string
    {
        $config = $this->configurationProvider->current();

        if (!$config->isActive()) {
            return '';
        }

        if (!$force && BadgeVisibility::Hidden !== $config->getBadge()) {
            return '';
        }

        $text = $this->translator?->trans(self::NOTICE, [], 'sulu_recaptcha') ?? self::NOTICE;

        return \strtr($text, [
            '%privacy%' => \sprintf('<a href="%s" target="_blank" rel="noopener noreferrer">', self::PRIVACY_URL),
            '%privacy_end%' => '</a>',
            '%terms%' => \sprintf('<a href="%s" target="_blank" rel="noopener noreferrer">', self::TERMS_URL),
            '%terms_end%' => '</a>',
        ]);
    }

    public function reset(): void
    {
        $this->printed = false;
    }

    /**
     * The tag consentmanager looks for: inert as "text/plain", marked by the
     * class, and with the source in "data-cmp-src". Once the visitor allows the
     * vendor, consentmanager makes a real script tag out of it. Until then the
     * preview area stands in its place and asks for the decision.
     */
    private function attributes(ConsentManagerSettings $consentManager): string
    {
        $attributes = [
            'type' => 'text/plain',
            'class' => 'cmplazyload',
            'data-cmp-vendor' => $consentManager->getVendor(),
            'data-cmp-preview' => $consentManager->getPreview(),
            'data-cmp-preview-bgcolor' => $consentManager->getPreviewBackground(),
            'data-cmp-src' => $this->url(self::SCRIPT_PATH),
        ];

        $printable = [];

        foreach ($attributes as $name => $value) {
            if ('' !== $value) {
                $printable[] = \sprintf('%s="%s"', $name, $this->escape($value));
            }
        }

        return \implode(' ', $printable);
    }

    private function escape(string $value): string
    {
        return \htmlspecialchars($value, \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8');
    }

    private function scriptUrl(): string
    {
        return $this->url(self::SCRIPT_PATH);
    }

    private function url(string $path): string
    {
        return $this->packages instanceof Packages
            ? $this->packages->getUrl($path)
            : '/' . $path;
    }
}
