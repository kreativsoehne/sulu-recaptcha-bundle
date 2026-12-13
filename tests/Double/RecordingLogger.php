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

namespace KreativSoehne\SuluRecaptchaBundle\Tests\Double;

use Psr\Log\AbstractLogger;

/**
 * Hält fest, was das Bundle protokolliert. Die Stufe gehört zur Zusage: Ein
 * Eintrag auf "info" verschwindet in einer Standardkonfiguration in prod, weil
 * fingers_crossed erst ab "error" ausliefert.
 */
final class RecordingLogger extends AbstractLogger
{
    /**
     * @var list<array{level: string, outcome: string}>
     */
    public array $records = [];

    /**
     * Die Signatur bleibt ungetypt: psr/log 1.x schreibt sie so vor, und das
     * Bundle lässt 1.x bis 3.x zu. Eine engere Angabe hier macht die Klasse in
     * der niedrigsten erlaubten Fassung unladbar.
     *
     * @param mixed $level
     * @param string|\Stringable $message
     * @param array<array-key, mixed> $context
     */
    public function log($level, $message, array $context = []): void
    {
        $outcome = $context['outcome'] ?? null;

        $this->records[] = [
            'level' => \is_scalar($level) ? (string) $level : '',
            'outcome' => \is_string($outcome) ? $outcome : '',
        ];
    }

    /**
     * Die Stufe, auf der ein Ausgang gemeldet wurde, oder null.
     */
    public function levelOf(string $outcome): ?string
    {
        foreach ($this->records as $record) {
            if ($record['outcome'] === $outcome) {
                return $record['level'];
            }
        }

        return null;
    }
}
