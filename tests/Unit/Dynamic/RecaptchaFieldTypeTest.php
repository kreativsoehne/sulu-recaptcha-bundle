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

use KreativSoehne\SuluRecaptchaBundle\Config\FormActionSource;
use KreativSoehne\SuluRecaptchaBundle\Config\RecaptchaConfiguration;
use KreativSoehne\SuluRecaptchaBundle\Config\StaticConfigurationProvider;
use KreativSoehne\SuluRecaptchaBundle\Dynamic\RecaptchaFieldType;
use KreativSoehne\SuluRecaptchaBundle\Form\Type\RecaptchaType;
use KreativSoehne\SuluRecaptchaBundle\Tests\Double\InertValidatorFactory;
use KreativSoehne\SuluRecaptchaBundle\Validator\Constraints\Recaptcha;
use PHPUnit\Framework\TestCase;
use Sulu\Bundle\FormBundle\Entity\Form;
use Sulu\Bundle\FormBundle\Entity\FormField;
use Sulu\Bundle\FormBundle\Entity\FormTranslation;
use Symfony\Component\Form\Extension\Validator\ValidatorExtension;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormFactoryInterface;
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

    public function testByDefaultTheActionIsTheKeyOfTheField(): void
    {
        $this->assertSame('recaptcha', $this->actionOf(new RecaptchaFieldType(), $this->form(id: 7, titles: ['de' => 'Kontakt'])));
    }

    /**
     * So meldete es der häufigste Projektadapter bis 1.2.
     */
    public function testFormIdReportsOneActionPerForm(): void
    {
        $type = new RecaptchaFieldType(FormActionSource::FormId);

        $this->assertSame('form_7', $this->actionOf($type, $this->form(id: 7)));
        $this->assertSame('form', $this->actionOf($type, $this->form(id: null)));
    }

    /**
     * So meldete es ein Projektadapter bis 1.2, dessen "thresholds" an den
     * Titeln der Formulare hängt.
     */
    public function testFormTitleReportsTheTitleAsSlug(): void
    {
        $type = new RecaptchaFieldType(FormActionSource::FormTitle);

        $this->assertSame('kontakt', $this->actionOf($type, $this->form(id: 1, titles: ['de' => 'Kontakt'])));
        $this->assertSame('bewerbung_fuer_maedchen_jungen', $this->actionOf($type, $this->form(id: 1, titles: ['de' => ' Bewerbung für Mädchen & Jungen! '])));
        $this->assertSame('grosse_oeffnung', $this->actionOf($type, $this->form(id: 1, titles: ['de' => 'Große Öffnung'])));
    }

    public function testFormTitleFallsBackToTheDefaultLocale(): void
    {
        $type = new RecaptchaFieldType(FormActionSource::FormTitle);

        $this->assertSame('contact', $this->actionOf($type, $this->form(id: 1, titles: ['en' => 'Contact'], defaultLocale: 'en'), 'de'));
    }

    public function testFormTitleWithoutUsableTitleReportsTheGeneralAction(): void
    {
        $type = new RecaptchaFieldType(FormActionSource::FormTitle);

        $this->assertSame('form', $this->actionOf($type, $this->form(id: 1, titles: [])));
        $this->assertSame('form', $this->actionOf($type, $this->form(id: 1, titles: ['de' => '!!!'])));
    }

    /**
     * Aus der Konfiguration kommt der Wert als Zeichenkette.
     */
    public function testTheSourceIsAcceptedAsConfigurationValue(): void
    {
        $this->assertSame('form_7', $this->actionOf(new RecaptchaFieldType('form_id'), $this->form(id: 7)));

        $this->expectException(\ValueError::class);
        new RecaptchaFieldType('form_name');
    }

    /**
     * @param array<string, string> $titles
     */
    private function form(?int $id, array $titles = [], string $defaultLocale = 'de'): Form
    {
        $form = (new Form())->setDefaultLocale($defaultLocale);
        (new \ReflectionProperty(Form::class, 'id'))->setValue($form, $id);

        foreach ($titles as $locale => $title) {
            $form->addTranslation((new FormTranslation())->setLocale($locale)->setTitle($title)->setForm($form));
        }

        return $form;
    }

    private function actionOf(RecaptchaFieldType $type, Form $form, string $locale = 'de'): string
    {
        $builder = $this->factory()->createBuilder();
        $type->build($builder, (new FormField())->setKey('recaptcha')->setForm($form), $locale, []);

        $action = $builder->get('recaptcha')->getOption('action');
        $this->assertIsString($action);

        return $action;
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return FormBuilderInterface<mixed>
     */
    private function build(string $key, array $options): FormBuilderInterface
    {
        $builder = $this->factory()->createBuilder();
        $field = (new FormField())->setKey($key);

        (new RecaptchaFieldType())->build($builder, $field, 'de', $options);

        return $builder;
    }

    private function factory(): FormFactoryInterface
    {
        return Forms::createFormFactoryBuilder()
            ->addExtension(new ValidatorExtension(
                Validation::createValidatorBuilder()
                    ->setConstraintValidatorFactory(new InertValidatorFactory())
                    ->getValidator(),
            ))
            ->addExtension(new PreloadedExtension([new RecaptchaType(new StaticConfigurationProvider($this->configuration()))], []))
            ->getFormFactory();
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
