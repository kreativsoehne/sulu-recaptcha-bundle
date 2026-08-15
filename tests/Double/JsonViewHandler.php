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

namespace KreativSoehne\SuluRecaptchaBundle\Tests\Double;

use FOS\RestBundle\View\View;
use FOS\RestBundle\View\ViewHandlerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Turns a view straight into JSON. The serializer of the project has nothing to
 * decide here, the controller already hands over plain arrays.
 */
final class JsonViewHandler implements ViewHandlerInterface
{
    public function supports(string $format): bool
    {
        return 'json' === $format;
    }

    public function registerHandler(string $format, callable $callable): void
    {
    }

    public function handle(View $view, ?Request $request = null): Response
    {
        return new JsonResponse($view->getData(), $view->getStatusCode() ?? 200);
    }

    public function createRedirectResponse(View $view, string $location, string $format): Response
    {
        return new Response('', Response::HTTP_FOUND, ['Location' => $location]);
    }

    public function createResponse(View $view, Request $request, string $format): Response
    {
        return $this->handle($view, $request);
    }
}
