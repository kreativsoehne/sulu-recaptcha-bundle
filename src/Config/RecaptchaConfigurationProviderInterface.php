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

namespace KreativSoehne\SuluRecaptchaBundle\Config;

interface RecaptchaConfigurationProviderInterface
{
    /**
     * The settings that apply to the current request. In a project with several
     * website branches that depends on the webspace, which is why nobody may
     * hold on to the returned object beyond the request.
     */
    public function current(): RecaptchaConfiguration;
}
