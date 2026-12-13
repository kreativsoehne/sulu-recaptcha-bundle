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

namespace KreativSoehne\SuluRecaptchaBundle\Tests\Unit\DependencyInjection\Compiler;

use KreativSoehne\SuluRecaptchaBundle\DependencyInjection\Compiler\ConfigurationWarningPass;
use KreativSoehne\SuluRecaptchaBundle\DependencyInjection\SuluRecaptchaExtension;
use KreativSoehne\SuluRecaptchaBundle\SuluRecaptchaBundle;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;

final class ConfigurationWarningPassTest extends TestCase
{
    public function testTheContradictionIsReportedWhileTheContainerIsBuilt(): void
    {
        $log = $this->log([
            'v3' => ['site_key' => 'v3-site', 'secret' => 'v3-secret'],
            'on_missing_token' => 'challenge',
        ]);

        $this->assertCount(1, $log);
        $this->assertStringContainsString('on_missing_token', $log[0]);
        $this->assertStringContainsString('sulu:recaptcha:check', $log[0]);
    }

    public function testAConfiguredCheckboxIsNoComplaint(): void
    {
        $this->assertSame([], $this->log([
            'v3' => ['site_key' => 'v3-site', 'secret' => 'v3-secret'],
            'v2' => ['site_key' => 'v2-site', 'secret' => 'v2-secret'],
            'on_missing_token' => 'challenge',
        ]));
    }

    public function testTheDefaultBehaviourIsNoComplaint(): void
    {
        $this->assertSame([], $this->log([
            'v3' => ['site_key' => 'v3-site', 'secret' => 'v3-secret'],
        ]));
    }

    /**
     * Ohne v3-Paar prüft das Bundle gar nichts. Ein Hinweis auf das fehlende
     * v2-Paar wäre dann nur Rauschen in jedem Projekt, das reCAPTCHA lokal
     * ohne Schlüssel fährt.
     */
    public function testAnUnconfiguredBundleStaysQuiet(): void
    {
        $this->assertSame([], $this->log(['on_missing_token' => 'challenge']));
    }

    public function testASwitchedOffBundleStaysQuiet(): void
    {
        $this->assertSame([], $this->log([
            'enabled' => false,
            'v3' => ['site_key' => 'v3-site', 'secret' => 'v3-secret'],
            'on_missing_token' => 'challenge',
        ]));
    }

    /**
     * Der Pass muss am Bundle hängen, sonst läuft er in keiner Anwendung.
     */
    public function testTheBundleRegistersThePass(): void
    {
        $container = new ContainerBuilder();
        (new SuluRecaptchaBundle())->build($container);

        $passes = $container->getCompiler()->getPassConfig()->getBeforeOptimizationPasses();

        $this->assertNotEmpty(\array_filter($passes, static fn (object $pass): bool => $pass instanceof ConfigurationWarningPass));
    }

    /**
     * @param array<string, mixed> $config
     *
     * @return list<string>
     */
    private function log(array $config): array
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.bundles', []);
        (new SuluRecaptchaExtension())->load([$config], $container);

        (new ConfigurationWarningPass())->process($container);

        return \array_values(\array_map(
            static fn (mixed $entry): string => \is_string($entry) ? $entry : '',
            $container->getCompiler()->getLog(),
        ));
    }
}
