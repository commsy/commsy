<?php

/*
 * This file is part of CommSy.
 *
 * (c) Matthias Finck, Dirk Fust, Oliver Hankel, Iver Jackewitz, Michael Janneck,
 * Martti Jeenicke, Detlev Krause, Irina L. Marinescu, Timo Nolte, Bernd Pape,
 * Edouard Simon, Monique Strauss, Jose Mauel Gonzalez Vazquez, Johannes Schultze
 *
 * For the full copyright and license information, please view the LICENSE.md
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Support;

use PHPUnit\Framework\Assert;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The client of all tests: a request that ends in 500 fails the test, checked
 * on every answer, the redirects a test follows included.
 */
final class FailOnServerErrorBrowser extends KernelBrowser
{
    private bool $serverErrorExpected = false;

    /**
     * Lets the next request answer 500.
     */
    public function expectServerError(): void
    {
        $this->serverErrorExpected = true;
    }

    /**
     * @param Request $request
     */
    protected function doRequest(object $request): Response
    {
        $expected = $this->serverErrorExpected;
        $this->serverErrorExpected = false;

        $response = parent::doRequest($request);

        if (Response::HTTP_INTERNAL_SERVER_ERROR === $response->getStatusCode() && !$expected) {
            // in debug mode the answer names the exception
            Assert::fail(sprintf(
                '%s %s answered 500: %s (%s)',
                $request->getMethod(),
                $request->getRequestUri(),
                rawurldecode($response->headers->get('X-Debug-Exception') ?? 'unknown exception'),
                rawurldecode($response->headers->get('X-Debug-Exception-File') ?? 'unknown file'),
            ));
        }

        return $response;
    }
}
