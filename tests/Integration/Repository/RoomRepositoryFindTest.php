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

namespace Tests\Integration\Repository;

use App\Repository\RoomRepository;
use App\Repository\UserRepository;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Tests\Factory\RoomFactory;
use Tests\Story\AccountStory;
use Zenstruck\Foundry\Attribute\WithStory;

/**
 * A profile of a portal names its context as a room; that room does not
 * exist, and asking for it by id finds none.
 */
#[WithStory(AccountStory::class)]
final class RoomRepositoryFindTest extends KernelTestCase
{
    public function testThePortalOfAPortalProfileIsNoRoom(): void
    {
        self::bootKernel();
        $account = AccountStory::get('account');
        $portalId = (int) $account->getPortal()?->getId();
        self::assertNotNull(self::getContainer()->get(UserRepository::class)->findInContext($account, $portalId));

        self::assertNull(self::getContainer()->get(RoomRepository::class)->find($portalId));
    }

    public function testARoomIsFound(): void
    {
        self::bootKernel();
        $portal = AccountStory::get('account')->getPortal();
        $room = RoomFactory::createOne(['type' => 'project', 'contextId' => $portal?->getId(), 'portal' => $portal]);

        self::assertSame($room->getItemId(), self::getContainer()->get(RoomRepository::class)->find($room->getItemId())?->getItemId());
    }
}
