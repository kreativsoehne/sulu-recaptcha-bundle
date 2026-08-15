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

namespace KreativSoehne\SuluRecaptchaBundle\Admin;

use Sulu\Bundle\AdminBundle\Admin\Admin;
use Sulu\Bundle\AdminBundle\Admin\View\ViewBuilderFactoryInterface;
use Sulu\Bundle\AdminBundle\Admin\View\ViewCollection;
use Sulu\Component\Security\Authorization\PermissionTypes;
use Sulu\Component\Security\Authorization\SecurityCheckerInterface;
use Sulu\Component\Webspace\Manager\WebspaceManagerInterface;
use Sulu\Component\Webspace\Webspace;

/**
 * Hangs a tab on every website branch, next to the analytics of Sulu itself.
 * That is the same place editors already look for the keys of other services.
 *
 * It is a list with an overlay form and not a plain form, although there is only
 * ever one record per branch: the webspace tabs carry no resource store of their
 * own, so a form view directly below them has nothing to work with. Sulu solves
 * it the same way for analytics. The single row doubles as a status display.
 */
final class RecaptchaAdmin extends Admin
{
    public const SETTINGS_VIEW = 'sulu_recaptcha.webspace_settings';

    public const RESOURCE_KEY = 'recaptcha_settings';

    public const LIST_KEY = 'recaptcha_settings';

    public const FORM_KEY = 'recaptcha_settings';

    public const SECURITY_CONTEXT_PREFIX = 'sulu.webspaces.';

    public const SECURITY_CONTEXT_SUFFIX = '.recaptcha';

    /**
     * The view the webspace tabs hang on. Deliberately the plain string and not
     * the constant of PageAdmin: that class sits in a different namespace in
     * Sulu 2.6 than in Sulu 3, while the value has stayed the same.
     */
    private const WEBSPACE_TABS_VIEW = 'sulu_page.webspaces';

    public function __construct(
        private readonly ViewBuilderFactoryInterface $viewBuilderFactory,
        private readonly WebspaceManagerInterface $webspaceManager,
        private readonly SecurityCheckerInterface $securityChecker,
    ) {
    }

    public function configureViews(ViewCollection $viewCollection): void
    {
        if (!$this->hasPermissionForAnyWebspace()) {
            return;
        }

        $viewCollection->add(
            $this->viewBuilderFactory
                ->createFormOverlayListViewBuilder(static::SETTINGS_VIEW, '/recaptcha')
                ->setResourceKey(static::RESOURCE_KEY)
                ->setListKey(static::LIST_KEY)
                ->setFormKey(static::FORM_KEY)
                ->addListAdapters(['table'])
                ->addAdapterOptions(['table' => ['skin' => 'light']])
                ->addRouterAttributesToListRequest(['webspace'])
                ->addRouterAttributesToFormRequest(['webspace'])
                ->disableSearching()
                ->disableSelection()
                ->setTabTitle('sulu_recaptcha.title')
                ->setTabOrder(3072)
                ->setParent(static::WEBSPACE_TABS_VIEW)
                ->addRerenderAttribute('webspace'),
        );
    }

    public function getSecurityContexts(): array
    {
        $contexts = [];

        foreach ($this->webspaceManager->getWebspaceCollection() as $webspace) {
            if ($webspace instanceof Webspace) {
                $contexts[self::securityContext($webspace->getKey())] = $this->permissions();
            }
        }

        return [
            self::SULU_ADMIN_SECURITY_SYSTEM => [
                'Webspaces' => $contexts,
            ],
        ];
    }

    public function getSecurityContextsWithPlaceholder(): array
    {
        return [
            self::SULU_ADMIN_SECURITY_SYSTEM => [
                'Webspaces' => [
                    self::securityContext('#webspace#') => $this->permissions(),
                ],
            ],
        ];
    }

    public static function securityContext(string $webspaceKey): string
    {
        return self::SECURITY_CONTEXT_PREFIX . $webspaceKey . self::SECURITY_CONTEXT_SUFFIX;
    }

    private function hasPermissionForAnyWebspace(): bool
    {
        foreach ($this->webspaceManager->getWebspaceCollection() as $webspace) {
            if ($webspace instanceof Webspace
                && $this->securityChecker->hasPermission(self::securityContext($webspace->getKey()), PermissionTypes::EDIT)
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return string[]
     */
    private function permissions(): array
    {
        return [PermissionTypes::VIEW, PermissionTypes::EDIT];
    }
}
