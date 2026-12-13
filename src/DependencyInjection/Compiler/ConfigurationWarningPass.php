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

namespace KreativSoehne\SuluRecaptchaBundle\DependencyInjection\Compiler;

use KreativSoehne\SuluRecaptchaBundle\Config\MissingTokenBehaviour;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Meldet einen Widerspruch in der Konfiguration schon beim Bauen des Containers,
 * statt erst bei der ersten Einsendung.
 *
 * Gemeint ist: "on_missing_token: challenge" verlangt die v2-Checkbox, es ist
 * aber kein v2-Schlüsselpaar hinterlegt. Dann hat der Schalter keine Wirkung und
 * jede Einsendung ohne Token geht durch, also genau das Gegenteil des Gewollten.
 *
 * Kein Abbruch, nur ein Eintrag im Compiler-Log. Die Schlüssel können auch je
 * Webspace aus der Datenbank kommen, davon weiß der Container nichts.
 *
 * Grenzen, die man kennen muss: Kommen die Schlüssel aus Umgebungsvariablen,
 * steht hier nur der Platzhalter und der ist nie leer. Dieser Pass erkennt also
 * nur den Fall, in dem die Konfigurationsdatei selbst nichts hinterlegt.
 * Vollständig prüft erst "sulu:recaptcha:check", der sowohl die aufgelösten
 * Werte als auch die Datenbank sieht.
 */
final class ConfigurationWarningPass implements CompilerPassInterface
{
    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasParameter('sulu_recaptcha.on_missing_token')) {
            return;
        }

        if (false === $this->parameter($container, 'sulu_recaptcha.enabled')) {
            return;
        }

        if (MissingTokenBehaviour::Challenge->value !== $this->parameter($container, 'sulu_recaptcha.on_missing_token')) {
            return;
        }

        // Ohne v3-Paar prüft das Bundle ohnehin nichts, der Hinweis ginge ins Leere.
        if ($this->isEmptyPair($container, 'v3')) {
            return;
        }

        if (!$this->isEmptyPair($container, 'v2')) {
            return;
        }

        $container->log($this, 'sulu_recaptcha: "on_missing_token: challenge" verlangt die v2-Checkbox, es ist aber kein v2-Schlüsselpaar konfiguriert. Solange auch im Backend keines hinterlegt ist, geht jede Einsendung ohne Token durch. Prüfen mit "bin/console sulu:recaptcha:check".');
    }

    private function isEmptyPair(ContainerBuilder $container, string $version): bool
    {
        return '' === $this->parameter($container, 'sulu_recaptcha.' . $version . '_site_key')
            && '' === $this->parameter($container, 'sulu_recaptcha.' . $version . '_secret');
    }

    private function parameter(ContainerBuilder $container, string $name): mixed
    {
        return $container->hasParameter($name) ? $container->getParameter($name) : null;
    }
}
