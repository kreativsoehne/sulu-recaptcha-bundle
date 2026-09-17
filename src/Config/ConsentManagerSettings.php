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
 * Whether the project releases the loader script through consentmanager, and
 * with which attributes.
 *
 * consentmanager does not read a DOM event. It looks for script tags of its own
 * shape, keeps them inert as "text/plain" and rewrites "data-cmp-src" to "src"
 * once the visitor has allowed the vendor. So the decision is not one the loader
 * script can make on its own, it has to be in the markup from the start.
 */
final readonly class ConsentManagerSettings
{
    /**
     * Google reCAPTCHA in the vendor directory of consentmanager. The same id
     * in every account; a project that manages reCAPTCHA as its own purpose
     * enters that id instead.
     */
    public const DEFAULT_VENDOR = 's1409';

    public const DEFAULT_PREVIEW = '640x150';

    public const DEFAULT_PREVIEW_BACKGROUND = 'transparent';

    public function __construct(
        private bool $enabled = false,
        private string $vendor = self::DEFAULT_VENDOR,
        private string $preview = self::DEFAULT_PREVIEW,
        private string $previewBackground = self::DEFAULT_PREVIEW_BACKGROUND,
    ) {
    }

    /**
     * The check the rest of the bundle asks. Without a vendor id consentmanager
     * would never release the tag, and an inert script that nobody switches on
     * is worse than none: the form would silently run without a token.
     */
    public function isUsed(): bool
    {
        return $this->enabled && '' !== $this->getVendor();
    }

    public function getVendor(): string
    {
        return \trim($this->vendor);
    }

    /**
     * Size of the area consentmanager shows in place of the script. Empty
     * leaves the attribute out, and consentmanager shows nothing there.
     */
    public function getPreview(): string
    {
        return \trim($this->preview);
    }

    public function getPreviewBackground(): string
    {
        return \trim($this->previewBackground);
    }
}
