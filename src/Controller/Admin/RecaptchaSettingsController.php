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
use Sulu\Component\Rest\Exception\EntityNotFoundException;
use Sulu\Component\Security\SecuredControllerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;

/**
 * The backend endpoint for the keys of one website branch.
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
     * Loads the settings of a website branch. The admin asks for them without an
     * id, only with the webspace key, and gets an empty object when nothing has
     * been stored yet.
     */
    public function cgetAction(Request $request): Response
    {
        $settings = $this->repository->findByWebspaceKey($this->webspaceKey($request));

        return $this->handleView($this->view($settings instanceof RecaptchaSettings ? $this->represent($settings) : new \stdClass(), 200));
    }

    public function getAction(int $id): Response
    {
        return $this->handleView($this->view($this->represent($this->find($id)), 200));
    }

    /**
     * The first save of a website branch. Everything after that runs through
     * putAction, because the admin then knows the id.
     */
    public function postAction(Request $request): Response
    {
        $webspaceKey = $this->webspaceKey($request);
        $settings = $this->repository->findByWebspaceKey($webspaceKey) ?? new RecaptchaSettings($webspaceKey);

        $this->apply($settings, $request);
        $this->repository->save($settings);

        return $this->handleView($this->view($this->represent($settings), 200));
    }

    public function putAction(Request $request, int $id): Response
    {
        $settings = $this->find($id);

        $this->apply($settings, $request);
        $this->repository->save($settings);

        return $this->handleView($this->view($this->represent($settings), 200));
    }

    public function getSecurityContext(): string
    {
        $request = $this->requestStack->getCurrentRequest();
        $webspaceKey = $request instanceof Request ? $request->query->get('webspace') : null;

        return RecaptchaAdmin::securityContext(\is_string($webspaceKey) ? $webspaceKey : '');
    }

    public function getLocale(Request $request): ?string
    {
        $locale = $request->query->get('locale');

        return \is_string($locale) ? $locale : null;
    }

    private function find(int $id): RecaptchaSettings
    {
        $settings = $this->repository->find($id);

        if (!$settings instanceof RecaptchaSettings) {
            throw new EntityNotFoundException(RecaptchaSettings::class, $id);
        }

        return $settings;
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
    private function represent(RecaptchaSettings $settings): array
    {
        return [
            'id' => $settings->getId(),
            'webspaceKey' => $settings->getWebspaceKey(),
            'enabled' => $settings->isEnabled(),
            'v3SiteKey' => $settings->getV3SiteKey(),
            'v2SiteKey' => $settings->getV2SiteKey(),
            'threshold' => $settings->getThreshold(),
            'v3Secret' => null !== $settings->getV3Secret() ? self::SECRET_PLACEHOLDER : null,
            'v2Secret' => null !== $settings->getV2Secret() ? self::SECRET_PLACEHOLDER : null,
        ];
    }

    private function webspaceKey(Request $request): string
    {
        $webspaceKey = $request->query->get('webspace');

        return \is_string($webspaceKey) ? $webspaceKey : '';
    }
}
