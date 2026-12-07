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

namespace Tests\Integration\Twig\Components;

use App\Entity\Account;
use App\Entity\Notification;
use App\Enum\EntryAction;
use App\Enum\NotificationType;
use App\Notification\NotificationPayload;
use App\Repository\NotificationRepository;
use App\Repository\ReaderRepository;
use App\Twig\Components\NotificationPanel;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Tests\Factory\AccountFactory;
use Tests\Factory\AuthSourceLocalFactory;
use Tests\Factory\MaterialFactory;
use Tests\Factory\PortalFactory;
use Tests\Factory\RoomFactory;
use Tests\Factory\RoomUserFactory;

/**
 * Pins the {@see \App\Twig\Components\NotificationBell} live component: it shows
 * personal/administrative notifications only, keeps content activity out, counts
 * open tasks, and resolves a task that someone else already decided.
 */
final class NotificationBellTest extends WebTestCase
{
    use InteractsWithLiveComponents;

    private KernelBrowser $client;
    private Account $account;

    protected function setUp(): void
    {
        static::ensureKernelShutdown();
        $this->client = static::createClient();
        $this->client->disableReboot();

        // The live actions are guarded, so the component has to be driven by a
        // browser that carries a signed-in session. loginUser() is not enough:
        // UserProvider::refreshUser() resolves the portal from the request, and
        // the component endpoint carries none — only a real login puts it in
        // the session.
        $password = 'bell-component-test';
        $source = AuthSourceLocalFactory::createOne(['enabled' => true, 'default' => true]);
        $portal = PortalFactory::createOne(['authSources' => [$source]]);
        $account = AccountFactory::createOne([
            'portal' => $portal,
            'authSource' => $source,
            'plainPassword' => $password,
            'activityState' => Account::ACTIVITY_ACTIVE,
            'locked' => false,
        ]);
        $portalId = $portal->getId();
        $username = $account->getUsername();
        $accountId = $account->getId();

        $this->client->request('GET', "/login/{$portalId}");
        $this->client->submitForm('login_local', ['email' => $username, 'password' => $password]);
        $this->client->followRedirect();

        // Each request detaches the Foundry entities, so take a managed one.
        $this->account = self::getContainer()->get(EntityManagerInterface::class)
            ->find(Account::class, $accountId);
    }

    public function testSeparatesTasksFromInformationAndCondensesRoomActivity(): void
    {
        $account = $this->account;
        $this->persist($account, NotificationType::RoomJoinRequest, 'Ada Lovelace', sourceItemId: 42);
        $this->persist($account, NotificationType::Entry, 'Some material', sourceItemId: 99, action: EntryAction::Created);
        $this->persist($account, NotificationType::Entry, 'Some material', sourceItemId: 99, action: EntryAction::Edited);
        $this->persist($account, NotificationType::Entry, 'Another material', sourceItemId: 100, action: EntryAction::Edited);

        $component = $this->createLiveComponent('NotificationBell', ['account' => $account], $this->client);
        $bell = $component->component();

        self::assertCount(1, $bell->getTasks(), 'the join request is the only task');
        self::assertCount(0, $bell->getMessages(), 'entry activity is not listed one by one');

        $activity = $bell->getRoomActivity();
        self::assertCount(1, $activity, 'one line per room');
        self::assertSame(1, $activity[0]->created);
        self::assertSame(2, $activity[0]->edited, 'two distinct entries were edited');

        $html = (string) $component->render();
        self::assertStringContainsString('Ada Lovelace', $html);
        self::assertStringNotContainsString('Some material', $html, 'single entries stay in the panels');

        // The badge counts the task plus the two entries, not the four events.
        self::assertSame(3, $bell->getUnreadCount());
    }

    public function testTheRoomLineCountsEntriesWithNewPosts(): void
    {
        $this->persist($this->account, NotificationType::Entry, 'Offene Fragen', sourceItemId: 99, action: EntryAction::Answered);

        $component = $this->createLiveComponent('NotificationBell', ['account' => $this->account], $this->client);

        self::assertSame(1, $component->component()->getRoomActivity()[0]->answered);
        self::assertStringContainsString('1 mit neuem Beitrag', (string) $component->render());
    }

    public function testBadgeCountsEveryEntryOnceAcrossRooms(): void
    {
        $account = $this->account;
        $this->persist($account, NotificationType::Entry, 'First', sourceItemId: 1, action: EntryAction::Created);
        $this->persist($account, NotificationType::Entry, 'Second', sourceItemId: 2, action: EntryAction::Created);
        self::assertSame(2, $this->badge(), 'two new entries in one room are two, not one room');

        // An annotation on an entry that was already read brings it back.
        $read = $this->persist($account, NotificationType::Entry, 'Third', sourceItemId: 3, action: EntryAction::Created);
        $read->markRead(new \DateTimeImmutable());
        $this->repository()->save($read);
        $this->persist($account, NotificationType::Entry, 'Third', sourceItemId: 3, action: EntryAction::Annotated);
        self::assertSame(3, $this->badge());

        // Further events on an unread entry do not count it twice.
        $this->persist($account, NotificationType::Entry, 'First', sourceItemId: 1, action: EntryAction::Edited);
        self::assertSame(3, $this->badge());

        $this->persist($account, NotificationType::Entry, 'Elsewhere', sourceItemId: 4, action: EntryAction::Edited, contextId: 205);
        self::assertSame(4, $this->badge(), 'entries of every room count');
    }

    public function testCountsAgainWhenTheRoomPanelWasMarkedRead(): void
    {
        $account = $this->account;
        $this->persist($account, NotificationType::Entry, 'Here', sourceItemId: 1);
        $this->persist($account, NotificationType::Entry, 'Elsewhere', sourceItemId: 2, contextId: 205);
        $this->persist($account, NotificationType::RoomJoinDecision, 'Projektraum', sourceItemId: 43,
            payload: new NotificationPayload(decision: 'accepted'));
        self::assertSame(3, $this->badge());

        $this->createLiveComponent('NotificationPanel', ['account' => $account, 'contextId' => 105], $this->client)
            ->call('markAllRead');

        $bell = $this->createLiveComponent('NotificationBell', ['account' => $account], $this->client)
            ->emit(NotificationPanel::MARKED_ALL_READ);

        self::assertSame('2', trim($bell->render()->crawler()->filter('#cs-nav-notification-indicator')->text()));
        self::assertSame(2, $this->repository()->count(['readAt' => null]), 'the other room and the message stay unread');
    }

    public function testRoomLineDisappearsOnceTheActivityIsRead(): void
    {
        $account = $this->account;
        $this->persist($account, NotificationType::Entry, 'Some material', sourceItemId: 99);

        $component = $this->createLiveComponent('NotificationBell', ['account' => $account], $this->client);
        self::assertCount(1, $component->component()->getRoomActivity());

        $component->call('markAllRead');

        self::assertCount(0, $component->component()->getRoomActivity());
        self::assertSame(0, $this->repository()->count(['readAt' => null]), 'entry activity is marked read from the bell too');
    }

    public function testDecisionNotificationIsShown(): void
    {
        $account = $this->account;
        $this->persist(
            $account,
            NotificationType::RoomJoinDecision,
            'Projektraum',
            sourceItemId: 42,
            payload: new NotificationPayload(decision: 'accepted'),
        );

        $html = (string) $this->createLiveComponent('NotificationBell', ['account' => $account], $this->client)->render();

        self::assertStringContainsString('Projektraum', $html);
    }

    public function testDecidingAnAlreadyHandledRequestResolvesItQuietly(): void
    {
        $account = $this->account;
        $this->persist($account, NotificationType::RoomJoinRequest, 'Ada', sourceItemId: 42);

        $component = $this->createLiveComponent('NotificationBell', ['account' => $account], $this->client);

        // No such user exists, so the decider finds nothing to decide.
        $component->call('accept', ['id' => 42]);

        self::assertTrue($component->component()->alreadyDecided);
        self::assertSame(0, $this->repository()->count([]), 'the stale task is cleared');
    }

    public function testMarkAllReadLeavesOpenTasksCountable(): void
    {
        $account = $this->account;
        $this->persist($account, NotificationType::RoomJoinRequest, 'Ada', sourceItemId: 42);
        $this->persist($account, NotificationType::RoomJoinDecision, 'Projektraum', sourceItemId: 43);

        $component = $this->createLiveComponent('NotificationBell', ['account' => $account], $this->client);
        $component->call('markAllRead');

        self::assertSame(1, $this->repository()->count(['readAt' => null]), 'the task stays unread, the decision is read');
    }

    /**
     * The bell's mark-all covers the entry activity too, so the rubric lists
     * have to follow, as they do for the activity panel.
     */
    public function testMarkAllReadAlsoMarksTheEntriesReadForTheRubricLists(): void
    {
        $portal = $this->account->getPortal();
        $room = RoomFactory::createOne(['contextId' => $portal->getId(), 'portal' => $portal]);
        $member = RoomUserFactory::createOne(['account' => $this->account, 'room' => $room]);
        $material = MaterialFactory::createOne(['room' => $room, 'creator' => $member]);
        $materialId = $material->getItemId();
        $memberId = $member->getItemId();
        $this->persist($this->account, NotificationType::Entry, 'Material', sourceItemId: $materialId, contextId: $room->getItemId());

        $component = $this->createLiveComponent('NotificationBell', ['account' => $this->account], $this->client);
        $component->call('markAllRead');

        self::assertNotNull(self::getContainer()->get(ReaderRepository::class)->findOneByItemIdAndUserId($materialId, $memberId));
    }

    public function testOpeningAMessageMarksItReadAndFollowsItsLink(): void
    {
        $decision = $this->persist($this->account, NotificationType::RoomJoinDecision, 'Projektraum', sourceItemId: 43,
            payload: new NotificationPayload(decision: 'accepted'));
        $other = $this->persist($this->account, NotificationType::RoomJoinDecision, 'Anderer Raum', sourceItemId: 44,
            payload: new NotificationPayload(decision: 'rejected'));

        $component = $this->createLiveComponent('NotificationBell', ['account' => $this->account], $this->client)
            ->call('open', ['id' => $decision->getId()]);

        $roomHome = self::getContainer()->get('router')->generate('app_room_home', ['roomId' => 105]);
        self::assertTrue($component->response()->isRedirect($roomHome), 'a decision leads to its room');
        self::assertNotNull($this->repository()->find($decision->getId())->getReadAt());
        self::assertNull($this->repository()->find($other->getId())->getReadAt(), 'only the opened message is read');
    }

    public function testOpeningLeavesTasksAndOtherAccountsAlone(): void
    {
        $task = $this->persist($this->account, NotificationType::RoomJoinRequest, 'Ada', sourceItemId: 42);
        $stranger = AccountFactory::createOne([
            'activityState' => Account::ACTIVITY_ACTIVE,
            'locked' => false,
        ]);
        $foreign = $this->persist(
            $stranger,
            NotificationType::RoomJoinDecision,
            'Projektraum',
            sourceItemId: 43,
            payload: new NotificationPayload(decision: 'accepted'),
        );

        foreach ([$task, $foreign] as $notification) {
            $component = $this->createLiveComponent('NotificationBell', ['account' => $this->account], $this->client)
                ->call('open', ['id' => $notification->getId()]);

            self::assertFalse($component->response()->isRedirection());
            self::assertNull($this->repository()->find($notification->getId())->getReadAt());
        }
    }

    private function repository(): NotificationRepository
    {
        return self::getContainer()->get(NotificationRepository::class);
    }

    /**
     * @phpstan-impure reads the database afresh on every call
     */
    private function badge(): int
    {
        return $this->createLiveComponent('NotificationBell', ['account' => $this->account], $this->client)
            ->component()
            ->getUnreadCount();
    }

    public function testAReadDecisionLeavesTheDropdown(): void
    {
        $account = $this->account;
        $this->persist($account, NotificationType::RoomJoinDecision, 'Projektraum', 180,
            new NotificationPayload(decision: 'accepted'));

        $component = $this->createLiveComponent('NotificationBell', ['account' => $account], $this->client);
        self::assertStringContainsString('angenommen', (string) $component->render());

        $component->call('markAllRead');

        // Unlike a task, an informational message has nothing left to come back to.
        self::assertStringNotContainsString('angenommen', (string) $component->render());
    }

    private function persist(
        Account $account,
        NotificationType $type,
        string $title,
        int $sourceItemId,
        ?NotificationPayload $payload = null,
        \App\Enum\EntryAction $action = \App\Enum\EntryAction::Created,
        int $contextId = 105,
    ): Notification {
        // A request in between clears the entity manager, so look the account up again.
        $notification = new Notification(
            self::getContainer()->get(EntityManagerInterface::class)->find(Account::class, $account->getId()),
            $type,
            $contextId,
            $title,
            'Projektraum',
            new \DateTimeImmutable(),
            $sourceItemId,
            'user',
            $title,
            $type === NotificationType::Entry ? $action : null,
            $payload ?? new NotificationPayload(actorId: $sourceItemId),
        );
        $this->repository()->save($notification);

        return $notification;
    }
}
