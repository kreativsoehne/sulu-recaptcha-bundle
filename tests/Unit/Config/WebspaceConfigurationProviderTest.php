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

use KreativSoehne\SuluRecaptchaBundle\Config\RecaptchaConfiguration;
use KreativSoehne\SuluRecaptchaBundle\Config\WebspaceConfigurationProvider;
use KreativSoehne\SuluRecaptchaBundle\Entity\RecaptchaSettings;
use KreativSoehne\SuluRecaptchaBundle\Repository\RecaptchaSettingsRepository;
use KreativSoehne\SuluRecaptchaBundle\Webspace\CurrentWebspaceResolver;
use PHPUnit\Framework\TestCase;
use Sulu\Component\Webspace\Analyzer\RequestAnalyzerInterface;
use Sulu\Component\Webspace\Webspace;

final class WebspaceConfigurationProviderTest extends TestCase
{
    public function testTheKeysOfTheWebsiteBranchWinOverTheConfigurationFiles(): void
    {
        $settings = new RecaptchaSettings('shop');
        $settings->setV3SiteKey('shop-v3-site');
        $settings->setV3Secret('shop-v3-secret');

        $config = $this->provider('shop', $settings)->current();

        $this->assertSame('shop-v3-site', $config->getV3SiteKey());
        $this->assertSame('shop-v3-secret', $config->getV3Secret());
    }

    public function testWhatStaysEmptyInTheBackendKeepsTheConfiguredValue(): void
    {
        $settings = new RecaptchaSettings('shop');
        $settings->setV3SiteKey('shop-v3-site');

        $config = $this->provider('shop', $settings)->current();

        $this->assertSame('shop-v3-site', $config->getV3SiteKey());
        $this->assertSame('file-v3-secret', $config->getV3Secret());
        $this->assertSame('file-v2-site', $config->getV2SiteKey());
    }

    public function testAWebsiteBranchCanSwitchTheCheckOffForItself(): void
    {
        $settings = new RecaptchaSettings('shop');
        $settings->setEnabled(false);

        $this->assertFalse($this->provider('shop', $settings)->current()->isActive());
        $this->assertTrue($this->provider('shop', null)->current()->isActive());
    }

    public function testTheThresholdOfTheWebsiteBranchApplies(): void
    {
        $settings = new RecaptchaSettings('shop');
        $settings->setThreshold(0.2);

        $this->assertEqualsWithDelta(0.2, $this->provider('shop', $settings)->current()->thresholdFor('contact'), \PHP_FLOAT_EPSILON);
    }

    public function testWithoutAWebspaceTheConfigurationFilesApply(): void
    {
        $config = $this->provider(null, null)->current();

        $this->assertSame('file-v3-site', $config->getV3SiteKey());
    }

    public function testADatabaseThatCannotAnswerNeverTakesAFormDown(): void
    {
        $repository = $this->createMock(RecaptchaSettingsRepository::class);
        $repository->method('findByWebspaceKey')->willThrowException(new \RuntimeException('table missing'));

        $provider = new WebspaceConfigurationProvider($this->defaults(), $this->resolver('shop'), $repository);

        $this->assertSame('file-v3-site', $provider->current()->getV3SiteKey());
    }

    public function testTheLookupHappensOnlyOncePerRequest(): void
    {
        $repository = $this->createMock(RecaptchaSettingsRepository::class);
        $repository->expects($this->once())->method('findByWebspaceKey')->willReturn(null);

        $provider = new WebspaceConfigurationProvider($this->defaults(), $this->resolver('shop'), $repository);

        $provider->current();
        $provider->current();
    }

    public function testResetMakesTheProviderLookAgain(): void
    {
        $repository = $this->createMock(RecaptchaSettingsRepository::class);
        $repository->expects($this->exactly(2))->method('findByWebspaceKey')->willReturn(null);

        $provider = new WebspaceConfigurationProvider($this->defaults(), $this->resolver('shop'), $repository);

        $provider->current();
        $provider->reset();
        $provider->current();
    }

    private function provider(?string $webspaceKey, ?RecaptchaSettings $settings): WebspaceConfigurationProvider
    {
        $repository = $this->createMock(RecaptchaSettingsRepository::class);
        $repository->method('findByWebspaceKey')->willReturn($settings);

        return new WebspaceConfigurationProvider($this->defaults(), $this->resolver($webspaceKey), $repository);
    }

    private function resolver(?string $webspaceKey): CurrentWebspaceResolver
    {
        if (null === $webspaceKey) {
            return new CurrentWebspaceResolver();
        }

        $webspace = new Webspace();
        $webspace->setKey($webspaceKey);

        $requestAnalyzer = $this->createMock(RequestAnalyzerInterface::class);
        $requestAnalyzer->method('getWebspace')->willReturn($webspace);

        return new CurrentWebspaceResolver($requestAnalyzer);
    }

    private function defaults(): RecaptchaConfiguration
    {
        return new RecaptchaConfiguration(
            enabled: true,
            v3SiteKey: 'file-v3-site',
            v3Secret: 'file-v3-secret',
            v2SiteKey: 'file-v2-site',
            v2Secret: 'file-v2-secret',
            defaultThreshold: 0.5,
            thresholds: [],
            loading: 'on_interaction',
            consentEvent: 'sulu-recaptcha:consent',
            onMissingToken: 'pass',
        );
    }
}
