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

namespace KreativSoehne\SuluRecaptchaBundle\Repository;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use KreativSoehne\SuluRecaptchaBundle\Entity\RecaptchaSettings;

/**
 * @extends ServiceEntityRepository<RecaptchaSettings>
 */
class RecaptchaSettingsRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, RecaptchaSettings::class);
    }

    public function findByWebspaceKey(string $webspaceKey): ?RecaptchaSettings
    {
        return $this->findOneBy(['webspaceKey' => $webspaceKey]);
    }

    public function save(RecaptchaSettings $settings): void
    {
        $entityManager = $this->getEntityManager();
        $entityManager->persist($settings);
        $entityManager->flush();
    }
}
