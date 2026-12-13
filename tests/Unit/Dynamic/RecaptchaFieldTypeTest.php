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

namespace KreativSoehne\SuluRecaptchaBundle\Tests\Unit\Dynamic;

use KreativSoehne\SuluRecaptchaBundle\Config\RecaptchaConfiguration;
use KreativSoehne\SuluRecaptchaBundle\Config\StaticConfigurationProvider;
use KreativSoehne\SuluRecaptchaBundle\Dynamic\RecaptchaFieldType;
use KreativSoehne\SuluRecaptchaBundle\Form\Type\RecaptchaType;
use KreativSoehne\SuluRecaptchaBundle\Tests\Double\InertValidatorFactory;
use KreativSoehne\SuluRecaptchaBundle\Validator\Constraints\Recaptcha;
use PHPUnit\Framework\TestCase;
use Sulu\Bundle\FormBundle\Entity\FormField;
use Symfony\Component\Form\Extension\Validator\ValidatorExtension;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\Forms;
use Symfony\Component\Form\PreloadedExtension;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Validation;

/**
 * Der Adapter, den bis 1.1.2 jedes Projekt selbst schrieb.
 *
 * Geprüft wird hier genau das, woran es in einem Projekt scheiterte: Das leere
 * Array, das DynamicFormType für "constraints" mitgibt, darf die Prüfung nicht
 * aushebeln.
 */
final class RecaptchaFieldTypeTest extends TestCase
{
    public function testTheFieldIsCheckedEvenWithTheOptionsDynamicFormTypeHandsOver(): void
    {
        $form = $this->build('widerruf', ['constraints' => [], 'label' => 'Widerruf', 'required' => false]);

        $constraints = $this->constraintsOf($form, 'widerruf');

        $this->assertCount(1, $constraints);
        $this->assertInstanceOf(Recaptcha::class, $constraints[0]);
        $this->assertSame('widerruf', $constraints[0]->action);
    }

    /**
     * Ein Pflichtfeld bringt ein NotBlank mit. Es darf nicht verloren gehen.
     */
    public function testAForeignConstraintFromTheFormBundleSurvives(): void
    {
        $constraints = $this->constraintsOf(
            $this->build('kontakt', ['constraints' => [new NotBlank()]]),
            'kontakt',
        );

        $this->assertCount(2, $constraints);
        $this->assertInstanceOf(NotBlank::class, $constraints[0]);
        $this->assertInstanceOf(Recaptcha::class, $constraints[1]);
    }

    public function testTheFieldCarriesNoDataAndNoLabel(): void
    {
        $child = $this->build('kontakt', ['label' => 'Kontakt'])->get('kontakt');

        $this->assertFalse($child->getOption('mapped'));
        $this->assertFalse($child->getOption('label'));
    }

    public function testTheBackendFormComesFromTheFormBundle(): void
    {
        $path = (new RecaptchaFieldType())->getConfiguration()->getXmlPath();

        $this->assertFileExists($path);
        $this->assertStringEndsWith('form-fields/field_recaptcha.xml', $path);
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return FormBuilderInterface<mixed>
     */
    private function build(string $key, array $options): FormBuilderInterface
    {
        $factory = Forms::createFormFactoryBuilder()
            ->addExtension(new ValidatorExtension(
                Validation::createValidatorBuilder()
                    ->setConstraintValidatorFactory(new InertValidatorFactory())
                    ->getValidator(),
            ))
            ->addExtension(new PreloadedExtension([new RecaptchaType(new StaticConfigurationProvider($this->configuration()))], []))
            ->getFormFactory();

        $builder = $factory->createBuilder();
        $field = (new FormField())->setKey($key);

        (new RecaptchaFieldType())->build($builder, $field, 'de', $options);

        return $builder;
    }

    /**
     * @param FormBuilderInterface<mixed> $builder
     *
     * @return list<Constraint>
     */
    private function constraintsOf(FormBuilderInterface $builder, string $key): array
    {
        $constraints = $builder->get($key)->getOption('constraints');

        $this->assertIsArray($constraints);
        $this->assertContainsOnlyInstancesOf(Constraint::class, $constraints);

        return \array_values($constraints);
    }

    private function configuration(): RecaptchaConfiguration
    {
        return new RecaptchaConfiguration(
            enabled: true,
            v3SiteKey: 'v3-site-key',
            v3Secret: 'v3-secret',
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
