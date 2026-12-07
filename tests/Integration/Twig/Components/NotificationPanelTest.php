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
use App\Repository\NotificationRepository;
use App\Repository\ReaderRepository;
use App\Twig\Components\NotificationPanel;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Tests\Factory\AccountFactory;
use Tests\Factory\AnnotationFactory;
use Tests\Factory\AuthSourceLocalFactory;
use Tests\Factory\MaterialFactory;
use Tests\Factory\PortalFactory;
use Tests\Factory\RoomFactory;
use Tests\Factory\RoomUserFactory;
use Tests\Factory\SectionFactory;

/**
 * Pins the {@see \App\Twig\Components\NotificationPanel} live component: it groups
 * an item's events into one row, marks the whole list read in place, and scopes to
 * one room when a context id is given.
 */
final class NotificationPanelTest extends WebTestCase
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
        $password = 'panel-component-test';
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

    public function testRendersEntriesWithoutAPerRowReadControl(): void
    {
        $account = $this->account;
        $this->persist($account, sourceItemId: 100, title: 'First entry');
        $this->persist($account, sourceItemId: 200, title: 'Second entry');

        $component = $this->createLiveComponent('NotificationPanel', ['account' => $account], $this->client);

        $html = (string) $component->render();
        self::assertStringContainsString('First entry', $html);
        self::assertStringContainsString('Second entry', $html);
        self::assertSame(2, $this->repository()->count(['readAt' => null]));

        // A single entry is marked read by opening it, not from the panel.
        self::assertStringNotContainsString('markRead', $html);
        self::assertStringContainsString('markAllRead', $html, 'the list-wide action stays');
    }

    public function testGroupsEventsOfTheSameItemIntoOneRow(): void
    {
        $account = $this->account;
        $this->persist($account, sourceItemId: 500, title: 'My material', action: EntryAction::Created, createdAt: new \DateTimeImmutable('2026-06-01 10:00:00'));
        $this->persist($account, sourceItemId: 500, title: 'My material', action: EntryAction::Edited, createdAt: new \DateTimeImmutable('2026-06-02 10:00:00'));
        $this->persist($account, sourceItemId: 600, title: 'Other entry', createdAt: new \DateTimeImmutable('2026-05-01 10:00:00'));

        $component = $this->createLiveComponent('NotificationPanel', ['account' => $account], $this->client);

        $groups = $component->component()->getGroups();
        self::assertCount(2, $groups, 'the two events for item 500 collapse into one row');
        self::assertCount(2, $groups[0]->events(), 'the active item (500) is first and holds both of its events');

        self::assertSame(3, $this->repository()->count([]), 'nothing is deleted by hand');
    }

    /**
     * The rubric feed and the detail page name the last editor; a row of edits
     * that named the first one pointed at the wrong person.
     */
    public function testTheHeadlineNamesTheNewestEditor(): void
    {
        $account = $this->account;
        $this->persist($account, sourceItemId: 500, title: 'Edited entry', action: EntryAction::Edited, createdAt: new \DateTimeImmutable('2026-06-01 10:00:00'), actorName: 'First Editor');
        $this->persist($account, sourceItemId: 500, title: 'Edited entry', action: EntryAction::Edited, createdAt: new \DateTimeImmutable('2026-06-02 10:00:00'), actorName: 'Last Editor');

        $crawler = $this->createLiveComponent('NotificationPanel', ['account' => $account], $this->client)->render()->crawler();

        $byline = $crawler->filter('h4.uk-comment-title + .uk-comment-meta')->text();
        self::assertStringContainsString('Last Editor', $byline);
        self::assertStringNotContainsString('First Editor', $byline);
        self::assertSame('Last Editor', $crawler->filter('img.cs-comment-thumbnail')->attr('title'));
    }

    public function testANewPostIsNamedAsSuch(): void
    {
        $account = $this->account;
        $this->persist($account, sourceItemId: 700, title: 'Offene Fragen', action: EntryAction::Answered, createdAt: new \DateTimeImmutable('2026-06-01 10:00:00'), actorName: 'Dana Post');
        $this->persist($account, sourceItemId: 700, title: 'Offene Fragen', action: EntryAction::Answered, createdAt: new \DateTimeImmutable('2026-06-02 10:00:00'), actorName: 'Eli Antwort');

        $crawler = $this->createLiveComponent('NotificationPanel', ['account' => $account], $this->client)->render()->crawler();

        self::assertStringContainsString('Neuer Beitrag von Eli Antwort', $crawler->filter('h4.uk-comment-title + .uk-comment-meta')->text());
        // the event icons below the headline, one per post
        self::assertCount(2, $crawler->filter('i.uk-icon-reply'));
    }

    public function testMarkAllReadClearsTheUnreadState(): void
    {
        $account = $this->account;
        $this->persist($account, sourceItemId: 1, title: 'One');
        $this->persist($account, sourceItemId: 2, title: 'Two');

        $component = $this->createLiveComponent('NotificationPanel', ['account' => $account], $this->client);
        $component->call('markAllRead');

        self::assertSame(2, $this->repository()->count([]), 'the entries stay listed');
        self::assertSame(0, $this->repository()->count(['readAt' => null]));
    }

    /**
     * The rubric lists flag entries from the reader table, not from the
     * notifications; marking the list read has to reach both, as opening the
     * entry does.
     */
    public function testMarkAllReadAlsoMarksTheEntriesReadForTheRubricLists(): void
    {
        [$roomId, $memberId, $entryIds] = $this->materialWithSectionAndAnnotation();
        $this->persist($this->account, sourceItemId: $entryIds[0], title: 'Material', contextId: $roomId);

        $component = $this->createLiveComponent('NotificationPanel', ['account' => $this->account, 'contextId' => $roomId], $this->client);
        $component->call('markAllRead');

        foreach ($entryIds as $entryId) {
            self::assertNotNull(
                $this->readers()->findOneByItemIdAndUserId($entryId, $memberId),
                "item {$entryId} is still flagged unread in the rubric list",
            );
        }
    }

    public function testMarkAllReadInOneRoomLeavesTheEntriesOfAnotherRoomUnread(): void
    {
        [$roomId, , [$materialId]] = $this->materialWithSectionAndAnnotation();
        [$otherRoomId, $otherMemberId, [$otherMaterialId]] = $this->materialWithSectionAndAnnotation();
        $this->persist($this->account, sourceItemId: $materialId, title: 'Here', contextId: $roomId);
        $this->persist($this->account, sourceItemId: $otherMaterialId, title: 'There', contextId: $otherRoomId);

        $component = $this->createLiveComponent('NotificationPanel', ['account' => $this->account, 'contextId' => $roomId], $this->client);
        $component->call('markAllRead');

        self::assertNull($this->readers()->findOneByItemIdAndUserId($otherMaterialId, $otherMemberId));
    }

    public function testMarkAllReadTellsTheBellToCountAgain(): void
    {
        $this->persist($this->account, sourceItemId: 1, title: 'One');

        $component = $this->createLiveComponent('NotificationPanel', ['account' => $this->account], $this->client);
        $component->call('markAllRead');

        $emitted = json_decode(
            (string) $component->render()->crawler()->filter('[data-live-events-to-emit-value]')->attr('data-live-events-to-emit-value'),
            true,
            flags: \JSON_THROW_ON_ERROR,
        );
        self::assertSame([NotificationPanel::MARKED_ALL_READ], array_column($emitted, 'event'));
    }

    public function testMarkAllReadLeavesAnUndecidedTaskAlone(): void
    {
        $account = $this->account;
        $this->persist($account, sourceItemId: 1, title: 'An entry');
        $task = $this->persist($account, sourceItemId: 77, title: 'Someone wants in', type: NotificationType::RoomJoinRequest);

        $component = $this->createLiveComponent('NotificationPanel', ['account' => $account], $this->client);
        $component->call('markAllRead');

        // The panel clears its own list; the bell keeps counting what still needs deciding.
        self::assertNull($this->repository()->find($task->getId())->getReadAt());
        self::assertSame(1, $this->repository()->count(['readAt' => null]));
    }

    public function testScopesToOneRoomWhenContextGiven(): void
    {
        $account = $this->account;
        $this->persist($account, sourceItemId: 1, title: 'In room ten', contextId: 10);
        $this->persist($account, sourceItemId: 2, title: 'In room twenty', contextId: 20);

        $component = $this->createLiveComponent('NotificationPanel', ['account' => $account, 'contextId' => 10], $this->client);

        $html = (string) $component->render();
        self::assertStringContainsString('In room ten', $html);
        self::assertStringNotContainsString('In room twenty', $html);
    }

    /**
     * A room the account belongs to, holding a material with a section and an annotation.
     *
     * @return array{int, int, list<int>} room id, the account's membership id, and the material, section and annotation ids
     */
    private function materialWithSectionAndAnnotation(): array
    {
        $portal = $this->account->getPortal();
        $room = RoomFactory::createOne(['contextId' => $portal->getId(), 'portal' => $portal]);
        $member = RoomUserFactory::createOne(['account' => $this->account, 'room' => $room]);
        $owner = ['room' => $room, 'creator' => $member];

        $material = MaterialFactory::createOne($owner);
        $section = SectionFactory::createOne($owner + ['material' => $material]);
        $annotation = AnnotationFactory::createOne($owner + ['linkedItemId' => $material->getItemId()]);

        return [
            $room->getItemId(),
            $member->getItemId(),
            [$material->getItemId(), $section->getItemId(), $annotation->getItemId()],
        ];
    }

    private function readers(): ReaderRepository
    {
        return self::getContainer()->get(ReaderRepository::class);
    }

    private function repository(): NotificationRepository
    {
        return self::getContainer()->get(NotificationRepository::class);
    }

    private function persist(
        Account $account,
        int $sourceItemId,
        string $title,
        int $contextId = 5,
        EntryAction $action = EntryAction::Created,
        ?\DateTimeImmutable $createdAt = null,
        NotificationType $type = NotificationType::Entry,
        string $actorName = 'Actor',
    ): Notification {
        $notification = new Notification(
            $account,
            $type,
            $contextId,
            $title,
            'Room',
            $createdAt ?? new \DateTimeImmutable(),
            $sourceItemId,
            'material',
            $actorName,
            // Only an entry carries an action; the entity refuses anything else.
            $type === NotificationType::Entry ? $action : null,
        );
        $this->repository()->save($notification);

        return $notification;
    }
}
