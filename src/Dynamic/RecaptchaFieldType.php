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

namespace KreativSoehne\SuluRecaptchaBundle\Dynamic;

use KreativSoehne\SuluRecaptchaBundle\Config\FormActionSource;
use KreativSoehne\SuluRecaptchaBundle\Form\Type\RecaptchaType;
use KreativSoehne\SuluRecaptchaBundle\Validator\Constraints\Recaptcha;
use Sulu\Bundle\FormBundle\Dynamic\FormFieldTypeConfiguration;
use Sulu\Bundle\FormBundle\Dynamic\FormFieldTypeInterface;
use Sulu\Bundle\FormBundle\Dynamic\Types\SimpleTypeTrait;
use Sulu\Bundle\FormBundle\Entity\FormField;
use Sulu\Bundle\FormBundle\SuluFormBundle;
use Symfony\Component\Form\FormBuilderInterface;

/**
 * Die Feldart "recaptcha" für die dynamischen Formulare aus sulu/form-bundle.
 *
 * Das Formularbundle bringt eine eigene mit, registriert sie aber nur, wenn
 * excelwebzone/recaptcha-bundle installiert ist. Dieses Paket ist abgekündigt
 * und rendert die v2-Checkbox für jeden Besucher. Ist es nicht installiert, ist
 * der Aliasname "recaptcha" frei und diese Feldart nimmt ihn ein.
 *
 * Bis zur Fassung 1.1.2 war das ausdrücklich Sache des Projekts. Neun Projekte
 * schrieben daraufhin neun Adapter, von denen einer die Einschränkung verlor und
 * das Captcha drei Monate lang zur Zierde machte. Seit 1.2.0 hängt RecaptchaType
 * seine Einschränkung selbst an, und was von einem Adapter übrig bleibt, ist so
 * wenig, dass es hierher gehört.
 *
 * Woher die Action kommt, legt "form_action" in der Konfiguration fest. Standard
 * ist der Schlüssel des Feldes im Formular: Damit lässt sich der Schwellwert je
 * Formular über "thresholds" einstellen, ohne Code zu ändern, und der Schlüssel
 * bleibt auch dann stehen, wenn die Redaktion den Titel des Formulars ändert.
 * "form_id" und "form_title" bilden die zwei Varianten nach, die Projekte bis
 * 1.2 in eigenen Adaptern geschrieben haben, damit diese ohne Änderung im
 * Verhalten wegfallen können.
 */
/*
 * Nicht final: Ein Projekt, das die Action noch anders bestimmt, überschreibt
 * action() und erbt den Rest samt Anbindung ans Backend-Formular.
 */
class RecaptchaFieldType implements FormFieldTypeInterface
{
    use SimpleTypeTrait;

    private readonly FormActionSource $actionSource;

    public function __construct(FormActionSource|string $actionSource = FormActionSource::FieldKey)
    {
        $this->actionSource = \is_string($actionSource) ? FormActionSource::from($actionSource) : $actionSource;
    }

    public function getConfiguration(): FormFieldTypeConfiguration
    {
        return new FormFieldTypeConfiguration(
            'sulu_form.type.recaptcha',
            $this->backendFormPath(),
            'special',
        );
    }

    /**
     * @param FormBuilderInterface<mixed> $builder
     * @param array<string, mixed> $options
     */
    public function build(FormBuilderInterface $builder, FormField $field, string $locale, array $options): void
    {
        // Das Feld trägt keine Daten: Es steht nicht im Datensatz der Einsendung
        // und taucht in keiner Mail auf.
        $options['mapped'] = false;

        // Keine Beschriftung. Der Titel aus dem Backend benennt das Feld dort in
        // der Liste; vor dem Besucher steht im Normalfall nichts, was eine
        // Beschriftung hätte, denn v3 läuft unsichtbar im Hintergrund. Ohne das
        // hier setzt das Formularbundle den Titel als Label, und die Seite zeigt
        // eine Zeile über einem leeren Feld.
        $options['label'] = false;

        $options['action'] = $this->action($field, $locale);

        // "constraints" bleibt unangetastet. DynamicFormType gibt hier ein leeres
        // Array mit, in das es bei einem Pflichtfeld ein NotBlank gelegt hat.
        // RecaptchaType hängt seine eigene Einschränkung an, was immer drinsteht.
        $builder->add($field->getKey(), RecaptchaType::class, $options);
    }

    /**
     * Die Action, die an Google gemeldet wird, und zugleich der Schlüssel in
     * "thresholds". Google lässt darin nur Buchstaben, Ziffern, Unterstrich und
     * Schrägstrich zu.
     */
    protected function action(FormField $field, string $locale): string
    {
        return match ($this->actionSource) {
            FormActionSource::FieldKey => $field->getKey(),
            FormActionSource::FormId => $this->formIdAction($field),
            FormActionSource::FormTitle => $this->formTitleAction($field, $locale),
        };
    }

    /**
     * Ein noch nicht gespeichertes Formular hat keine ID. Dann gilt die
     * allgemeine Action und mit ihr default_threshold.
     */
    private function formIdAction(FormField $field): string
    {
        $id = $field->getForm()->getId();

        return null !== $id ? 'form_' . $id : Recaptcha::DEFAULT_ACTION;
    }

    /**
     * "Kontaktformular für Mieter" wird zu "kontaktformular_fuer_mieter". Fehlt
     * der Titel in der Sprache, gilt der der Standardsprache des Formulars. Wird
     * das Formular umbenannt, ändert sich die Action, und es gilt wieder
     * default_threshold, bis "thresholds" nachgezogen ist.
     */
    private function formTitleAction(FormField $field, string $locale): string
    {
        $title = $field->getForm()->getTranslation($locale, false, true)?->getTitle();

        if (null === $title) {
            return Recaptcha::DEFAULT_ACTION;
        }

        $slug = \strtolower(\strtr($title, [
            'ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss',
            'Ä' => 'Ae', 'Ö' => 'Oe', 'Ü' => 'Ue',
        ]));
        $slug = \trim((string) \preg_replace('/[^a-z0-9]+/', '_', $slug), '_');

        return '' !== $slug ? $slug : Recaptcha::DEFAULT_ACTION;
    }

    /**
     * Das Backend-Formular der Feldart, also Titel und Kurztitel, kommt aus dem
     * Formularbundle selbst. Eine eigene Kopie hier würde bei jeder Änderung dort
     * auseinanderlaufen, ein fester Pfad nach "vendor/" würde in jedem Projekt
     * mit abweichendem Verzeichnis brechen.
     */
    private function backendFormPath(): string
    {
        $file = (new \ReflectionClass(SuluFormBundle::class))->getFileName();

        return \is_string($file)
            ? \dirname($file) . '/Resources/config/form-fields/field_recaptcha.xml'
            : '';
    }
}
