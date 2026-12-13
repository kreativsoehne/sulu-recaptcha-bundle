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
     * @param array<array-key, mixed> $context
     */
    public function log(mixed $level, string|\Stringable $message, array $context = []): void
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
