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
use KreativSoehne\SuluRecaptchaBundle\Config\StaticConfigurationProvider;
use KreativSoehne\SuluRecaptchaBundle\Form\Type\RecaptchaType;
use KreativSoehne\SuluRecaptchaBundle\Tests\Double\QueuedVerifier;
use KreativSoehne\SuluRecaptchaBundle\Tests\Double\Result;
use KreativSoehne\SuluRecaptchaBundle\Validator\Constraints\Recaptcha;
use KreativSoehne\SuluRecaptchaBundle\Validator\Constraints\RecaptchaValidator;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Validator\ValidatorExtension;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\Forms;
use Symfony\Component\Form\PreloadedExtension;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidatorFactory;
use Symfony\Component\Validator\ConstraintValidatorFactoryInterface;
use Symfony\Component\Validator\ConstraintValidatorInterface;
use Symfony\Component\Validator\Validation;

/**
 * The fallback as a whole, through a real form: a borderline score has to come
 * back as a form that shows the checkbox, and the second attempt with a checkbox
 * answer has to go through. Everything below this proves only its own part.
 */
final class FallbackFlowTest extends TestCase
{
    public function testABorderlineScoreComesBackAsAFormWithCheckbox(): void
    {
        $form = $this->form(new QueuedVerifier(Result::score(0.2, 'contact')));
        $form->submit(['email' => 'kontakt@example.com', 'captcha' => ['v3' => 'score-token', 'v2' => '']]);

        $this->assertTrue($form->isSubmitted());
        $this->assertFalse($form->isValid());

        $captcha = $form->get('captcha');

        $this->assertCount(1, $captcha->getErrors());
        $this->assertTrue($captcha->createView()->vars['recaptcha_challenge']);

        // The rest of the form keeps its input, the visitor does not type again.
        $this->assertSame('kontakt@example.com', $form->get('email')->getData());
    }

    public function testTheSecondAttemptWithCheckboxGoesThrough(): void
    {
        $form = $this->form(new QueuedVerifier(Result::success()));
        $form->submit(['email' => 'kontakt@example.com', 'captcha' => ['v3' => 'fresh-token', 'v2' => 'challenge-token']]);

        $this->assertTrue($form->isValid());
        $this->assertFalse($form->get('captcha')->createView()->vars['recaptcha_challenge']);
    }

    public function testAGoodScoreNeverSeesACheckbox(): void
    {
        $form = $this->form(new QueuedVerifier(Result::score(0.9, 'contact')));
        $form->submit(['email' => 'kontakt@example.com', 'captcha' => ['v3' => 'score-token', 'v2' => '']]);

        $this->assertTrue($form->isValid());
        $this->assertFalse($form->get('captcha')->createView()->vars['recaptcha_challenge']);
    }

    public function testASubmissionWithoutAnyTokenStaysUsable(): void
    {
        $form = $this->form(new QueuedVerifier());
        $form->submit(['email' => 'kontakt@example.com', 'captcha' => ['v3' => '', 'v2' => '']]);

        $this->assertTrue($form->isValid());
    }

    public function testTheCaptchaAnswerDoesNotEndUpInTheFormData(): void
    {
        $form = $this->form(new QueuedVerifier(Result::score(0.9, 'contact')));
        $form->submit(['email' => 'kontakt@example.com', 'captcha' => ['v3' => 'score-token', 'v2' => '']]);

        $this->assertSame(['email' => 'kontakt@example.com'], $form->getData());
    }

    private function form(QueuedVerifier $verifier): FormInterface
    {
        $config = new RecaptchaConfiguration(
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

        $validator = Validation::createValidatorBuilder()
            ->setConstraintValidatorFactory($this->validatorFactory(new RecaptchaValidator($verifier, new StaticConfigurationProvider($config))))
            ->getValidator();

        $factory = Forms::createFormFactoryBuilder()
            ->addExtension(new ValidatorExtension($validator))
            ->addExtension(new PreloadedExtension([new RecaptchaType(new StaticConfigurationProvider($config))], []))
            ->getFormFactory();

        return $factory->createBuilder(FormType::class, null, ['data' => ['email' => '']])
            ->add('email', TextType::class)
            ->add('captcha', RecaptchaType::class, ['action' => 'contact'])
            ->getForm();
    }

    private function validatorFactory(RecaptchaValidator $recaptchaValidator): ConstraintValidatorFactoryInterface
    {
        return new class($recaptchaValidator) implements ConstraintValidatorFactoryInterface {
            private readonly ConstraintValidatorFactory $fallback;

            public function __construct(private readonly RecaptchaValidator $recaptchaValidator)
            {
                $this->fallback = new ConstraintValidatorFactory();
            }

            public function getInstance(Constraint $constraint): ConstraintValidatorInterface
            {
                return $constraint instanceof Recaptcha
                    ? $this->recaptchaValidator
                    : $this->fallback->getInstance($constraint);
            }
        };
    }
}
