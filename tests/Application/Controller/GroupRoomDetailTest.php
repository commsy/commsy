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

namespace Tests\Application\Controller;

use App\Entity\Account;
use App\Services\LegacyEnvironment;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Tests\Application\AbstractApplicationTestCase;
use Tests\Factory\AccountFactory;
use Tests\Story\AccountStory;
use Zenstruck\Foundry\Attribute\WithStory;

/**
 * A locked group room sends its members to its detail page under "All rooms",
 * which tells them about the lock instead of refusing them.
 */
#[WithStory(AccountStory::class)]
class GroupRoomDetailTest extends AbstractApplicationTestCase
{
    private Account $account;
    private int $portalId;
    private int $projectId;
    private int $groupRoomId;

    public function setUp(): void
    {
        parent::setUp();

        $this->account = AccountStory::get('account');
        $this->portalId = (int) $this->account->getContextId();
        $this->loginAsUser($this->portalId, $this->account->getUsername(), $this->account->getPlainPassword());
        $this->projectId = $this->createRoom($this->portalId, 'Testproject');

        $this->client->request('GET', "/room/$this->projectId/group/create");
        $this->client->followRedirect();
        $groupId = (int) $this->client->getRequest()->attributes->get('itemId');

        // Saving the draft is what opens the group room.
        $crawler = $this->client->request('GET', "/room/$this->projectId/group/$groupId/edit");
        $form = $crawler->selectButton('group[save]')->form();
        $form['group[title]'] = 'Testgroup';
        $this->client->submit($form);

        $extras = (string) $this->connection()->fetchOne('SELECT extras FROM labels WHERE item_id = ?', [$groupId]);
        $this->groupRoomId = (int) (unserialize($extras)['GROUP_ROOM_ID'] ?? 0);
        $this->assertGreaterThan(0, $this->groupRoomId, 'group has a group room');

        $this->client->enableReboot();
    }

    public function testMemberOfALockedGroupRoomSeesTheLock(): void
    {
        $this->lockProjectRoom();

        $this->client->request('GET', "/room/$this->groupRoomId");
        $this->assertResponseRedirects("/portal/$this->portalId/room/$this->groupRoomId");

        $this->client->followRedirect();
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('body', 'Testgroup');
        // the moderation may unlock it from here
        $this->assertSelectorExists("a[href$=\"/settings/unlock/$this->groupRoomId\"]");
    }

    public function testPortalUserOutsideTheGroupRoomIsRefused(): void
    {
        AccountFactory::createOne([
            'portal' => $this->account->getPortal(),
            'authSource' => $this->account->getAuthSource(),
            'username' => 'outsider',
            'plainPassword' => 'geheim-outsider',
            'activityState' => Account::ACTIVITY_ACTIVE,
            'locked' => false,
        ]);
        $this->logout();
        $this->loginAsUser($this->portalId, 'outsider', 'geheim-outsider');

        $this->client->request('GET', "/portal/$this->portalId/room/$this->groupRoomId");
        $this->assertResponseStatusCodeSame(403);
    }

    /** Locking the project room locks its group rooms with it (#5511). */
    private function lockProjectRoom(): void
    {
        $legacyEnvironment = static::getContainer()->get(LegacyEnvironment::class)->getEnvironment();
        $project = $legacyEnvironment->getRoomManager()->getItem($this->projectId);
        $project->lock();
        $project->save();

        $this->assertSame('3', (string) $this->connection()->fetchOne('SELECT status FROM room WHERE item_id = ?', [$this->groupRoomId]), 'group room is locked');
    }

    private function connection(): Connection
    {
        return static::getContainer()->get(EntityManagerInterface::class)->getConnection();
    }
}
