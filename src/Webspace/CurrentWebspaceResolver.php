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

namespace KreativSoehne\SuluRecaptchaBundle\Webspace;

use Sulu\Component\Webspace\Analyzer\RequestAnalyzerInterface;
use Sulu\Component\Webspace\Webspace;

/**
 * Which website branch the current request belongs to.
 *
 * Sulu runs admin and website in separate kernels; only the website one has a
 * request analyzer. In the admin, and in a plain Symfony application, this
 * simply answers null and the settings of the configuration files apply.
 */
final readonly class CurrentWebspaceResolver
{
    public function __construct(
        private ?RequestAnalyzerInterface $requestAnalyzer = null,
    ) {
    }

    public function currentKey(): ?string
    {
        if (!$this->requestAnalyzer instanceof RequestAnalyzerInterface) {
            return null;
        }

        $webspace = $this->requestAnalyzer->getWebspace();

        return $webspace instanceof Webspace ? $webspace->getKey() : null;
    }
}
