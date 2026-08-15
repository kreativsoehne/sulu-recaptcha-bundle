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
 * When the loader script is allowed to contact Google.
 *
 * The bundle does not decide the legal basis for a project. Both modes load the
 * script at the earliest on the first interaction with the form; they differ in
 * whether a consent signal has to arrive before that.
 */
enum LoadingMode: string
{
    /**
     * Load on the first interaction with the form, without waiting for a consent
     * signal. Rests on a legitimate interest under Art. 6 (1) (f) GDPR.
     */
    case OnInteraction = 'on_interaction';

    /**
     * Load on the first interaction with the form, but only after the consent
     * management of the project has emitted the consent event.
     */
    case OnConsent = 'on_consent';
}
