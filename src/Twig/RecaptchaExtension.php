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

namespace KreativSoehne\SuluRecaptchaBundle\Twig;

use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

final class RecaptchaExtension extends AbstractExtension
{
    /**
     * @return TwigFunction[]
     */
    public function getFunctions(): array
    {
        return [
            new TwigFunction(
                'sulu_recaptcha_script',
                [RecaptchaRuntime::class, 'scriptTag'],
                ['is_safe' => ['html']],
            ),
            new TwigFunction(
                'sulu_recaptcha_notice',
                [RecaptchaRuntime::class, 'notice'],
                ['is_safe' => ['html']],
            ),
            new TwigFunction(
                'sulu_recaptcha_active',
                [RecaptchaRuntime::class, 'isActive'],
            ),
        ];
    }
}
