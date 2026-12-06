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
use App\Entity\Notification;
use App\Entity\Room;
use App\Enum\EntryAction;
use App\Enum\NotificationType;
use App\Repository\NotificationRepository;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Tests\Application\AbstractApplicationTestCase;
use Tests\Factory\AccountFactory;
use Tests\Factory\RoomUserFactory;
use Tests\Story\AccountStory;
use Zenstruck\Foundry\Attribute\WithStory;

/**
 * A deleted room takes all of its notifications along: entry activity
 * (a group too, which goes without a delete event of its own), open join
 * requests of the moderation and join decisions; other rooms keep theirs.
 */
#[WithStory(AccountStory::class)]
class RoomDeletionNotificationsTest extends AbstractApplicationTestCase
{
    public function testDeletedRoomTakesItsNotificationsAlong(): void
    {
        $owner = AccountStory::get('account');
        $portalId = (int) $owner->getContextId();
        $this->loginAsUser($portalId, $owner->getUsername(), $owner->getPlainPassword());
        $roomId = $this->createRoom($portalId, 'Seminar');
        $otherRoomId = $this->createRoom($portalId, 'Kolloquium');

        $this->client->request('GET', "/room/$roomId/group/create");
        $this->client->followRedirect();
        $groupId = (int) $this->client->getRequest()->attributes->get('itemId');
        $crawler = $this->client->request('GET', "/room/$roomId/group/$groupId/edit");
        $form = $crawler->selectButton('group[save]')->form();
        $form['group[title]'] = 'Lerngruppe';
        $this->client->submit($form);

        $em = static::getContainer()->get(EntityManagerInterface::class);
        $requester = AccountFactory::createOne([
            'portal' => $owner->getPortal(),
            'authSource' => $owner->getAuthSource(),
            'username' => 'bernd',
            'activityState' => Account::ACTIVITY_ACTIVE,
            'locked' => false,
        ]);
        RoomUserFactory::new()->asRequested()->create(['account' => $requester, 'room' => $em->find(Room::class, $roomId)]);
        $requestId = (int) $this->connection()->fetchOne(
            'SELECT item_id FROM user WHERE context_id = ? AND user_id = ?',
            [$roomId, 'bernd'],
        );

        $this->notify($owner, NotificationType::Entry, $roomId, 'Lerngruppe', $groupId, 'group', EntryAction::Created);
        $this->notify($owner, NotificationType::RoomJoinRequest, $roomId, 'bernd', $requestId, 'user');
        $this->notify($requester, NotificationType::RoomJoinDecision, $roomId, 'Seminar', $requestId, 'user');
        $this->notify($owner, NotificationType::Entry, $otherRoomId, 'Material im Kolloquium', null, 'material', EntryAction::Created);

        $crawler = $this->client->request('GET', "/room/$portalId/settings/cancellabledelete/$roomId");
        $this->assertResponseIsSuccessful();
        $form = $crawler->selectButton('cancellable_delete[delete]')->form();
        $locale = $this->client->getResponse()->headers->get('Content-Language') ?? 'en';
        $form['cancellable_delete[confirm]'] = mb_strtoupper(static::getContainer()->get(TranslatorInterface::class)->trans('delete', [], 'profile', $locale));
        $this->client->submit($form);
        $this->assertResponseRedirects();

        $this->assertNotNull($this->connection()->fetchOne('SELECT deletion_date FROM room WHERE item_id = ?', [$roomId]), 'the room is deleted');
        $this->assertSame([], $this->titlesIn($roomId), 'nothing of the deleted room remains');
        $this->assertSame(['Material im Kolloquium'], $this->titlesIn($otherRoomId), 'the other room keeps its activity');

        $ownerManaged = $em->find(Account::class, $owner->getId());
        $this->assertSame(0, static::getContainer()->get(NotificationRepository::class)
            ->countUnreadForAccount($ownerManaged, null, [NotificationType::RoomJoinRequest]), 'no open task in the bell');
    }

    private function notify(
        Account $recipient,
        NotificationType $type,
        int $roomId,
        string $title,
        ?int $sourceItemId,
        string $sourceItemType,
        ?EntryAction $action = null,
    ): void {
        $recipient = static::getContainer()->get(EntityManagerInterface::class)->find(Account::class, $recipient->getId());

        static::getContainer()->get(NotificationRepository::class)->save(new Notification(
            $recipient,
            $type,
            $roomId,
            $title,
            'Room',
            new \DateTimeImmutable(),
            $sourceItemId,
            $sourceItemType,
            'Actor',
            $action,
        ));
    }

    /**
     * @return list<string>
     */
    private function titlesIn(int $roomId): array
    {
        return array_map('strval', $this->connection()->fetchFirstColumn(
            'SELECT title FROM notification WHERE context_id = ? ORDER BY id',
            [$roomId],
        ));
    }

    private function connection(): Connection
    {
        return static::getContainer()->get(EntityManagerInterface::class)->getConnection();
    }
}
