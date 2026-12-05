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
 * The activity of a room leaves a person's dashboard when their membership
 * there ends, by leaving or by removal; other rooms keep theirs.
 */
#[WithStory(AccountStory::class)]
class RoomExitNotificationsTest extends AbstractApplicationTestCase
{
    private Account $owner;
    private Account $member;
    private int $portalId;
    private int $roomId;
    private int $otherRoomId;

    public function setUp(): void
    {
        parent::setUp();

        $this->owner = AccountStory::get('account');
        $this->portalId = (int) $this->owner->getContextId();
        $this->loginAsUser($this->portalId, $this->owner->getUsername(), $this->owner->getPlainPassword());
        $this->roomId = $this->createRoom($this->portalId, 'Seminar');
        $this->otherRoomId = $this->createRoom($this->portalId, 'Kolloquium');

        $this->member = AccountFactory::createOne([
            'portal' => $this->owner->getPortal(),
            'authSource' => $this->owner->getAuthSource(),
            'username' => 'anna',
            'plainPassword' => 'geheim-anna',
            'activityState' => Account::ACTIVITY_ACTIVE,
            'locked' => false,
        ]);
        $em = static::getContainer()->get(EntityManagerInterface::class);
        foreach ([$this->roomId, $this->otherRoomId] as $roomId) {
            RoomUserFactory::createOne(['account' => $this->member, 'room' => $em->find(Room::class, $roomId), 'status' => 2]);
        }

        $this->notify($this->member, $this->roomId, 'Thema im Seminar');
        $this->notify($this->owner, $this->roomId, 'Thema im Seminar');
        $this->notify($this->member, $this->otherRoomId, 'Material im Kolloquium');

        $this->client->enableReboot();
    }

    public function testWhoLeavesTheRoomLosesItsActivity(): void
    {
        $this->logout();
        $this->loginAsUser($this->portalId, 'anna', 'geheim-anna');

        $memberId = $this->userItemId($this->roomId, 'anna');
        $crawler = $this->client->request('GET', "/room/$this->roomId/user/$memberId/deleteroomprofile");
        $form = $crawler->selectButton('delete_form[confirm_button]')->form();
        $form['delete_form[confirm_field]'] = $this->confirmString();
        $this->client->submit($form);
        $this->assertResponseRedirects();

        $this->assertActivityOfTheRoomIsGone();
    }

    public function testWhoIsRemovedFromTheRoomLosesItsActivity(): void
    {
        $memberId = $this->userItemId($this->roomId, 'anna');
        $crawler = $this->client->request('GET', "/room/$this->roomId/user/changeStatus?userDetail=1&status=user-delete&userIds[]=$memberId");
        $this->client->submit($crawler->selectButton('user_status[save]')->form());
        $this->assertResponseRedirects();

        $this->assertActivityOfTheRoomIsGone();
    }

    private function assertActivityOfTheRoomIsGone(): void
    {
        $this->assertSame(0, $this->userItemId($this->roomId, 'anna'), 'the membership has ended');
        $this->assertSame(['Material im Kolloquium'], $this->titlesFor($this->member), 'only the other room remains');
        $this->assertSame(['Thema im Seminar'], $this->titlesFor($this->owner), 'other members keep the room');
    }

    private function notify(Account $recipient, int $roomId, string $title): void
    {
        $recipient = static::getContainer()->get(EntityManagerInterface::class)->find(Account::class, $recipient->getId());

        static::getContainer()->get(NotificationRepository::class)->save(new Notification(
            $recipient,
            NotificationType::Entry,
            $roomId,
            $title,
            'Room',
            new \DateTimeImmutable(),
            null,
            'topic',
            'Actor',
            EntryAction::Created,
        ));
    }

    /**
     * @return list<string>
     */
    private function titlesFor(Account $account): array
    {
        return array_map('strval', $this->connection()->fetchFirstColumn(
            'SELECT title FROM notification WHERE recipient_id = ? ORDER BY id',
            [$account->getId()],
        ));
    }

    private function userItemId(int $roomId, string $username): int
    {
        return (int) $this->connection()->fetchOne(
            'SELECT item_id FROM user WHERE context_id = ? AND user_id = ? AND deletion_date IS NULL',
            [$roomId, $username],
        );
    }

    /** The word to type, in the language of the page last requested. */
    private function confirmString(): string
    {
        return mb_strtoupper(static::getContainer()->get(TranslatorInterface::class)->trans(
            'delete',
            [],
            'profile',
            $this->client->getRequest()->getLocale()
        ));
    }

    private function connection(): Connection
    {
        return static::getContainer()->get(EntityManagerInterface::class)->getConnection();
    }
}
