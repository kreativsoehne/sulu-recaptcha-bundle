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

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Doctrine\Persistence\ManagerRegistry;
use FOS\RestBundle\View\ViewHandlerInterface;
use KreativSoehne\SuluRecaptchaBundle\Admin\RecaptchaAdmin;
use KreativSoehne\SuluRecaptchaBundle\Command\CheckCommand;
use KreativSoehne\SuluRecaptchaBundle\Config\FormActionSource;
use KreativSoehne\SuluRecaptchaBundle\Config\RecaptchaConfiguration;
use KreativSoehne\SuluRecaptchaBundle\Config\RecaptchaConfigurationProviderInterface;
use KreativSoehne\SuluRecaptchaBundle\Config\StaticConfigurationProvider;
use KreativSoehne\SuluRecaptchaBundle\Config\WebspaceConfigurationProvider;
use KreativSoehne\SuluRecaptchaBundle\Controller\Admin\RecaptchaSettingsController;
use KreativSoehne\SuluRecaptchaBundle\DependencyInjection\SuluRecaptchaExtension;
use KreativSoehne\SuluRecaptchaBundle\Dynamic\RecaptchaFieldType;
use KreativSoehne\SuluRecaptchaBundle\Form\Type\RecaptchaType;
use KreativSoehne\SuluRecaptchaBundle\Repository\RecaptchaSettingsRepository;
use KreativSoehne\SuluRecaptchaBundle\Twig\RecaptchaExtension;
use KreativSoehne\SuluRecaptchaBundle\Twig\RecaptchaRuntime;
use KreativSoehne\SuluRecaptchaBundle\Validator\Constraints\RecaptchaValidator;
use KreativSoehne\SuluRecaptchaBundle\Verification\RecaptchaVerifier;
use KreativSoehne\SuluRecaptchaBundle\Verification\RecaptchaVerifierInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Sulu\Bundle\AdminBundle\Admin\View\ViewBuilderFactoryInterface;
use Sulu\Bundle\AdminBundle\SuluAdminBundle;
use Sulu\Bundle\FormBundle\SuluFormBundle;
use Sulu\Component\Security\Authorization\SecurityCheckerInterface;
use Sulu\Component\Webspace\Manager\WebspaceManagerInterface;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\Argument\IteratorArgument;
use Symfony\Component\DependencyInjection\Argument\TaggedIteratorArgument;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpFoundation\RequestStack;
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
        yield 'configuration provider' => [RecaptchaConfigurationProviderInterface::class];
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

    public function testWithoutSuluAndDoctrineTheConfigurationFilesCarryEverything(): void
    {
        $container = $this->compile();

        $this->assertSame([], $container->getParameter('kernel.bundles'));

        $this->assertInstanceOf(StaticConfigurationProvider::class, $container->get(RecaptchaConfigurationProviderInterface::class));
        $this->assertFalse($container->has(RecaptchaSettingsController::class));
    }

    public function testTheBackendPartIsWiredWhereSuluAndDoctrineExist(): void
    {
        $container = $this->compile(withBackend: true);

        $this->assertInstanceOf(WebspaceConfigurationProvider::class, $container->get(RecaptchaConfigurationProviderInterface::class));
        $this->assertInstanceOf(RecaptchaSettingsController::class, $container->get(RecaptchaSettingsController::class));
        $this->assertInstanceOf(RecaptchaAdmin::class, $container->get(RecaptchaAdmin::class));
        $this->assertInstanceOf(CheckCommand::class, $container->get(CheckCommand::class));
    }

    /**
     * Bis 1.1.2 sagte das README, eine Anbindung an sulu/form-bundle sei bewusst
     * nicht gebaut. Sie ist es jetzt, sonst schreibt sie jedes Projekt neu.
     */
    public function testTheFieldTypeIsWiredWhereTheFormBundleExists(): void
    {
        $container = $this->compile(withForms: true);

        $this->assertInstanceOf(RecaptchaFieldType::class, $container->get('sulu_form.dynamic.type_recaptcha'));
        $this->assertSame(
            [['alias' => 'recaptcha', 'priority' => 256]],
            $container->getDefinition('sulu_form.dynamic.type_recaptcha')->getTag('sulu_form.dynamic.type'),
        );
    }

    /**
     * "form_action" aus der Konfiguration kommt an der Feldart an. Ohne Angabe
     * bleibt es beim Feldschlüssel wie bis 1.2.
     */
    public function testTheActionSourceOfTheFieldTypeComesFromTheConfiguration(): void
    {
        $this->assertSame(FormActionSource::FieldKey, $this->actionSourceOf($this->compile(withForms: true)));
        $this->assertSame(FormActionSource::FormId, $this->actionSourceOf($this->compile([['form_action' => 'form_id']], withForms: true)));
        $this->assertSame(FormActionSource::FormTitle, $this->actionSourceOf($this->compile([['form_action' => 'form_title']], withForms: true)));
    }

    public function testAnUnknownActionSourceIsRejected(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->compile([['form_action' => 'form_name']], withForms: true);
    }

    public function testWithoutTheFormBundleThereIsNoFieldType(): void
    {
        $this->assertFalse($this->compile()->has('sulu_form.dynamic.type_recaptcha'));
    }

    /**
     * Ein Projekt, das seine eigene Feldart unter einer anderen Dienstkennung
     * registriert, muss sie auch bekommen. Das Formularbundle sammelt die
     * Feldarten über das Merkmal "alias" ein, und bei zwei gleichen Aliasnamen
     * gewinnt der zuletzt eingesammelte. Dass das der Dienst des Projekts ist,
     * hängt an der Priorität am Dienst des Bundles und gehört deshalb geprüft.
     */
    public function testAnOwnFieldTypeOfTheProjectWins(): void
    {
        $container = $this->compile(withForms: true, withCompetingFieldType: true);

        $this->assertSame(['recaptcha' => 'app.recaptcha_field_type'], $this->collectedFieldTypes($container));
    }

    public function testWithoutACompetingFieldTypeTheOneOfTheBundleIsCollected(): void
    {
        $container = $this->compile(withForms: true);

        $this->assertSame(['recaptcha' => 'sulu_form.dynamic.type_recaptcha'], $this->collectedFieldTypes($container));
    }

    /**
     * Was das Formularbundle über "tagged_iterator" einsammeln würde, als
     * Zuordnung von Aliasname zu Dienstkennung.
     *
     * @return array<string, string>
     */
    private function collectedFieldTypes(ContainerBuilder $container): array
    {
        $argument = $container->getDefinition('test.form_field_types')->getArgument(0);

        $this->assertInstanceOf(IteratorArgument::class, $argument);

        $collected = [];

        foreach ($argument->getValues() as $alias => $reference) {
            $this->assertInstanceOf(Reference::class, $reference);

            $collected[(string) $alias] = (string) $reference;
        }

        return $collected;
    }

    public function testTheBadgeSettingReachesTheConfiguration(): void
    {
        $container = $this->compile([[
            'v3' => ['site_key' => 'v3-site', 'secret' => 'v3-secret'],
            'badge' => 'hidden',
        ]]);

        $config = $container->get(RecaptchaConfiguration::class);

        $this->assertInstanceOf(RecaptchaConfiguration::class, $config);
        $this->assertSame('hidden', $config->getBadge()->value);
    }

    public function testTheEntityMappingAndTheBackendMetadataArePrepended(): void
    {
        $container = new ContainerBuilder();
        $container->registerExtension(new DummyExtension('doctrine'));
        $container->registerExtension(new DummyExtension('sulu_admin'));

        (new SuluRecaptchaExtension())->prepend($container);

        $this->assertSame(
            ['SuluRecaptchaBundle'],
            \array_keys($this->section($this->section($container->getExtensionConfig('doctrine'), 'orm'), 'mappings', true)),
        );
        $this->assertSame(
            [RecaptchaAdmin::RESOURCE_KEY],
            \array_keys($this->section($container->getExtensionConfig('sulu_admin'), 'resources')),
        );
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
     * Reads one section out of a prepended extension configuration, typed, so
     * the assertions above do not work on mixed.
     *
     * @param array<mixed> $configs
     *
     * @return array<string, mixed>
     */
    private function section(array $configs, string $key, bool $nested = false): array
    {
        $first = $nested ? $configs : ($configs[0] ?? []);
        $section = \is_array($first) ? ($first[$key] ?? []) : [];

        /** @var array<string, mixed> $section */
        $section = \is_array($section) ? $section : [];

        return $section;
    }

    private function actionSourceOf(ContainerBuilder $container): FormActionSource
    {
        $fieldType = $container->get('sulu_form.dynamic.type_recaptcha');
        $this->assertInstanceOf(RecaptchaFieldType::class, $fieldType);
        $source = (new \ReflectionProperty(RecaptchaFieldType::class, 'actionSource'))->getValue($fieldType);
        $this->assertInstanceOf(FormActionSource::class, $source);

        return $source;
    }

    /**
     * @param array<mixed> $configs
     */
    private function compile(array $configs = [], bool $withBackend = false, bool $withForms = false, bool $withCompetingFieldType = false): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.environment', 'test');
        $container->setParameter('kernel.project_dir', \dirname(__DIR__, 2));
        $container->setParameter('kernel.bundles', []);

        $container->setDefinition('http_client', new Definition(MockHttpClient::class));
        $container->setAlias(HttpClientInterface::class, 'http_client');
        $container->setDefinition('logger', new Definition(NullLogger::class));
        $container->setAlias(LoggerInterface::class, 'logger');
        $container->setDefinition('request_stack', new Definition(RequestStack::class));
        $container->setAlias(RequestStack::class, 'request_stack');

        if ($withForms) {
            $container->setParameter('kernel.bundles', ['SuluFormBundle' => SuluFormBundle::class]);
        }

        if ($withBackend) {
            // The way a real kernel reports it. hasExtension() is unusable in
            // load(), see the comment in the extension.
            $container->setParameter('kernel.bundles', [
                'SuluAdminBundle' => SuluAdminBundle::class,
                'DoctrineBundle' => DoctrineBundle::class,
            ]);
            $container->setDefinition('fos_rest.view_handler', (new Definition(ViewHandlerInterface::class))->setSynthetic(true));
            $container->setAlias(ViewHandlerInterface::class, 'fos_rest.view_handler');
        }

        (new SuluRecaptchaExtension())->load($configs, $container);

        if ($withBackend) {
            // Sulu and Doctrine bring these along; a container test does not.
            foreach ([ManagerRegistry::class, RecaptchaSettingsRepository::class, ViewBuilderFactoryInterface::class, WebspaceManagerInterface::class, SecurityCheckerInterface::class] as $syntheticClass) {
                $container->setDefinition($syntheticClass, (new Definition($syntheticClass))->setSynthetic(true));
            }
        }

        if ($withForms) {
            // Wie das Formularbundle die Feldarten einsammelt.
            // So sammelt das Formularbundle seine Feldarten ein. Nachgebaut statt
            // seinen Dienst zu nehmen: Dessen Aufbau hat sich zwischen 2.x und 3.x
            // geändert, die Einsammelregel nicht.
            $container->setDefinition('test.form_field_types', (new Definition(\ArrayObject::class))
                ->setArgument(0, new TaggedIteratorArgument('sulu_form.dynamic.type', 'alias')));
        }

        if ($withCompetingFieldType) {
            // Wie ein Projekt seine eigene Feldart registriert, wenn es dafür
            // nicht die Dienstkennung des Formularbundles nimmt.
            $container->setDefinition('app.recaptcha_field_type', (new Definition(RecaptchaFieldType::class))
                ->addTag('sulu_form.dynamic.type', ['alias' => 'recaptcha']));
        }

        // Definitions are private by default; make them reachable for the assertions.
        foreach (\array_keys($container->getDefinitions()) as $id) {
            $container->getDefinition($id)->setPublic(true);
        }

        foreach ($container->getAliases() as $alias) {
            $alias->setPublic(true);
        }

        $container->compile();

        if ($withBackend) {
            $container->set('fos_rest.view_handler', $this->createStub(ViewHandlerInterface::class));

            foreach ([ManagerRegistry::class, RecaptchaSettingsRepository::class, ViewBuilderFactoryInterface::class, WebspaceManagerInterface::class, SecurityCheckerInterface::class] as $syntheticClass) {
                $container->set($syntheticClass, $this->createStub($syntheticClass));
            }
        }

        return $container;
    }
}
