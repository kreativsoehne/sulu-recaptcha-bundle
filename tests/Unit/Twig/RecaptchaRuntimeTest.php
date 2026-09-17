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

namespace KreativSoehne\SuluRecaptchaBundle\Tests\Unit\Twig;

use KreativSoehne\SuluRecaptchaBundle\Config\ConsentManagerSettings;
use KreativSoehne\SuluRecaptchaBundle\Config\RecaptchaConfiguration;
use KreativSoehne\SuluRecaptchaBundle\Config\StaticConfigurationProvider;
use KreativSoehne\SuluRecaptchaBundle\Twig\RecaptchaRuntime;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Asset\Packages;
use Symfony\Component\Asset\PathPackage;
use Symfony\Component\Asset\VersionStrategy\StaticVersionStrategy;

final class RecaptchaRuntimeTest extends TestCase
{
    public function testTheScriptIsPrintedOnlyOncePerRequest(): void
    {
        $runtime = new RecaptchaRuntime(new StaticConfigurationProvider($this->configuration()));

        $this->assertSame('<script defer src="/bundles/sulurecaptcha/recaptcha.js"></script>', $runtime->scriptTag());
        $this->assertSame('', $runtime->scriptTag());

        $runtime->reset();

        $this->assertNotSame('', $runtime->scriptTag());
    }

    public function testAnInactiveBundlePrintsNothing(): void
    {
        $runtime = new RecaptchaRuntime(new StaticConfigurationProvider($this->configuration(v3Secret: '')));

        $this->assertSame('', $runtime->scriptTag());
        $this->assertFalse($runtime->isActive());
    }

    public function testTheAssetPackagesOfTheProjectBuildTheUrl(): void
    {
        // The way the framework wires it: a path package with the base path of
        // the request, so the script also works in a project below a directory.
        $packages = new Packages(new PathPackage('/app/', new StaticVersionStrategy('7')));
        $runtime = new RecaptchaRuntime(new StaticConfigurationProvider($this->configuration()), $packages);

        $this->assertStringContainsString('src="/app/bundles/sulurecaptcha/recaptcha.js?7"', $runtime->scriptTag());
    }

    public function testWithConsentmanagerTheScriptGoesOutInert(): void
    {
        $runtime = new RecaptchaRuntime(new StaticConfigurationProvider(
            $this->configuration(consentManager: new ConsentManagerSettings(enabled: true)),
        ));

        $this->assertSame(
            '<script type="text/plain" class="cmplazyload" data-cmp-vendor="s1409"'
                . ' data-cmp-preview="640x150" data-cmp-preview-bgcolor="transparent"'
                . ' data-cmp-src="/bundles/sulurecaptcha/recaptcha.js"></script>',
            $runtime->scriptTag(),
        );
    }

    public function testTheVendorAndThePreviewOfTheProjectAreUsed(): void
    {
        $runtime = new RecaptchaRuntime(new StaticConfigurationProvider($this->configuration(
            consentManager: new ConsentManagerSettings(
                enabled: true,
                vendor: 'c1234',
                preview: '320x100',
                previewBackground: '#f5f5f5',
            ),
        )));
        $tag = $runtime->scriptTag();

        $this->assertStringContainsString('data-cmp-vendor="c1234"', $tag);
        $this->assertStringContainsString('data-cmp-preview="320x100"', $tag);
        $this->assertStringContainsString('data-cmp-preview-bgcolor="#f5f5f5"', $tag);
    }

    public function testAnEmptyPreviewLeavesItsAttributeOut(): void
    {
        $runtime = new RecaptchaRuntime(new StaticConfigurationProvider($this->configuration(
            consentManager: new ConsentManagerSettings(enabled: true, preview: '', previewBackground: ''),
        )));
        $tag = $runtime->scriptTag();

        $this->assertStringNotContainsString('data-cmp-preview', $tag);
        $this->assertStringContainsString('data-cmp-vendor="s1409"', $tag);
    }

    /**
     * An inert tag that nobody switches on would leave the form without a token
     * for good. Without a vendor id the normal tag is the safer answer.
     */
    public function testWithoutAVendorIdTheUsualTagIsPrinted(): void
    {
        $runtime = new RecaptchaRuntime(new StaticConfigurationProvider($this->configuration(
            consentManager: new ConsentManagerSettings(enabled: true, vendor: '  '),
        )));

        $this->assertSame('<script defer src="/bundles/sulurecaptcha/recaptcha.js"></script>', $runtime->scriptTag());
    }

    /**
     * The block at the form has to work without consent, which is exactly what
     * the loader script must not. So it is a second, always running file.
     */
    public function testWhereConsentIsRequiredTheConsentScriptGoesOutAsWell(): void
    {
        $runtime = new RecaptchaRuntime(new StaticConfigurationProvider($this->configuration(
            consentManager: new ConsentManagerSettings(enabled: true),
            onMissingToken: 'reject',
        )));
        $tag = $runtime->scriptTag();

        $this->assertStringStartsWith('<script defer src="/bundles/sulurecaptcha/consent.js"></script>', $tag);
        $this->assertStringContainsString('class="cmplazyload"', $tag);
    }

    public function testWhereAMissingTokenPassesTheFormDoesNotAskForConsent(): void
    {
        $runtime = new RecaptchaRuntime(new StaticConfigurationProvider($this->configuration(
            consentManager: new ConsentManagerSettings(enabled: true),
        )));

        $this->assertStringNotContainsString('consent.js', $runtime->scriptTag());
    }

    public function testTheNoticeStaysAwayAsLongAsTheBadgeIsVisible(): void
    {
        $runtime = new RecaptchaRuntime(new StaticConfigurationProvider($this->configuration()));

        $this->assertSame('', $runtime->notice());
    }

    public function testAHiddenBadgeIsReplacedByTheNoticeGoogleRequires(): void
    {
        $runtime = new RecaptchaRuntime(new StaticConfigurationProvider($this->configuration(badge: 'hidden')));
        $notice = $runtime->notice();

        $this->assertStringContainsString('reCAPTCHA', $notice);
        $this->assertStringContainsString(RecaptchaRuntime::PRIVACY_URL, $notice);
        $this->assertStringContainsString(RecaptchaRuntime::TERMS_URL, $notice);
        $this->assertStringNotContainsString('%privacy%', $notice);
        $this->assertStringNotContainsString('%terms%', $notice);
    }

    public function testTheNoticeCanBePrintedNextToAVisibleBadge(): void
    {
        $runtime = new RecaptchaRuntime(new StaticConfigurationProvider($this->configuration()));

        $this->assertStringContainsString('reCAPTCHA', $runtime->notice(true));
    }

    public function testAnInactiveBundlePrintsNoNoticeEither(): void
    {
        $runtime = new RecaptchaRuntime(new StaticConfigurationProvider($this->configuration(v3Secret: '', badge: 'hidden')));

        $this->assertSame('', $runtime->notice(true));
    }

    private function configuration(
        string $v3Secret = 'v3-secret',
        string $badge = 'visible',
        ?ConsentManagerSettings $consentManager = null,
        string $onMissingToken = 'pass',
    ): RecaptchaConfiguration {
        return new RecaptchaConfiguration(
            enabled: true,
            v3SiteKey: 'v3-site-key',
            v3Secret: $v3Secret,
            v2SiteKey: 'v2-site-key',
            v2Secret: 'v2-secret',
            defaultThreshold: 0.5,
            thresholds: [],
            loading: 'on_interaction',
            consentEvent: 'sulu-recaptcha:consent',
            onMissingToken: $onMissingToken,
            badge: $badge,
            consentManager: $consentManager,
        );
    }
}
