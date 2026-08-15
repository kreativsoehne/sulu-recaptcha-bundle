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

use KreativSoehne\SuluRecaptchaBundle\Config\RecaptchaConfiguration;
use KreativSoehne\SuluRecaptchaBundle\Twig\RecaptchaRuntime;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Asset\Packages;
use Symfony\Component\Asset\PathPackage;
use Symfony\Component\Asset\VersionStrategy\StaticVersionStrategy;

final class RecaptchaRuntimeTest extends TestCase
{
    public function testTheScriptIsPrintedOnlyOncePerRequest(): void
    {
        $runtime = new RecaptchaRuntime($this->configuration());

        $this->assertSame('<script defer src="/bundles/sulurecaptcha/recaptcha.js"></script>', $runtime->scriptTag());
        $this->assertSame('', $runtime->scriptTag());

        $runtime->reset();

        $this->assertNotSame('', $runtime->scriptTag());
    }

    public function testAnInactiveBundlePrintsNothing(): void
    {
        $runtime = new RecaptchaRuntime($this->configuration(v3Secret: ''));

        $this->assertSame('', $runtime->scriptTag());
        $this->assertFalse($runtime->isActive());
    }

    public function testTheAssetPackagesOfTheProjectBuildTheUrl(): void
    {
        // The way the framework wires it: a path package with the base path of
        // the request, so the script also works in a project below a directory.
        $packages = new Packages(new PathPackage('/app/', new StaticVersionStrategy('7')));
        $runtime = new RecaptchaRuntime($this->configuration(), $packages);

        $this->assertStringContainsString('src="/app/bundles/sulurecaptcha/recaptcha.js?7"', $runtime->scriptTag());
    }

    private function configuration(string $v3Secret = 'v3-secret'): RecaptchaConfiguration
    {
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
            onMissingToken: 'pass',
        );
    }
}
