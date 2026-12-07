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

namespace App\Repository;

use App\Entity\Account;
use App\Entity\Notification;
use App\Enum\EntryAction;
use App\Enum\NotificationType;
use App\Notification\RoomActivitySummary;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Notification>
 */
class NotificationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Notification::class);
    }

    public function save(Notification $notification): void
    {
        $em = $this->getEntityManager();
        $em->persist($notification);
        $em->flush();
    }

    public function remove(Notification $notification): void
    {
        $em = $this->getEntityManager();
        $em->remove($notification);
        $em->flush();
    }

    /**
     * Unread count for an indicator, optionally scoped to one room and to
     * certain types (the bell counts everything except content activity).
     *
     * @param NotificationType[] $types empty means every type
     */
    public function countUnreadForAccount(Account $account, ?int $contextId = null, array $types = []): int
    {
        return (int) $this->accountQuery($account, true, $contextId, $types)
            ->select('COUNT(n.id)')
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Entries with unread activity, for the bell's badge: an entry counts once,
     * however many of its events (created, edited, annotated, answered) are unread.
     */
    public function countUnreadEntries(Account $account): int
    {
        return (int) $this->accountQuery($account, true, null, [NotificationType::Entry])
            ->select('COUNT(DISTINCT n.sourceItemId)')
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Notifications for the activity panel, newest first, optionally scoped to
     * one room. Read and unread rows alike are listed by default; rows only ever
     * leave the panel through the retention cron (or when their item is
     * deleted). $unreadOnly narrows it for the bell, where a message that has
     * been read has served its purpose and should stop taking up room.
     *
     * @param NotificationType[] $types empty means every type
     *
     * @return Notification[]
     */
    public function findForAccount(Account $account, ?int $contextId = null, int $limit = 50, array $types = [], bool $unreadOnly = false): array
    {
        return $this->accountQuery($account, $unreadOnly, $contextId, $types)
            ->orderBy('n.createdAt', 'DESC')->addOrderBy('n.id', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * Per-event idempotency guard: has the event for this item at this exact
     * time already been fanned out? Distinct edits happen at distinct times and
     * are logged separately; only a messenger retry of the same event matches.
     */
    public function existsForSourceItemAt(int $sourceItemId, \DateTimeImmutable $occurredAt): bool
    {
        $count = (int) $this->createQueryBuilder('n')
            ->select('COUNT(n.id)')
            ->andWhere('n.sourceItemId = :id')->setParameter('id', $sourceItemId)
            ->andWhere('n.createdAt = :at')->setParameter('at', $occurredAt)
            ->getQuery()
            ->getSingleScalarResult();

        return $count > 0;
    }

    /**
     * Mark every unread notification of an account read in one statement,
     * optionally limited to one room (the room panel's mark-all action) and to
     * certain types — open tasks must stay unread, or the bell would stop
     * counting work that is still waiting.
     *
     * @param NotificationType[] $types empty means every type
     *
     * @return int number of rows updated
     */
    public function markAllReadForAccount(Account $account, \DateTimeImmutable $now, ?int $contextId = null, array $types = []): int
    {
        $dql = 'UPDATE App\Entity\Notification n
                SET n.readAt = :now
                WHERE n.recipient = :account AND n.readAt IS NULL';

        if ($contextId !== null) {
            $dql .= ' AND n.contextId = :ctx';
        }

        if ($types !== []) {
            $dql .= ' AND n.type IN (:types)';
        }

        $query = $this->getEntityManager()->createQuery($dql)
            ->setParameter('now', $now)
            ->setParameter('account', $account);

        if ($contextId !== null) {
            $query->setParameter('ctx', $contextId);
        }

        if ($types !== []) {
            $query->setParameter('types', $types);
        }

        return (int) $query->execute();
    }

    /**
     * The distinct items behind an account's unread notifications.
     *
     * @param NotificationType[] $types empty means every type
     *
     * @return int[]
     */
    public function findUnreadSourceItemIds(Account $account, ?int $contextId = null, array $types = []): array
    {
        $ids = $this->accountQuery($account, true, $contextId, $types)
            ->select('DISTINCT n.sourceItemId')
            ->andWhere('n.sourceItemId IS NOT NULL')
            ->getQuery()
            ->getSingleColumnResult();

        return array_map(intval(...), $ids);
    }

    /**
     * Mark every unread notification an account holds for one source item read.
     * Backs "opening the entry's detail page marks it read", regardless of how
     * the page was reached. Covers all events for the item (create and edits).
     *
     * @return int number of rows updated
     */
    public function markReadForAccountAndSourceItem(Account $account, int $sourceItemId, \DateTimeImmutable $now): int
    {
        // A task is settled by deciding it, never by looking at something. The
        // source item of a join request is the requesting person's user entry,
        // so opening their profile would otherwise silently clear the badge.
        $tasks = array_values(array_filter(
            NotificationType::cases(),
            static fn (NotificationType $type): bool => $type->awaitsDecision(),
        ));

        return (int) $this->getEntityManager()
            ->createQuery(
                'UPDATE App\Entity\Notification n
                 SET n.readAt = :now
                 WHERE n.recipient = :account AND n.sourceItemId = :item AND n.readAt IS NULL
                   AND n.type NOT IN (:tasks)'
            )
            ->setParameter('now', $now)
            ->setParameter('account', $account)
            ->setParameter('item', $sourceItemId)
            ->setParameter('tasks', $tasks)
            ->execute();
    }

    /**
     * Drop notifications pointing at an item that no longer exists.
     *
     * @return int number of rows deleted
     */
    public function removeForSourceItem(int $sourceItemId): int
    {
        return (int) $this->getEntityManager()
            ->createQuery('DELETE App\Entity\Notification n WHERE n.sourceItemId = :id')
            ->setParameter('id', $sourceItemId)
            ->execute();
    }

    /**
     * Drop every notification of one room, for all recipients, once the room
     * itself is deleted.
     *
     * @return int number of rows deleted
     */
    public function removeForContext(int $contextId): int
    {
        return (int) $this->getEntityManager()
            ->createQuery('DELETE App\Entity\Notification n WHERE n.contextId = :ctx')
            ->setParameter('ctx', $contextId)
            ->execute();
    }

    /**
     * Drop an account's notifications from one room, once its membership there
     * has ended: what the room holds is no longer the account's to see.
     *
     * @return int number of rows deleted
     */
    public function removeForRecipientInContext(int $accountId, int $contextId): int
    {
        return (int) $this->getEntityManager()
            ->createQuery('DELETE App\Entity\Notification n WHERE IDENTITY(n.recipient) = :account AND n.contextId = :ctx')
            ->setParameter('account', $accountId)
            ->setParameter('ctx', $contextId)
            ->execute();
    }

    /**
     * Unread entry activity per room, condensed for the bell: one summary per
     * room, counting distinct entries per action so repeated edits of the same
     * entry stay a single number.
     *
     * @return RoomActivitySummary[] newest activity first
     */
    public function summariseUnreadEntryActivity(Account $account, int $roomLimit = 20): array
    {
        $rows = $this->createQueryBuilder('n')
            ->select('n.contextId AS contextId', 'n.roomTitle AS roomTitle', 'n.action AS action')
            ->addSelect('COUNT(DISTINCT n.sourceItemId) AS entries', 'MAX(n.createdAt) AS newestAt')
            ->andWhere('n.recipient = :account')->setParameter('account', $account)
            ->andWhere('n.type = :type')->setParameter('type', NotificationType::Entry)
            ->andWhere('n.readAt IS NULL')
            ->groupBy('n.contextId')->addGroupBy('n.roomTitle')->addGroupBy('n.action')
            ->getQuery()
            ->getResult();

        /** @var array<int, array{title: string, counts: array<string, int>, newest: string}> $byRoom */
        $byRoom = [];
        foreach ($rows as $row) {
            $contextId = (int) $row['contextId'];
            $action = $row['action'] instanceof EntryAction ? $row['action']->value : (string) $row['action'];

            $byRoom[$contextId]['title'] = (string) $row['roomTitle'];
            $byRoom[$contextId]['counts'][$action] = (int) $row['entries'];
            $newest = (string) $row['newestAt'];
            if (!isset($byRoom[$contextId]['newest']) || $newest > $byRoom[$contextId]['newest']) {
                $byRoom[$contextId]['newest'] = $newest;
            }
        }

        $summaries = [];
        foreach ($byRoom as $contextId => $room) {
            $summaries[] = new RoomActivitySummary(
                $contextId,
                $room['title'],
                $room['counts'][EntryAction::Created->value] ?? 0,
                $room['counts'][EntryAction::Edited->value] ?? 0,
                $room['counts'][EntryAction::Annotated->value] ?? 0,
                new \DateTimeImmutable($room['newest']),
                $room['counts'][EntryAction::Answered->value] ?? 0,
            );
        }

        usort($summaries, static fn (RoomActivitySummary $a, RoomActivitySummary $b): int => $b->newestAt <=> $a->newestAt);

        return array_slice($summaries, 0, $roomLimit);
    }

    /**
     * Is there still an open notification of this type for the source item?
     * Backs "was this join request already decided?".
     */
    public function existsOfTypeForSourceItem(NotificationType $type, int $sourceItemId): bool
    {
        return (int) $this->createQueryBuilder('n')
            ->select('COUNT(n.id)')
            ->andWhere('n.type = :type')->setParameter('type', $type)
            ->andWhere('n.sourceItemId = :item')->setParameter('item', $sourceItemId)
            ->getQuery()
            ->getSingleScalarResult() > 0;
    }

    /**
     * Resolve a task: drop every recipient's notification of this type for the
     * source item, so a decision made by one moderator clears it for all.
     *
     * @return int number of rows deleted
     */
    public function removeOfTypeForSourceItem(NotificationType $type, int $sourceItemId): int
    {
        return (int) $this->getEntityManager()
            ->createQuery('DELETE App\Entity\Notification n WHERE n.type = :type AND n.sourceItemId = :item')
            ->setParameter('type', $type)
            ->setParameter('item', $sourceItemId)
            ->execute();
    }

    /**
     * Active dismissal: drop notifications created before a cutoff, regardless of
     * read state. Backs the 30-day auto-dismiss cron, which passes the types that
     * may age out — an undecided task must never disappear on its own.
     *
     * @param NotificationType[] $types empty means every type
     *
     * @return int number of rows deleted
     */
    public function removeOlderThan(\DateTimeImmutable $cutoff, array $types = []): int
    {
        $dql = 'DELETE App\Entity\Notification n WHERE n.createdAt < :cutoff';

        if ($types !== []) {
            $dql .= ' AND n.type IN (:types)';
        }

        $query = $this->getEntityManager()->createQuery($dql)->setParameter('cutoff', $cutoff);

        if ($types !== []) {
            $query->setParameter('types', $types);
        }

        return (int) $query->execute();
    }

    /**
     * @param NotificationType[] $types empty means every type
     */
    private function accountQuery(Account $account, bool $unreadOnly, ?int $contextId, array $types = []): QueryBuilder
    {
        $qb = $this->createQueryBuilder('n')
            ->andWhere('n.recipient = :account')->setParameter('account', $account);

        if ($unreadOnly) {
            $qb->andWhere('n.readAt IS NULL');
        }

        if ($contextId !== null) {
            $qb->andWhere('n.contextId = :ctx')->setParameter('ctx', $contextId);
        }

        if ($types !== []) {
            $qb->andWhere('n.type IN (:types)')->setParameter('types', $types);
        }

        return $qb;
    }
}
