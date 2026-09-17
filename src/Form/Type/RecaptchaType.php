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

namespace KreativSoehne\SuluRecaptchaBundle\Form\Type;

use KreativSoehne\SuluRecaptchaBundle\Config\RecaptchaConfigurationProviderInterface;
use KreativSoehne\SuluRecaptchaBundle\Validator\Constraints\Recaptcha;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\ConstraintViolationInterface;

/**
 * The field a project adds to its form. It carries both answers: the score
 * token that the script fetches in the background, and the checkbox answer that
 * only exists once the borderline case has asked for it.
 *
 * The field is unmapped, a captcha answer has no place in the entity behind the
 * form.
 */
final class RecaptchaType extends AbstractType
{
    public function __construct(
        private readonly RecaptchaConfigurationProviderInterface $configurationProvider,
        private readonly ?RequestStack $requestStack = null,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('v3', HiddenType::class, [
                'required' => false,
                'attr' => ['data-recaptcha-token' => 'v3'],
            ])
            ->add('v2', HiddenType::class, [
                'required' => false,
                'attr' => ['data-recaptcha-token' => 'v2'],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver
            ->setDefaults([
                'mapped' => false,
                'required' => false,
                'label' => false,
                'error_bubbling' => false,
                'threshold' => null,
                'action' => Recaptcha::DEFAULT_ACTION,
                'constraints' => static function (Options $options): array {
                    $threshold = $options['threshold'];
                    $action = $options['action'];

                    return [new Recaptcha(
                        threshold: \is_numeric($threshold) ? (float) $threshold : null,
                        action: \is_string($action) ? $action : Recaptcha::DEFAULT_ACTION,
                    )];
                },
            ])
            ->setAllowedTypes('threshold', ['null', 'float', 'int'])
            ->setAllowedTypes('action', 'string');
    }

    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        $config = $this->configurationProvider->current();
        $active = $config->isActive();
        $action = $options['action'];

        $view->vars['recaptcha_active'] = $active;
        $view->vars['recaptcha_action'] = \is_string($action) ? $action : Recaptcha::DEFAULT_ACTION;
        $view->vars['recaptcha_v3_site_key'] = $config->getV3SiteKey();
        $view->vars['recaptcha_v2_site_key'] = $config->getV2SiteKey();
        $view->vars['recaptcha_loading'] = $config->getEffectiveLoading()->value;
        $view->vars['recaptcha_consent_event'] = $config->getConsentEvent();
        $view->vars['recaptcha_badge'] = $config->getBadge()->value;
        $view->vars['recaptcha_consent_required'] = $config->requiresConsentAtTheForm();
        $view->vars['recaptcha_locale'] = $this->locale();
        $view->vars['recaptcha_challenge'] = $active
            && $config->hasChallenge()
            && $this->demandsChallenge($form);
    }

    public function getBlockPrefix(): string
    {
        return 'sulu_recaptcha';
    }

    /**
     * The checkbox otherwise appears in whatever language Google guesses, which
     * on a German page is regularly not German.
     */
    private function locale(): string
    {
        $request = $this->requestStack?->getCurrentRequest();

        return $request instanceof Request ? \str_replace('_', '-', $request->getLocale()) : '';
    }

    /**
     * Recognises the state "not invalid, but a checkbox is needed" on the error
     * code of the constraint. That is what turns a single validation round into
     * the fallback: Symfony renders the form again, and this time with widget.
     */
    private function demandsChallenge(FormInterface $form): bool
    {
        foreach ($form->getErrors() as $error) {
            $cause = $error instanceof FormError ? $error->getCause() : null;

            if ($cause instanceof ConstraintViolationInterface && Recaptcha::demandsChallenge($cause->getCode())) {
                return true;
            }
        }

        return false;
    }
}
