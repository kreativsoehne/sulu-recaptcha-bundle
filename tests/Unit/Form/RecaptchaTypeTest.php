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

namespace KreativSoehne\SuluRecaptchaBundle\Tests\Unit\Form;

use KreativSoehne\SuluRecaptchaBundle\Config\RecaptchaConfiguration;
use KreativSoehne\SuluRecaptchaBundle\Config\StaticConfigurationProvider;
use KreativSoehne\SuluRecaptchaBundle\Form\Type\RecaptchaType;
use KreativSoehne\SuluRecaptchaBundle\Tests\Double\InertValidatorFactory;
use KreativSoehne\SuluRecaptchaBundle\Validator\Constraints\Recaptcha;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Extension\Validator\ValidatorExtension;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\Forms;
use Symfony\Component\Form\PreloadedExtension;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\Validation;

final class RecaptchaTypeTest extends TestCase
{
    public function testBothAnswersAreSubmittedAsHiddenFields(): void
    {
        $form = $this->form();
        $form->submit(['v3' => 'score-token', 'v2' => 'challenge-token']);

        $this->assertTrue($form->isSynchronized());
        $this->assertSame(['v3' => 'score-token', 'v2' => 'challenge-token'], $form->getData());
    }

    public function testTheFieldIsUnmappedSoNothingLandsInTheEntity(): void
    {
        $form = $this->form();

        $this->assertFalse($form->getConfig()->getOption('mapped'));
        $this->assertFalse($form->getConfig()->getOption('required'));
    }

    public function testTheConstraintTakesOverActionAndThreshold(): void
    {
        $constraint = $this->constraintOf($this->form(options: ['action' => 'domain_search', 'threshold' => 0.3]));

        $this->assertSame('domain_search', $constraint->action);
        $this->assertEqualsWithDelta(0.3, $constraint->threshold, \PHP_FLOAT_EPSILON);
    }

    public function testWithoutAnOwnActionTheDefaultApplies(): void
    {
        $constraint = $this->constraintOf($this->form());

        $this->assertSame(Recaptcha::DEFAULT_ACTION, $constraint->action);
        $this->assertNull($constraint->threshold);
    }

    /**
     * Der Fall, der auf www.sn-plus.de drei Monate lang jede Einsendung
     * durchliess: DynamicFormType aus sulu/form-bundle setzt fuer jedes Feld
     * "constraints" auf ein leeres Array. Als Vorgabewert verdraengte dieses
     * Array die Einschraenkung, der Validator lief nie.
     */
    public function testAnEmptyArrayDoesNotRemoveTheConstraint(): void
    {
        $constraint = $this->constraintOf($this->form(options: ['constraints' => [], 'action' => 'widerruf']));

        $this->assertSame('widerruf', $constraint->action);
    }

    public function testForeignConstraintsSurvive(): void
    {
        $constraints = $this->constraintsOf($this->form(options: ['constraints' => [new NotBlank()]]));

        $this->assertCount(2, $constraints);
        $this->assertInstanceOf(NotBlank::class, $constraints[0]);
    }

    public function testASingleForeignConstraintSurvives(): void
    {
        $constraints = $this->constraintsOf($this->form(options: ['constraints' => new NotBlank()]));

        $this->assertCount(2, $constraints);
        $this->assertInstanceOf(NotBlank::class, $constraints[0]);
    }

    /**
     * Ein Adapter, der die Einschraenkung selbst anhaengt, soll sie nicht doppelt
     * bekommen: zwei Pruefungen waeren zwei Anfragen an Google mit demselben Token,
     * und die zweite wuerde als verbraucht abgelehnt.
     */
    public function testAnAlreadyAttachedConstraintIsNotDuplicated(): void
    {
        $constraints = $this->constraintsOf($this->form(options: [
            'constraints' => [new Recaptcha(action: 'eigene')],
            'action' => 'andere',
        ]));

        $this->assertCount(1, $constraints);
        $this->assertSame('eigene', $this->constraintOf($this->form(options: [
            'constraints' => [new Recaptcha(action: 'eigene')],
            'action' => 'andere',
        ]))->action);
    }

    public function testTheViewCarriesWhatTheScriptNeeds(): void
    {
        $view = $this->form(options: ['action' => 'contact'])->createView();

        $this->assertTrue($view->vars['recaptcha_active']);
        $this->assertSame('contact', $view->vars['recaptcha_action']);
        $this->assertSame('v3-site-key', $view->vars['recaptcha_v3_site_key']);
        $this->assertSame('v2-site-key', $view->vars['recaptcha_v2_site_key']);
        $this->assertSame('on_interaction', $view->vars['recaptcha_loading']);
        $this->assertSame('sulu-recaptcha:consent', $view->vars['recaptcha_consent_event']);
        $this->assertFalse($view->vars['recaptcha_challenge']);
    }

    public function testAnUnconfiguredBundleRendersNoWidget(): void
    {
        $view = $this->form($this->configuration(v3Secret: ''))->createView();

        $this->assertFalse($view->vars['recaptcha_active']);
    }

    /**
     * @return \Iterator<string, array{string}>
     */
    public static function challengeCodeProvider(): \Iterator
    {
        yield 'score too low' => [Recaptcha::CHALLENGE_REQUIRED_ERROR];
        yield 'checkbox was wrong' => [Recaptcha::CHALLENGE_FAILED_ERROR];
    }

    #[DataProvider('challengeCodeProvider')]
    public function testBothChallengeCodesMakeTheWidgetAppear(string $code): void
    {
        $form = $this->form();
        $this->addViolation($form, $code);

        $this->assertTrue($form->createView()->vars['recaptcha_challenge']);
    }

    public function testAnUnrelatedErrorDoesNotMakeTheWidgetAppear(): void
    {
        $form = $this->form();
        $this->addViolation($form, 'some-other-code');

        $this->assertFalse($form->createView()->vars['recaptcha_challenge']);
    }

    public function testWithoutConfiguredCheckboxKeysTheWidgetStaysAway(): void
    {
        $form = $this->form($this->configuration(v2Secret: ''));
        $this->addViolation($form, Recaptcha::CHALLENGE_REQUIRED_ERROR);

        $this->assertFalse($form->createView()->vars['recaptcha_challenge']);
    }

    /**
     * @param array<string, mixed> $options
     */
    private function form(?RecaptchaConfiguration $config = null, array $options = []): FormInterface
    {
        $factory = Forms::createFormFactoryBuilder()
            // Die Validator-Erweiterung definiert "constraints" am Elterntyp mit
            // eigenen erlaubten Typen und eigenem Normalizer. Ohne sie wuerde der
            // Test eine Kette pruefen, die es in keiner Anwendung gibt.
            ->addExtension(new ValidatorExtension(
                Validation::createValidatorBuilder()
                    ->setConstraintValidatorFactory(new InertValidatorFactory())
                    ->getValidator(),
            ))
            ->addExtension(new PreloadedExtension([new RecaptchaType(new StaticConfigurationProvider($config ?? $this->configuration()))], []))
            ->getFormFactory();

        return $factory->create(RecaptchaType::class, null, $options);
    }

    private function constraintOf(FormInterface $form): Recaptcha
    {
        foreach ($this->constraintsOf($form) as $constraint) {
            if ($constraint instanceof Recaptcha) {
                return $constraint;
            }
        }

        $this->fail('Das Feld traegt keine Recaptcha-Einschraenkung.');
    }

    /**
     * @return Constraint[]
     */
    private function constraintsOf(FormInterface $form): array
    {
        $constraints = $form->getConfig()->getOption('constraints');

        $this->assertIsArray($constraints);
        $this->assertContainsOnlyInstancesOf(Constraint::class, $constraints);

        return \array_values($constraints);
    }

    private function addViolation(FormInterface $form, string $code): void
    {
        $violation = new ConstraintViolation('message', 'message', [], null, 'data', null, null, $code);

        $form->addError(new FormError('message', 'message', [], null, $violation));
    }

    private function configuration(
        string $v3Secret = 'v3-secret',
        string $v2Secret = 'v2-secret',
    ): RecaptchaConfiguration {
        return new RecaptchaConfiguration(
            enabled: true,
            v3SiteKey: 'v3-site-key',
            v3Secret: $v3Secret,
            v2SiteKey: 'v2-site-key',
            v2Secret: $v2Secret,
            defaultThreshold: 0.5,
            thresholds: [],
            loading: 'on_interaction',
            consentEvent: 'sulu-recaptcha:consent',
            onMissingToken: 'pass',
        );
    }
}
