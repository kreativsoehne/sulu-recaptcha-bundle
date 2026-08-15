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

use KreativSoehne\SuluRecaptchaBundle\Config\RecaptchaConfiguration;
use KreativSoehne\SuluRecaptchaBundle\Entity\RecaptchaSettings;
use KreativSoehne\SuluRecaptchaBundle\Repository\RecaptchaSettingsRepository;
use KreativSoehne\SuluRecaptchaBundle\Verification\RecaptchaVerifierInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Checks the stored secrets against Google before a typo shows up in the log of
 * missed contact requests.
 *
 * The trick is a deliberately invalid token: Google answers
 * "invalid-input-response" when the secret is right and only the token is
 * rubbish, and "invalid-input-secret" when the secret itself is wrong. No valid
 * token needed, and none can be produced from the console anyway.
 */
#[AsCommand(
    name: 'sulu:recaptcha:check',
    description: 'Prüft die hinterlegten reCAPTCHA-Schlüssel gegen Google.',
)]
final class CheckCommand extends Command
{
    private const PROBE_TOKEN = 'sulu-recaptcha-probe';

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
        $failed = false;

        foreach ($this->configurations() as $label => $configuration) {
            $ui->section($label);

            if (!$configuration->isActive()) {
                $ui->warning('Kein v3-Schlüsselpaar hinterlegt. Das Bundle ist hier inaktiv und lässt jede Einsendung durch.');

                continue;
            }

            $failed = $this->checkPair($ui, 'v3', $configuration->getV3Secret()) || $failed;

            if (!$configuration->hasChallenge()) {
                $ui->warning('Kein v2-Schlüsselpaar hinterlegt. Ein zu niedriger Score hat damit keinen Rückfall und geht durch.');

                continue;
            }

            $failed = $this->checkPair($ui, 'v2', $configuration->getV2Secret()) || $failed;
        }

        if ($failed) {
            $ui->error('Mindestens ein Secret wurde von Google nicht akzeptiert.');

            return Command::FAILURE;
        }

        $ui->success('Alle geprüften Secrets werden von Google akzeptiert.');

        return Command::SUCCESS;
    }

    /**
     * @return bool whether the check failed
     */
    private function checkPair(SymfonyStyle $ui, string $version, string $secret): bool
    {
        $result = $this->verifier->verify($secret, self::PROBE_TOKEN);

        if ($result->unavailable) {
            $ui->warning(\sprintf('%s: Google war nicht erreichbar (%s). Im Betrieb würde eine Einsendung hier durchgelassen.', $version, (string) $result->unavailableReason));

            return false;
        }

        if ($result->isConfigurationFailure()) {
            $ui->text(\sprintf('<error>%s: Secret abgelehnt</error> (%s)', $version, \implode(', ', $result->errorCodes)));

            return true;
        }

        $ui->text(\sprintf('<info>%s: Secret akzeptiert</info>', $version));

        return false;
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
