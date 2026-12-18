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
 * Where the field type for the dynamic forms of sulu/form-bundle takes the action
 * from. The action is reported to Google and is the key in "thresholds".
 */
enum FormActionSource: string
{
    /**
     * The key of the field in the form, e.g. "recaptcha". Stays the same when the
     * editors rename the form.
     */
    case FieldKey = 'field_key';

    /**
     * "form_" followed by the id of the form, e.g. "form_3". One action per form
     * without depending on its title.
     */
    case FormId = 'form_id';

    /**
     * The title of the form in the current locale as a slug, e.g. "kontakt".
     * Readable in logs and configuration, but changes when the form is renamed.
     */
    case FormTitle = 'form_title';

    public const DEFAULT_VALUE = 'field_key';
}
