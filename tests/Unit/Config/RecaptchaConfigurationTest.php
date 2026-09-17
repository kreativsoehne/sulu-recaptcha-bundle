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

namespace KreativSoehne\SuluRecaptchaBundle\Tests\Unit\Config;

use KreativSoehne\SuluRecaptchaBundle\Config\ConsentManagerSettings;
use KreativSoehne\SuluRecaptchaBundle\Config\LoadingMode;
use KreativSoehne\SuluRecaptchaBundle\Config\MissingTokenBehaviour;
use KreativSoehne\SuluRecaptchaBundle\Config\RecaptchaConfiguration;
use PHPUnit\Framework\TestCase;

final class RecaptchaConfigurationTest extends TestCase
{
    public function testTheThresholdOfTheFormWinsOverEverything(): void
    {
        $config = $this->configuration(thresholds: ['contact' => 0.7]);

        $this->assertEqualsWithDelta(0.2, $config->thresholdFor('contact', 0.2), \PHP_FLOAT_EPSILON);
    }

    public function testTheActionThresholdWinsOverTheDefault(): void
    {
        $config = $this->configuration(thresholds: ['contact' => 0.7]);

        $this->assertEqualsWithDelta(0.7, $config->thresholdFor('contact'), \PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(0.5, $config->thresholdFor('newsletter'), \PHP_FLOAT_EPSILON);
    }

    public function testWithoutAV3KeyPairTheBundleIsInactive(): void
    {
        $this->assertFalse($this->configuration(v3SiteKey: '')->isActive());
        $this->assertFalse($this->configuration(v3Secret: '')->isActive());
        $this->assertFalse($this->configuration(enabled: false)->isActive());
        $this->assertTrue($this->configuration()->isActive());
    }

    public function testTheCheckboxNeedsBothOfItsOwnKeys(): void
    {
        $this->assertFalse($this->configuration(v2SiteKey: '')->hasChallenge());
        $this->assertFalse($this->configuration(v2Secret: '')->hasChallenge());
        $this->assertTrue($this->configuration()->hasChallenge());
    }

    public function testTheModesAreRead(): void
    {
        $config = $this->configuration(loading: 'on_consent', onMissingToken: 'challenge');

        $this->assertSame(LoadingMode::OnConsent, $config->getLoading());
        $this->assertSame(MissingTokenBehaviour::Challenge, $config->getOnMissingToken());
    }

    public function testOverridesReplaceOnlyWhatIsFilled(): void
    {
        $config = $this->configuration()->withOverrides(v3SiteKey: 'branch-site', v3Secret: '  ');

        $this->assertSame('branch-site', $config->getV3SiteKey());
        $this->assertSame('v3-secret', $config->getV3Secret());
    }

    public function testOverridesCanSwitchTheCheckOffButNotBackOn(): void
    {
        $this->assertFalse($this->configuration()->withOverrides(enabled: false)->isActive());
        $this->assertFalse($this->configuration(enabled: false)->withOverrides()->isActive());
    }

    public function testOverridesKeepEverythingTheyDoNotTouch(): void
    {
        $config = $this->configuration(thresholds: ['contact' => 0.7])->withOverrides(v2SiteKey: 'branch-v2');

        $this->assertEqualsWithDelta(0.7, $config->thresholdFor('contact'), \PHP_FLOAT_EPSILON);
        $this->assertSame('sulu-recaptcha:consent', $config->getConsentEvent());
        $this->assertSame('branch-v2', $config->getV2SiteKey());
    }

    public function testWithoutConsentmanagerTheConfiguredModeApplies(): void
    {
        $config = $this->configuration(loading: 'on_consent');

        $this->assertSame(LoadingMode::OnConsent, $config->getEffectiveLoading());
        $this->assertFalse($config->getConsentManager()->isUsed());
    }

    /**
     * consentmanager releases the script only after the decision. A second gate
     * inside the script would wait for an event it never fires, and no token
     * would ever be fetched.
     */
    public function testConsentmanagerTakesOverTheConsentGate(): void
    {
        $config = $this->configuration(
            loading: 'on_consent',
            consentManager: new ConsentManagerSettings(enabled: true),
        );

        $this->assertSame(LoadingMode::OnConsent, $config->getLoading());
        $this->assertSame(LoadingMode::OnInteraction, $config->getEffectiveLoading());
    }

    public function testOverridesKeepTheConsentmanagerSettings(): void
    {
        $config = $this
            ->configuration(consentManager: new ConsentManagerSettings(enabled: true, vendor: 'c1234'))
            ->withOverrides(v3SiteKey: 'branch-site');

        $this->assertTrue($config->getConsentManager()->isUsed());
        $this->assertSame('c1234', $config->getConsentManager()->getVendor());
    }

    public function testTheFormAsksForConsentOnlyWhereItIsActuallyNeeded(): void
    {
        $used = new ConsentManagerSettings(enabled: true);

        $this->assertTrue($this->configuration(onMissingToken: 'reject', consentManager: $used)->requiresConsentAtTheForm());
        $this->assertTrue($this->configuration(onMissingToken: 'challenge', consentManager: $used)->requiresConsentAtTheForm());
        $this->assertFalse($this->configuration(onMissingToken: 'pass', consentManager: $used)->requiresConsentAtTheForm());
        $this->assertFalse($this->configuration(onMissingToken: 'reject')->requiresConsentAtTheForm());
    }

    /**
     * @param array<string, float> $thresholds
     */
    private function configuration(
        bool $enabled = true,
        string $v3SiteKey = 'v3-site-key',
        string $v3Secret = 'v3-secret',
        string $v2SiteKey = 'v2-site-key',
        string $v2Secret = 'v2-secret',
        array $thresholds = [],
        string $loading = 'on_interaction',
        string $onMissingToken = 'pass',
        ?ConsentManagerSettings $consentManager = null,
    ): RecaptchaConfiguration {
        return new RecaptchaConfiguration(
            enabled: $enabled,
            v3SiteKey: $v3SiteKey,
            v3Secret: $v3Secret,
            v2SiteKey: $v2SiteKey,
            v2Secret: $v2Secret,
            defaultThreshold: 0.5,
            thresholds: $thresholds,
            loading: $loading,
            consentEvent: 'sulu-recaptcha:consent',
            onMissingToken: $onMissingToken,
            consentManager: $consentManager,
        );
    }
}
