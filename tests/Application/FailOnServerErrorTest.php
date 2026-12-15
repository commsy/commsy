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

namespace Tests\Application;

use PHPUnit\Framework\AssertionFailedError;

/**
 * The test client fails a test on a 500 that it does not expect.
 */
final class FailOnServerErrorTest extends AbstractApplicationTestCase
{
    public function testAServerErrorFailsTheTest(): void
    {
        $this->expectException(AssertionFailedError::class);
        $this->expectExceptionMessage('GET /_error/500 answered 500');

        $this->client->request('GET', '/_error/500');
    }

    public function testOnlyTheNextRequestMayEndInAServerError(): void
    {
        $this->expectServerError();
        $this->client->request('GET', '/_error/500');
        $this->assertResponseStatusCodeSame(500);

        $this->expectException(AssertionFailedError::class);
        $this->client->request('GET', '/_error/500');
    }

    public function testOtherErrorsAreLeftToTheTest(): void
    {
        $this->client->request('GET', '/_error/403');

        $this->assertResponseStatusCodeSame(403);
    }
}
