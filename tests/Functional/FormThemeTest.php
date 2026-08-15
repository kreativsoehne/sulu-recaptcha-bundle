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
use KreativSoehne\SuluRecaptchaBundle\Twig\RecaptchaExtension;
use KreativSoehne\SuluRecaptchaBundle\Twig\RecaptchaRuntime;
use KreativSoehne\SuluRecaptchaBundle\Validator\Constraints\Recaptcha;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Twig\Extension\FormExtension;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Bridge\Twig\Form\TwigRendererEngine;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormRenderer;
use Symfony\Component\Form\Forms;
use Symfony\Component\Form\PreloadedExtension;
use Symfony\Component\Translation\IdentityTranslator;
use Symfony\Component\Validator\ConstraintViolation;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\RuntimeLoader\FactoryRuntimeLoader;

/**
 * Renders the shipped form theme the way a project does, so a broken block name
 * or a forgotten data attribute fails here and not on a live contact form.
 */
final class FormThemeTest extends TestCase
{
    private RecaptchaConfiguration $config;

    public function testTheWidgetCarriesBothFieldsAndTheDataAttributes(): void
    {
        $html = $this->render($this->form(options: ['action' => 'contact']));

        $this->assertStringContainsString('data-sulu-recaptcha', $html);
        $this->assertStringContainsString('data-action="contact"', $html);
        $this->assertStringContainsString('data-loading="on_interaction"', $html);
        $this->assertStringContainsString('data-consent-event="sulu-recaptcha:consent"', $html);
        $this->assertStringContainsString('data-v3-site-key="v3-site-key"', $html);
        $this->assertStringContainsString('data-recaptcha-token="v3"', $html);
        $this->assertStringContainsString('data-recaptcha-token="v2"', $html);
        $this->assertStringContainsString('type="hidden"', $html);
    }

    public function testTheBadgeSettingAndTheLocaleReachTheScript(): void
    {
        $html = $this->render($this->form($this->configuration(badge: 'hidden')));

        $this->assertStringContainsString('data-badge="hidden"', $html);
        $this->assertStringContainsString('data-locale=', $html);
    }

    public function testTheSecretNeverReachesTheMarkup(): void
    {
        $html = $this->render($this->form());

        $this->assertStringNotContainsString('v3-secret', $html);
        $this->assertStringNotContainsString('v2-secret', $html);
    }

    /**
     * The keys come from the backend, so an editor must not be able to break
     * out of the attribute with them.
     */
    public function testASiteKeyCannotBreakOutOfItsAttribute(): void
    {
        $html = $this->render($this->form($this->configuration(v3SiteKey: '"><script>alert(1)</script>')));

        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringContainsString('&quot;&gt;&lt;script&gt;', $html);
    }

    public function testTheLoaderScriptIsPrintedWithDefer(): void
    {
        $html = $this->render($this->form());

        $this->assertStringContainsString('<script defer src="/bundles/sulurecaptcha/recaptcha.js"></script>', $html);
    }

    public function testTheCheckboxAppearsOnlyAfterTheBorderlineCase(): void
    {
        $this->assertStringNotContainsString('data-recaptcha-challenge', $this->render($this->form()));

        $form = $this->form();
        $violation = new ConstraintViolation('message', 'message', [], null, 'data', null, null, Recaptcha::CHALLENGE_REQUIRED_ERROR);
        $form->addError(new FormError('message', 'message', [], null, $violation));

        $html = $this->render($form);

        $this->assertStringContainsString('data-recaptcha-challenge', $html);
        $this->assertStringContainsString('data-v2-site-key="v2-site-key"', $html);
        $this->assertStringContainsString('data-recaptcha-hint="consent"', $html);
        $this->assertStringContainsString('data-recaptcha-hint="unavailable"', $html);
        $this->assertStringContainsString('role="alert"', $html);
        $this->assertStringContainsString('tabindex="-1"', $html);
    }

    public function testAnInactiveBundleRendersNothingAtAll(): void
    {
        $html = \trim($this->render($this->form($this->configuration(v3Secret: ''))));

        $this->assertSame('', $html);
    }

    /**
     * @param array<string, mixed> $options
     */
    private function form(?RecaptchaConfiguration $config = null, array $options = []): FormInterface
    {
        $this->config = $config ?? $this->configuration();

        $factory = Forms::createFormFactoryBuilder()
            ->addExtension(new PreloadedExtension([new RecaptchaType(new StaticConfigurationProvider($this->config))], []))
            ->getFormFactory();

        return $factory->createNamed('captcha', RecaptchaType::class, null, $options);
    }

    private function render(FormInterface $form): string
    {
        $twig = new Environment(new FilesystemLoader([
            \dirname(__DIR__, 2) . '/src/Resources/views/form',
            \dirname((string) (new \ReflectionClass(FormExtension::class))->getFileName(), 2) . '/Resources/views/Form',
        ]));

        $twig->addExtension(new TranslationExtension(new IdentityTranslator()));
        $twig->addExtension(new FormExtension());
        $twig->addExtension(new RecaptchaExtension());

        $renderer = new FormRenderer(new TwigRendererEngine(['form_div_layout.html.twig', 'recaptcha.html.twig'], $twig));

        $twig->addRuntimeLoader(new FactoryRuntimeLoader([
            FormRenderer::class => static fn (): FormRenderer => $renderer,
            RecaptchaRuntime::class => fn (): RecaptchaRuntime => new RecaptchaRuntime(new StaticConfigurationProvider($this->config)),
        ]));

        return $renderer->searchAndRenderBlock($form->createView(), 'widget');
    }

    private function configuration(string $v3Secret = 'v3-secret', string $badge = 'visible', string $v3SiteKey = 'v3-site-key'): RecaptchaConfiguration
    {
        return new RecaptchaConfiguration(
            enabled: true,
            v3SiteKey: $v3SiteKey,
            v3Secret: $v3Secret,
            v2SiteKey: 'v2-site-key',
            v2Secret: 'v2-secret',
            defaultThreshold: 0.5,
            thresholds: [],
            loading: 'on_interaction',
            consentEvent: 'sulu-recaptcha:consent',
            onMissingToken: 'pass',
            badge: $badge,
        );
    }
}
