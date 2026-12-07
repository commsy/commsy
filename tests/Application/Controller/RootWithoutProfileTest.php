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

namespace Tests\Application\Controller;

use App\Database\RootProfileRepair;
use Doctrine\ORM\EntityManagerInterface;
use Tests\Application\AbstractApplicationTestCase;
use Tests\Story\PortalStory;
use Zenstruck\Foundry\Attribute\WithStory;

/**
 * Root works through its profile in the server context; once the repair
 * has put a lost one back, root gets past signing in again.
 */
#[WithStory(PortalStory::class)]
final class RootWithoutProfileTest extends AbstractApplicationTestCase
{
    public function testRootWorksAgainOnceTheLostProfileIsBack(): void
    {
        $connection = static::getContainer()->get(EntityManagerInterface::class)->getConnection();
        $connection->delete('user', ['item_id' => 98]);
        $connection->delete('items', ['item_id' => 98]);

        new RootProfileRepair($connection)->repair();

        $this->loginAsRoot();
        $this->client->request('GET', '/portal/server/enter');
        self::assertResponseRedirects('/portal/show');
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();

        $portal = PortalStory::get('portal');
        $this->client->request('GET', "/portal/{$portal->getId()}/settings/general");
        self::assertResponseIsSuccessful();
    }
}
