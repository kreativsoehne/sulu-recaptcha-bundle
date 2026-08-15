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

namespace KreativSoehne\SuluRecaptchaBundle\Controller\Admin;

use FOS\RestBundle\View\ViewHandlerInterface;
use KreativSoehne\SuluRecaptchaBundle\Admin\RecaptchaAdmin;
use KreativSoehne\SuluRecaptchaBundle\Entity\RecaptchaSettings;
use KreativSoehne\SuluRecaptchaBundle\Repository\RecaptchaSettingsRepository;
use Sulu\Component\Rest\AbstractRestController;
use Sulu\Component\Rest\ListBuilder\CollectionRepresentation;
use Sulu\Component\Security\SecuredControllerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;

/**
 * The backend endpoint for the keys of one website branch.
 *
 * The resource is addressed by the webspace key, not by a database id: there is
 * exactly one record per branch, and it exists logically even before anyone has
 * saved anything. That saves writing a phantom row when the tab is first opened.
 *
 * A secret never travels back to the browser. What the form gets is a
 * placeholder of fixed length, which says nothing about the stored value, not
 * even how long it is. Sending the placeholder back keeps the secret, sending an
 * empty field deletes it.
 */
final class RecaptchaSettingsController extends AbstractRestController implements SecuredControllerInterface
{
    public const SECRET_PLACEHOLDER = '••••••••';

    public function __construct(
        ViewHandlerInterface $viewHandler,
        private readonly RecaptchaSettingsRepository $repository,
        private readonly RequestStack $requestStack,
    ) {
        parent::__construct($viewHandler);
    }

    /**
     * The list behind the tab. Always exactly one row, whether or not something
     * has been saved, so it can be opened right away.
     */
    public function cgetAction(Request $request): Response
    {
        $webspaceKey = $this->webspaceKey($request);
        $representation = $this->represent($webspaceKey, $this->repository->findByWebspaceKey($webspaceKey));

        return $this->handleView($this->view(
            new CollectionRepresentation([$representation], RecaptchaAdmin::RESOURCE_KEY),
            200,
        ));
    }

    public function getAction(string $id): Response
    {
        return $this->handleView($this->view($this->represent($id, $this->repository->findByWebspaceKey($id)), 200));
    }

    public function putAction(Request $request, string $id): Response
    {
        $settings = $this->repository->findByWebspaceKey($id) ?? new RecaptchaSettings($id);

        $this->apply($settings, $request);
        $this->repository->save($settings);

        return $this->handleView($this->view($this->represent($id, $settings), 200));
    }

    /**
     * The branch addressed by the route decides which permission is asked for,
     * and only the list route falls back to the query parameter.
     *
     * Reading the query parameter here for every route would be a hole: the
     * route decides what gets written, so someone with rights on one branch
     * could name that branch in the query and write to another one.
     */
    public function getSecurityContext(): string
    {
        $request = $this->requestStack->getCurrentRequest();

        if (!$request instanceof Request) {
            return RecaptchaAdmin::securityContext('');
        }

        $webspaceKey = $request->attributes->get('id');

        if (!\is_string($webspaceKey) || '' === $webspaceKey) {
            $webspaceKey = $request->query->get('webspace');
        }

        return RecaptchaAdmin::securityContext(\is_string($webspaceKey) ? $webspaceKey : '');
    }

    public function getLocale(Request $request): ?string
    {
        $locale = $request->query->get('locale');

        return \is_string($locale) ? $locale : null;
    }

    private function apply(RecaptchaSettings $settings, Request $request): void
    {
        /** @var array<string, mixed> $data */
        $data = $request->toArray();

        $settings->setEnabled(false !== ($data['enabled'] ?? true));
        $settings->setV3SiteKey($this->text($data, 'v3SiteKey'));
        $settings->setV2SiteKey($this->text($data, 'v2SiteKey'));
        $settings->setThreshold($this->threshold($data));

        $settings->setV3Secret($this->secret($data, 'v3Secret', $settings->getV3Secret()));
        $settings->setV2Secret($this->secret($data, 'v2Secret', $settings->getV2Secret()));
    }

    /**
     * @param array<string, mixed> $data
     */
    private function secret(array $data, string $key, ?string $stored): ?string
    {
        if (!\array_key_exists($key, $data)) {
            return $stored;
        }

        $value = $this->text($data, $key);

        return self::SECRET_PLACEHOLDER === $value ? $stored : $value;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function text(array $data, string $key): ?string
    {
        $value = $data[$key] ?? null;

        return \is_string($value) ? \trim($value) : null;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function threshold(array $data): ?float
    {
        $value = $data['threshold'] ?? null;

        if (!\is_int($value) && !\is_float($value) && (!\is_string($value) || '' === \trim($value))) {
            return null;
        }

        return \max(0.0, \min(1.0, (float) $value));
    }

    /**
     * @return array<string, mixed>
     */
    private function represent(string $webspaceKey, ?RecaptchaSettings $settings): array
    {
        return [
            'id' => $webspaceKey,
            'title' => $webspaceKey,
            'enabled' => $settings?->isEnabled() ?? true,
            'v3SiteKey' => $settings?->getV3SiteKey(),
            'v2SiteKey' => $settings?->getV2SiteKey(),
            'threshold' => $settings?->getThreshold(),
            'v3Secret' => null !== $settings?->getV3Secret() ? self::SECRET_PLACEHOLDER : null,
            'v2Secret' => null !== $settings?->getV2Secret() ? self::SECRET_PLACEHOLDER : null,
            'v3Configured' => null !== $settings?->getV3SiteKey() && null !== $settings->getV3Secret(),
            'v2Configured' => null !== $settings?->getV2SiteKey() && null !== $settings->getV2Secret(),
        ];
    }

    private function webspaceKey(Request $request): string
    {
        $webspaceKey = $request->query->get('webspace');

        return \is_string($webspaceKey) ? $webspaceKey : '';
    }
}
