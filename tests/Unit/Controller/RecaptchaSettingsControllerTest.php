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

namespace KreativSoehne\SuluRecaptchaBundle\Tests\Unit\Controller;

use KreativSoehne\SuluRecaptchaBundle\Admin\RecaptchaAdmin;
use KreativSoehne\SuluRecaptchaBundle\Controller\Admin\RecaptchaSettingsController;
use KreativSoehne\SuluRecaptchaBundle\Entity\RecaptchaSettings;
use KreativSoehne\SuluRecaptchaBundle\Repository\RecaptchaSettingsRepository;
use KreativSoehne\SuluRecaptchaBundle\Tests\Double\JsonViewHandler;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;

/**
 * The endpoint behind the backend tab. What matters here is the secret: it must
 * never travel back, and it must survive a save that does not touch it.
 */
final class RecaptchaSettingsControllerTest extends TestCase
{
    private ?RecaptchaSettings $stored = null;

    public function testAStoredSecretIsNeverSentToTheBrowser(): void
    {
        $settings = new RecaptchaSettings('shop');
        $settings->setV3SiteKey('site-key');
        $settings->setV3Secret('the-real-secret');
        $this->stored = $settings;

        $data = $this->json($this->controller()->getAction('shop'));

        $this->assertSame('site-key', $data['v3SiteKey']);
        $this->assertSame(RecaptchaSettingsController::SECRET_PLACEHOLDER, $data['v3Secret']);
        $this->assertStringNotContainsString('the-real-secret', (string) \json_encode($data));
    }

    public function testTheListAlwaysHasExactlyOneRowEvenWithoutAStoredRecord(): void
    {
        $data = $this->json($this->controller()->cgetAction($this->request(['webspace' => 'shop'])));

        $embedded = $data['_embedded'];
        $this->assertIsArray($embedded);

        $rows = $embedded['recaptcha_settings'];
        $this->assertIsArray($rows);
        $this->assertCount(1, $rows);

        $row = $rows[0];
        $this->assertIsArray($row);
        $this->assertSame('shop', $row['id']);
        $this->assertFalse($row['v3Configured']);
        $this->assertNull($row['v3Secret']);
    }

    public function testTheRowReportsWhenBothKeyPairsAreComplete(): void
    {
        $settings = new RecaptchaSettings('shop');
        $settings->setV3SiteKey('site');
        $settings->setV3Secret('secret');
        $settings->setV2SiteKey('site2');
        $settings->setV2Secret('secret2');
        $this->stored = $settings;

        $data = $this->json($this->controller()->getAction('shop'));

        $this->assertTrue($data['v3Configured']);
        $this->assertTrue($data['v2Configured']);
    }

    public function testSendingThePlaceholderBackKeepsTheStoredSecret(): void
    {
        $settings = new RecaptchaSettings('shop');
        $settings->setV3Secret('the-real-secret');
        $this->stored = $settings;

        $this->controller()->putAction($this->request(
            ['webspace' => 'shop'],
            ['v3SiteKey' => 'site-key', 'v3Secret' => RecaptchaSettingsController::SECRET_PLACEHOLDER],
        ), 'shop');

        $this->assertSame('the-real-secret', $settings->getV3Secret());
        $this->assertSame('site-key', $settings->getV3SiteKey());
    }

    public function testAnEmptyFieldDeletesTheStoredSecret(): void
    {
        $settings = new RecaptchaSettings('shop');
        $settings->setV3Secret('the-real-secret');
        $this->stored = $settings;

        $this->controller()->putAction($this->request(['webspace' => 'shop'], ['v3Secret' => '']), 'shop');

        $this->assertNull($settings->getV3Secret());
    }

    public function testANewSecretReplacesTheStoredOne(): void
    {
        $settings = new RecaptchaSettings('shop');
        $settings->setV3Secret('the-real-secret');
        $this->stored = $settings;

        $this->controller()->putAction($this->request(['webspace' => 'shop'], ['v3Secret' => 'a-new-secret']), 'shop');

        $this->assertSame('a-new-secret', $settings->getV3Secret());
    }

    public function testTheFirstSaveOfAWebsiteBranchCreatesTheRecord(): void
    {
        $data = $this->json($this->controller()->putAction($this->request(
            ['webspace' => 'shop'],
            ['v3SiteKey' => 'site-key', 'v3Secret' => 'secret', 'threshold' => 0.3],
        ), 'shop'));

        $this->assertInstanceOf(RecaptchaSettings::class, $this->stored);
        $this->assertSame('shop', $this->stored->getWebspaceKey());
        $this->assertSame('secret', $this->stored->getV3Secret());
        $this->assertEqualsWithDelta(0.3, (float) $this->stored->getThreshold(), \PHP_FLOAT_EPSILON);
        $this->assertSame('shop', $data['id']);
    }

    public function testTheThresholdStaysWithinItsRange(): void
    {
        $this->controller()->putAction($this->request(['webspace' => 'shop'], ['threshold' => 5]), 'shop');

        $this->assertInstanceOf(RecaptchaSettings::class, $this->stored);
        $this->assertEqualsWithDelta(1.0, (float) $this->stored->getThreshold(), \PHP_FLOAT_EPSILON);
    }

    public function testAnEmptyThresholdFallsBackToTheConfiguration(): void
    {
        $this->controller()->putAction($this->request(['webspace' => 'shop'], ['threshold' => '']), 'shop');

        $this->assertInstanceOf(RecaptchaSettings::class, $this->stored);
        $this->assertNull($this->stored->getThreshold());
    }

    /**
     * The route decides which branch is written, so the route has to decide
     * which permission is asked for. Otherwise someone with rights on one
     * branch could name that branch in the query and write to another.
     */
    public function testTheSecurityContextFollowsTheAddressedBranchAndNotTheQuery(): void
    {
        $request = $this->request(['webspace' => 'darf-ich']);
        $request->attributes->set('id', 'darf-ich-nicht');

        $requestStack = new RequestStack();
        $requestStack->push($request);

        $controller = new RecaptchaSettingsController(new JsonViewHandler(), $this->repository(), $requestStack);

        $this->assertSame(RecaptchaAdmin::securityContext('darf-ich-nicht'), $controller->getSecurityContext());
    }

    public function testTheSecurityContextFollowsTheWebsiteBranch(): void
    {
        $requestStack = new RequestStack();
        $requestStack->push($this->request(['webspace' => 'shop']));

        $controller = new RecaptchaSettingsController(new JsonViewHandler(), $this->repository(), $requestStack);

        $this->assertSame(RecaptchaAdmin::securityContext('shop'), $controller->getSecurityContext());
    }

    private function controller(): RecaptchaSettingsController
    {
        return new RecaptchaSettingsController(new JsonViewHandler(), $this->repository(), new RequestStack());
    }

    private function repository(): RecaptchaSettingsRepository
    {
        $repository = $this->createMock(RecaptchaSettingsRepository::class);
        $repository->method('findByWebspaceKey')->willReturnCallback(fn (): ?RecaptchaSettings => $this->stored);
        $repository->method('save')->willReturnCallback(function (RecaptchaSettings $settings): void {
            $this->stored = $settings;
        });

        return $repository;
    }

    /**
     * @param array<string, string> $query
     * @param array<string, mixed> $body
     */
    private function request(array $query, array $body = []): Request
    {
        return Request::create(
            '/admin/api/recaptcha-settings?' . \http_build_query($query),
            [] === $body ? 'GET' : 'POST',
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'application/json'],
            [] === $body ? null : (string) \json_encode($body),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function json(Response $response): array
    {
        /** @var array<string, mixed> $data */
        $data = \json_decode((string) $response->getContent(), true);

        return $data;
    }
}
