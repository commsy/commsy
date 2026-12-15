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

namespace Tests\Application;

class ErrorTest extends AbstractApplicationTestCase
{
    public function testNotFound(): void
    {
        $this->client->request('GET', '/_error/404');
        $this->assertResponseStatusCodeSame(404);
        // TODO: This does currently not work
        //$this->assertAnySelectorTextContains('h1', 'Resource not found');
    }

    public function testAccessForbbiden(): void
    {
        $this->client->request('GET', '/_error/403');
        $this->assertResponseStatusCodeSame(403);
        // TODO: This does currently not work
        //$this->assertAnySelectorTextContains('h1', 'Access forbidden');
    }

    public function testGeneric(): void
    {
        $this->expectServerError();
        $this->client->request('GET', '/_error/500');
        $this->assertResponseStatusCodeSame(500);
        // TODO: This does currently not work
        //$this->assertAnySelectorTextContains('h1', 'An error occurred');
    }
}
