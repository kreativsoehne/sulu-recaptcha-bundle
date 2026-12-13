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

namespace KreativSoehne\SuluRecaptchaBundle\Command;

use KreativSoehne\SuluRecaptchaBundle\Config\MissingTokenBehaviour;
use KreativSoehne\SuluRecaptchaBundle\Config\RecaptchaConfiguration;
use KreativSoehne\SuluRecaptchaBundle\Entity\RecaptchaSettings;
use KreativSoehne\SuluRecaptchaBundle\Repository\RecaptchaSettingsRepository;
use KreativSoehne\SuluRecaptchaBundle\Validator\Constraints\Recaptcha;
use KreativSoehne\SuluRecaptchaBundle\Verification\RecaptchaVerifierInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Shows what is configured where, and whether Google can be reached at all.
 *
 * What this command deliberately does not claim: that a secret is correct.
 * Google answers "invalid-input-response" to any check without a genuine token,
 * no matter whether the secret is right, wrong or complete nonsense, so a secret
 * cannot be proven from the console. What a wrong secret does show up as is
 * described in the closing note.
 */
#[AsCommand(
    name: 'sulu:recaptcha:check',
    description: 'Zeigt die hinterlegten reCAPTCHA-Schlüssel und prüft, ob Google erreichbar ist.',
)]
final class CheckCommand extends Command
{
    /**
     * Any token is rejected without a genuine one from the browser. It only
     * serves to see whether the endpoint answers at all.
     */
    private const PROBE_TOKEN = 'sulu-recaptcha-reachability-probe';

    public function __construct(
        private readonly RecaptchaVerifierInterface $verifier,
        private readonly RecaptchaConfiguration $defaults,
        private readonly ?RecaptchaSettingsRepository $repository = null,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $ui = new SymfonyStyle($input, $output);
        $rows = [];
        $incomplete = false;
        $withoutChallenge = [];
        $withChallenge = 0;

        foreach ($this->configurations() as $label => $configuration) {
            $rows[] = [
                $label,
                $configuration->isActive() ? 'ja' : 'nein',
                $this->pairState($configuration->getV3SiteKey(), $configuration->getV3Secret()),
                $this->pairState($configuration->getV2SiteKey(), $configuration->getV2Secret()),
                \sprintf('%.2f', $configuration->thresholdFor(Recaptcha::DEFAULT_ACTION)),
            ];

            $incomplete = $incomplete
                || $this->isHalfPair($configuration->getV3SiteKey(), $configuration->getV3Secret())
                || $this->isHalfPair($configuration->getV2SiteKey(), $configuration->getV2Secret());

            if ($configuration->hasChallenge()) {
                ++$withChallenge;

                continue;
            }

            $withoutChallenge[] = $label;
        }

        $ui->table(['Quelle', 'Aktiv', 'v3', 'v2', 'Schwellwert'], $rows);

        $deadChallenge = $this->reportMissingTokenBehaviour($ui, $withoutChallenge, $withChallenge);

        $this->reportReachability($ui);

        $ui->note([
            'Ob ein Secret stimmt, lässt sich hier nicht feststellen: Ohne echtes Token aus dem Browser',
            'antwortet Google immer mit "invalid-input-response", gleich ob das Secret richtig ist.',
            'Ein falsches Secret zeigt sich im Betrieb daran, dass jede Einsendung als "token_invalid"',
            'im Kanal sulu_recaptcha landet und alle Besucher die Checkbox bekommen.',
        ]);

        if ($incomplete) {
            $ui->error('Mindestens ein Schlüsselpaar ist halb gepflegt. Ein Site-Key ohne Secret wirkt wie gar kein Schlüssel.');

            return Command::FAILURE;
        }

        return $deadChallenge ? Command::FAILURE : Command::SUCCESS;
    }

    /**
     * Der Widerspruch, der sich im Betrieb nicht von Ordnung unterscheidet:
     * "on_missing_token: challenge" verlangt die v2-Checkbox, es ist aber keine
     * zu haben. Dann geht jede Einsendung ohne Token durch, also genau das
     * Gegenteil des Gewollten, und nichts an der Seite zeigt es an.
     *
     * Rückgabe: ob der Schalter nirgends greifen kann.
     *
     * @param list<string> $withoutChallenge Quellen ohne v2-Schlüsselpaar
     * @param int $withChallenge Anzahl der Quellen mit v2-Schlüsselpaar
     */
    private function reportMissingTokenBehaviour(SymfonyStyle $ui, array $withoutChallenge, int $withChallenge): bool
    {
        if (MissingTokenBehaviour::Challenge !== $this->defaults->getOnMissingToken() || [] === $withoutChallenge) {
            return false;
        }

        $sources = \implode(', ', $withoutChallenge);

        if (0 === $withChallenge) {
            $ui->error([
                '"on_missing_token: challenge" verlangt die v2-Checkbox, es ist aber nirgends ein v2-Schlüsselpaar hinterlegt.',
                'Der Schalter hat damit keine Wirkung: Jede Einsendung ohne Token geht durch, ohne Meldung an den Besucher.',
                'Entweder ein v2-Paar anlegen oder auf "on_missing_token: pass" zurückstellen, damit die Einstellung das sagt, was passiert.',
            ]);

            return true;
        }

        $ui->warning([
            '"on_missing_token: challenge" ist gesetzt, aber diese Quellen haben kein v2-Schlüsselpaar: ' . $sources . '.',
            'Dort geht jede Einsendung ohne Token durch. Im Log steht das als "missing_token_passed_without_challenge_configured".',
        ]);

        return false;
    }

    private function reportReachability(SymfonyStyle $ui): void
    {
        $result = $this->verifier->verify('reachability-probe', self::PROBE_TOKEN);

        if ($result->unavailable) {
            $ui->warning(\sprintf(
                'Der siteverify-Endpunkt war nicht erreichbar (%s). Im Betrieb würde jede Einsendung durchgelassen.',
                (string) $result->unavailableReason,
            ));

            return;
        }

        $ui->success('Der siteverify-Endpunkt antwortet.');
    }

    private function pairState(string $siteKey, string $secret): string
    {
        if ('' !== $siteKey && '' !== $secret) {
            return 'vollständig';
        }

        if ('' === $siteKey && '' === $secret) {
            return 'leer';
        }

        return '' === $secret ? 'Secret fehlt' : 'Site-Key fehlt';
    }

    private function isHalfPair(string $siteKey, string $secret): bool
    {
        return ('' === $siteKey) !== ('' === $secret);
    }

    /**
     * @return \Iterator<string, RecaptchaConfiguration>
     */
    private function configurations(): \Iterator
    {
        yield 'Konfigurationsdateien' => $this->defaults;

        if (!$this->repository instanceof RecaptchaSettingsRepository) {
            return;
        }

        foreach ($this->repository->findAll() as $settings) {
            if (!$settings instanceof RecaptchaSettings) {
                continue;
            }

            yield 'Webspace: ' . $settings->getWebspaceKey() => $this->defaults->withOverrides(
                enabled: $settings->isEnabled() ? null : false,
                v3SiteKey: $settings->getV3SiteKey(),
                v3Secret: $settings->getV3Secret(),
                v2SiteKey: $settings->getV2SiteKey(),
                v2Secret: $settings->getV2Secret(),
                defaultThreshold: $settings->getThreshold(),
            );
        }
    }
}
