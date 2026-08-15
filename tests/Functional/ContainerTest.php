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

namespace KreativSoehne\SuluRecaptchaBundle\Tests\Functional;

use KreativSoehne\SuluRecaptchaBundle\Config\RecaptchaConfiguration;
use KreativSoehne\SuluRecaptchaBundle\DependencyInjection\SuluRecaptchaExtension;
use KreativSoehne\SuluRecaptchaBundle\Form\Type\RecaptchaType;
use KreativSoehne\SuluRecaptchaBundle\Twig\RecaptchaExtension;
use KreativSoehne\SuluRecaptchaBundle\Twig\RecaptchaRuntime;
use KreativSoehne\SuluRecaptchaBundle\Validator\Constraints\RecaptchaValidator;
use KreativSoehne\SuluRecaptchaBundle\Verification\RecaptchaVerifier;
use KreativSoehne\SuluRecaptchaBundle\Verification\RecaptchaVerifierInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Compiles the container the way a real application would, so a broken service
 * definition fails here instead of in someone's project.
 */
final class ContainerTest extends TestCase
{
    /**
     * @return \Iterator<string, array{class-string}>
     */
    public static function serviceProvider(): \Iterator
    {
        yield 'configuration' => [RecaptchaConfiguration::class];
        yield 'verifier' => [RecaptchaVerifier::class];
        yield 'verifier interface' => [RecaptchaVerifierInterface::class];
        yield 'validator' => [RecaptchaValidator::class];
        yield 'form type' => [RecaptchaType::class];
        yield 'twig extension' => [RecaptchaExtension::class];
        yield 'twig runtime' => [RecaptchaRuntime::class];
    }

    /**
     * @param class-string $id
     */
    #[DataProvider('serviceProvider')]
    public function testServiceCanBeInstantiated(string $id): void
    {
        $this->assertInstanceOf($id, $this->compile()->get($id));
    }

    public function testTheDefaultsLeaveTheBundleInactive(): void
    {
        $config = $this->compile()->get(RecaptchaConfiguration::class);

        $this->assertInstanceOf(RecaptchaConfiguration::class, $config);
        $this->assertFalse($config->isActive());
        $this->assertFalse($config->hasChallenge());
    }

    public function testTheConfiguredKeysAndThresholdsArriveAtTheServices(): void
    {
        $container = $this->compile([[
            'v3' => ['site_key' => 'v3-site', 'secret' => 'v3-secret'],
            'v2' => ['site_key' => 'v2-site', 'secret' => 'v2-secret'],
            'default_threshold' => 0.4,
            'thresholds' => ['contact' => 0.6],
            'loading' => 'on_consent',
            'on_missing_token' => 'challenge',
        ]]);

        $config = $container->get(RecaptchaConfiguration::class);

        $this->assertInstanceOf(RecaptchaConfiguration::class, $config);
        $this->assertTrue($config->isActive());
        $this->assertTrue($config->hasChallenge());
        $this->assertEqualsWithDelta(0.6, $config->thresholdFor('contact'), \PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(0.4, $config->thresholdFor('newsletter'), \PHP_FLOAT_EPSILON);
        $this->assertSame('on_consent', $config->getLoading()->value);
        $this->assertSame('challenge', $config->getOnMissingToken()->value);
    }

    public function testTheFormThemeAndTheLogChannelArePrepended(): void
    {
        $container = new ContainerBuilder();
        $container->registerExtension(new SuluRecaptchaExtension());
        $container->registerExtension(new DummyExtension('twig'));
        $container->registerExtension(new DummyExtension('monolog'));

        (new SuluRecaptchaExtension())->prepend($container);

        $this->assertSame(
            [['form_themes' => ['@SuluRecaptcha/form/recaptcha.html.twig']]],
            $container->getExtensionConfig('twig'),
        );
        $this->assertSame([['channels' => ['sulu_recaptcha']]], $container->getExtensionConfig('monolog'));
    }

    public function testPrependingSurvivesAProjectWithoutTwigOrMonolog(): void
    {
        $container = new ContainerBuilder();

        (new SuluRecaptchaExtension())->prepend($container);

        $this->assertSame([], $container->getExtensionConfig('twig'));
    }

    /**
     * @param array<mixed> $configs
     */
    private function compile(array $configs = []): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.environment', 'test');
        $container->setParameter('kernel.project_dir', \dirname(__DIR__, 2));
        $container->setParameter('kernel.bundles', []);

        $container->setDefinition('http_client', new Definition(MockHttpClient::class));
        $container->setAlias(HttpClientInterface::class, 'http_client');
        $container->setDefinition('logger', new Definition(NullLogger::class));
        $container->setAlias(LoggerInterface::class, 'logger');

        (new SuluRecaptchaExtension())->load($configs, $container);

        // Definitions are private by default; make them reachable for the assertions.
        foreach (\array_keys($container->getDefinitions()) as $id) {
            $container->getDefinition($id)->setPublic(true);
        }

        foreach ($container->getAliases() as $alias) {
            $alias->setPublic(true);
        }

        $container->compile();

        return $container;
    }
}
