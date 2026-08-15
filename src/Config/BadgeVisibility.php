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

/**
 * Whether the floating reCAPTCHA badge stays visible.
 *
 * Google allows hiding it only if the page instead names reCAPTCHA together with
 * links to the Google privacy policy and terms. That text comes from
 * "sulu_recaptcha_notice()"; hiding the badge without it breaks the terms.
 */
enum BadgeVisibility: string
{
    case Visible = 'visible';

    case Hidden = 'hidden';

    public const DEFAULT_VALUE = 'visible';
}
