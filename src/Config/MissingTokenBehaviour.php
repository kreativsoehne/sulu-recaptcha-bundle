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
 * What happens when a submission carries no v3 token at all.
 *
 * That is the normal case whenever the script was blocked, failed to load or
 * never got consent, so the default lets the submission through and leaves the
 * defence to the rate limiting of the project.
 */
enum MissingTokenBehaviour: string
{
    /** Let the submission through. */
    case Pass = 'pass';

    /**
     * Ask for the v2 checkbox instead. Stricter, but a dead end for visitors who
     * declined consent, because the checkbox needs the same Google script.
     */
    case Challenge = 'challenge';

    /**
     * Keep the submission out. The promise then is a narrow one: nothing is
     * submitted that has not passed the check. It also covers the case where
     * Google cannot be reached, because an outage must not quietly open the
     * door a project has decided to close.
     */
    case Reject = 'reject';
}
