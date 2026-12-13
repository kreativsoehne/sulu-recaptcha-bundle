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

use KreativSoehne\SuluRecaptchaBundle\Validator\Constraints\Recaptcha;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidatorFactory;
use Symfony\Component\Validator\ConstraintValidatorInterface;

/**
 * Hält die Recaptcha-Einschränkung in Formulartests still.
 *
 * Der Form-Typ-Test prüft, was am Feld hängt, nicht was Google antwortet. Ohne
 * diese Fabrik würde die Standardfabrik den echten Validator ohne seine beiden
 * Abhängigkeiten zu bauen versuchen. Alle übrigen Einschränkungen bekommen
 * weiterhin ihren eigenen Validator, ein NotBlank prüft also wirklich.
 */
final class InertValidatorFactory extends ConstraintValidatorFactory
{
    private ?NoopValidator $noop = null;

    public function getInstance(Constraint $constraint): ConstraintValidatorInterface
    {
        if ($constraint instanceof Recaptcha) {
            return $this->noop ??= new NoopValidator();
        }

        return parent::getInstance($constraint);
    }
}
