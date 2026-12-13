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

use KreativSoehne\SuluRecaptchaBundle\Form\Type\RecaptchaType;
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
 * Die Action heißt wie der Schlüssel des Feldes im Formular. Damit lässt sich der
 * Schwellwert je Formular über "thresholds" einstellen, ohne Code zu ändern, und
 * der Schlüssel bleibt auch dann stehen, wenn die Redaktion den Titel des
 * Formulars ändert.
 */
/*
 * Nicht final: Ein Projekt, das die Action anders bestimmt, soll build()
 * überschreiben können und die Anbindung ans Backend-Formular erben.
 */
class RecaptchaFieldType implements FormFieldTypeInterface
{
    use SimpleTypeTrait;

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

        $options['action'] = $field->getKey();

        // "constraints" bleibt unangetastet. DynamicFormType gibt hier ein leeres
        // Array mit, in das es bei einem Pflichtfeld ein NotBlank gelegt hat.
        // RecaptchaType hängt seine eigene Einschränkung an, was immer drinsteht.
        $builder->add($field->getKey(), RecaptchaType::class, $options);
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
