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
use App\Entity\Portal;
use App\Entity\Room;
use App\Entity\User;
use App\Room\RoomType;
use App\User\UserStatus;
use DateTimeInterface;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityNotFoundException;
use Doctrine\ORM\NonUniqueResultException;
use Doctrine\ORM\NoResultException;
use Doctrine\ORM\Query\Expr\Join;
use Doctrine\ORM\Query\Parameter;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

class RoomRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Room::class);
    }

    /**
     * The room with the id, or none. A profile of a portal or of the server
     * names its context as a room, which leaves a reference to a room that
     * does not exist; such a reference is no room.
     *
     * WORKAROUND: User::$room maps user.context_id, which holds a portal or
     * the server for those profiles. Remove this override once the mapping
     * stops claiming a room there (context id as a plain column, portal from
     * portal_id).
     */
    public function find(mixed $id, LockMode|int|null $lockMode = null, ?int $lockVersion = null): ?Room
    {
        $room = parent::find($id, $lockMode, $lockVersion);
        if (null === $room || !$this->getEntityManager()->isUninitializedObject($room)) {
            return $room;
        }

        try {
            $this->getEntityManager()->initializeObject($room);
        } catch (EntityNotFoundException) {
            return null;
        }

        return $room;
    }

    /**
     * Returns a new QueryBuilder instance with a query that returns all non-deleted project and/or community rooms
     * for the given portal ID.
     *
     * @param int   $portalId  portal ID
     * @param array $roomTypes array of room type strings ('project' and/or 'community'), indicating which rooms shall be returned
     */
    public function getMainRoomQueryBuilder(int $portalId, array $roomTypes = ['project', 'community'], string $sort = 'activity'): QueryBuilder
    {
        // TODO: support portal settings option "All workspaces > Show templates in workplace list"

        $qb = $this->createQueryBuilder('r');

        $sortExploded = explode('_', $sort);

        if ('activity' === $sortExploded[0] || 'title' === $sortExploded[0]) {
            $orderBy = 'r.'.$sortExploded[0];
        } else {
            $orderBy = 'r.activity';
        }

        // NOTE: for activity, the sort order is switched around:
        //       $sort = 'activity' -> DESC
        //       $sort = 'activity_rev' -> ASC
        if (isset($sortExploded[1])) {
            $order = 'activity' === $sortExploded[0] ? 'ASC' : 'DESC';
        } else {
            $order = 'activity' === $sortExploded[0] ? 'DESC' : 'ASC';
        }

        return $qb
            ->where($qb->expr()->andX(
                $qb->expr()->eq('r.contextId', ':contextId'),
                $qb->expr()->in('r.type', $roomTypes),
                $qb->expr()->isNull('r.deletionDate'),
                $qb->expr()->isNull('r.deleter')
            ))
            ->orderBy($orderBy, $order)
            ->addOrderBy('r.template', 'ASC')
            ->setParameter('contextId', $portalId);
    }

    /**
     * @throws NoResultException
     * @throws NonUniqueResultException
     */
    public function getNumActiveRoomsByPortal(int $portalId): int
    {
        return $this->createQueryBuilder('r')
            ->select('COUNT(r.itemId) as num')
            ->where('r.contextId = :portalId')
            ->andWhere('r.deletionDate IS NULL')
            ->andWhere('r.deleter IS NULL')
            ->andWhere('r.type != :privateRoomType')
            ->setParameter('portalId', $portalId)
            ->setParameter('privateRoomType', 'privateroom')
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Rooms of the given types across all portals, oldest first — a window of
     * them if $limit is given, so a page follows on from the one before.
     *
     * @param list<RoomType> $types
     *
     * @return Room[]
     */
    public function findOfTypes(array $types, int $offset = 0, ?int $limit = null): array
    {
        return $this->createQueryBuilder('r')
            ->andWhere('r.type IN (:types)')
            ->setParameter('types', $types)
            ->orderBy('r.itemId', 'ASC')
            ->setFirstResult($offset)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * How many rooms {@see self::findOfTypes()} holds in all.
     *
     * @param list<RoomType> $types
     */
    public function countOfTypes(array $types): int
    {
        return (int) $this->createQueryBuilder('r')
            ->select('COUNT(r.itemId)')
            ->andWhere('r.type IN (:types)')
            ->setParameter('types', $types)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * The room with this id, if it is of one of the given types.
     *
     * @param list<RoomType> $types
     */
    public function findOneOfTypes(int $itemId, array $types): ?Room
    {
        return $this->findOneBy(['itemId' => $itemId, 'type' => $types]);
    }

    /**
     * This will not return user rooms, because they to not exist in the portal context.
     * @return Room[]
     */
    public function getActiveRoomsByAccount(Account $account, array $roomTypes = ['project', 'community', 'grouproom']): array
    {
        $qb = $this->createQueryBuilder('r');

        return $qb
            ->select()
            ->innerJoin(User::class, 'u', Join::WITH, 'u.room = r')
            ->andWhere('r.deletionDate IS NULL')
            ->andWhere('r.deleter IS NULL')
            ->andWhere('r.contextId = :contextId')
            ->andWhere('u.deletionDate IS NULL')
            ->andWhere('u.deleter IS NULL')
            ->andWhere('IDENTITY(u.account) = :accountId')
            ->andWhere($qb->expr()->in('r.type', $roomTypes))
            ->setParameter(':contextId', $account->getPortal()->getId())
            ->setParameter(':accountId', $account->getId())
            ->getQuery()
            ->getResult();
    }

    /**
     * Live project rooms of the portal whose title contains the term or whose
     * id is the term, by title.
     *
     * @return list<Room>
     */
    public function findLiveProjectRoomsOfPortalMatching(int $portalId, string $term, int $limit): array
    {
        $term = trim($term);
        if ('' === $term) {
            return [];
        }

        $qb = $this->liveProjectRoomsOfPortal($portalId);
        $matches = $qb->expr()->orX('r.title LIKE :title');
        $qb->setParameter('title', '%'.addcslashes($term, '%_\\').'%');
        if (ctype_digit($term)) {
            $matches->add('r.itemId = :itemId');
            $qb->setParameter('itemId', (int) $term);
        }

        return $qb
            ->andWhere($matches)
            ->orderBy('r.title')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    public function findLiveProjectRoomOfPortal(int $portalId, int $itemId): ?Room
    {
        return $this->liveProjectRoomsOfPortal($portalId)
            ->andWhere('r.itemId = :itemId')
            ->setParameter('itemId', $itemId)
            ->getQuery()
            ->getOneOrNullResult();
    }

    private function liveProjectRoomsOfPortal(int $portalId): QueryBuilder
    {
        return $this->createQueryBuilder('r')
            ->where('r.contextId = :portalId')
            ->andWhere('r.type = :type')
            ->andWhere('r.deleter IS NULL')
            ->andWhere('r.deletionDate IS NULL')
            ->setParameter('portalId', $portalId)
            ->setParameter('type', RoomType::Project->value);
    }

    /**
     * Ids of every live private room the account has a live profile in.
     * Normally one; historical data holds accounts with several.
     *
     * @return list<int>
     */
    public function findLivePrivateRoomIdsOf(Account $account): array
    {
        return array_map('intval', $this->createQueryBuilder('r')
            ->select('r.itemId')
            ->innerJoin(User::class, 'u', Join::WITH, 'u.room = r AND u.deleter IS NULL AND u.deletionDate IS NULL AND IDENTITY(u.account) = :accountId')
            ->where('r.type = :type')
            ->andWhere('r.deleter IS NULL')
            ->andWhere('r.deletionDate IS NULL')
            ->orderBy('r.itemId')
            ->setParameter('accountId', $account->getId())
            ->setParameter('type', RoomType::PrivateRoom->value)
            ->getQuery()
            ->getSingleColumnResult());
    }

    /**
     * Returns the private room (type = 'privateroom') for a given portal and account, if any.
     */
    public function findOnePrivateByPortalIdAndAccount(int $portalId, Account $account): ?Room
    {
        return $this->createQueryBuilder('r')
            ->select('r')
            ->innerJoin(User::class, 'u', Join::WITH, 'u.room = r AND u.deleter IS NULL AND u.deletionDate IS NULL AND IDENTITY(u.account) = :accountId')
            ->where('r.contextId = :portalId')
            ->andWhere('r.deleter IS NULL')
            ->andWhere('r.deletionDate IS NULL')
            ->andWhere('r.type = :type')
            ->orderBy('r.creationDate', 'DESC')
            ->setParameters(new ArrayCollection([
                new Parameter('portalId', $portalId),
                new Parameter('accountId', $account->getId()),
                new Parameter('type', 'privateroom'),
            ]))
            ->getQuery()
            ->setMaxResults(1)
            ->getOneOrNullResult();
    }

    /**
     * Rooms of the given types in the account's portal in which this account
     * is the only living moderator.
     *
     * The room types are an argument on purpose. The legacy room list widened
     * to group rooms as soon as a current portal happened to be set on the
     * environment, so the answer depended on what the process had handled
     * before.
     *
     * @param string[] $roomTypes
     *
     * @return Room[]
     */
    public function findRoomsWithSoleModerator(Account $account, array $roomTypes): array
    {
        $portalId = $account->getPortal()?->getId();
        if (null === $portalId || [] === $roomTypes) {
            return [];
        }

        $moderatorCount = $this->getEntityManager()->createQueryBuilder()
            ->select('COUNT(other.itemId)')
            ->from(User::class, 'other')
            ->where('other.room = r')
            ->andWhere('other.deleter IS NULL')
            ->andWhere('other.deletionDate IS NULL')
            ->andWhere('other.status = :moderator');

        $qb = $this->createQueryBuilder('r');

        return $qb
            ->select('r')
            ->innerJoin(User::class, 'own', Join::WITH, 'own.room = r AND own.deleter IS NULL AND own.deletionDate IS NULL AND own.status = :moderator AND IDENTITY(own.account) = :accountId')
            ->where('r.contextId = :portalId')
            ->andWhere('r.deleter IS NULL')
            ->andWhere('r.deletionDate IS NULL')
            ->andWhere($qb->expr()->in('r.type', ':roomTypes'))
            ->andWhere('('.$moderatorCount->getDQL().') = 1')
            ->setParameters(new ArrayCollection([
                new Parameter('portalId', $portalId),
                new Parameter('accountId', $account->getId()),
                new Parameter('moderator', UserStatus::Moderator->value),
                new Parameter('roomTypes', $roomTypes),
            ]))
            ->getQuery()
            ->getResult();
    }

    public function getProjectAndUserRoomIds(): array
    {
        $query = $this->getEntityManager()->createQuery('
            SELECT r.itemId FROM App\Entity\Room r
            WHERE (r.type = :projectType OR r.type = :userroomType)
        ');
        $query->setParameters(new ArrayCollection([
            new Parameter('projectType', 'project'),
            new Parameter('userroomType', 'userroom'),
        ]));

        return array_column($query->getResult(), 'itemId');
    }

    /**
     * Moves every room of one portal from one activity state to another.
     *
     * Scoped to a portal on purpose: the settings that trigger this belong to
     * a single portal, and without the filter one portal's change reset the
     * rooms of all the others.
     *
     * $stateUpdated is the deadline base of the target state — null for
     * states that have no deadline, see RoomManager.
     */
    public function updateActivity(Portal $portal, string $oldState, string $newState, ?DateTimeInterface $stateUpdated): mixed
    {
        return $this->createQueryBuilder('r')
            ->update()
            ->set('r.activityState', ':newState')
            ->set('r.activityStateUpdated', ':stateUpdated')
            ->where('r.activityState = :oldState')
            ->andWhere('r.portal = :portal')
            ->setParameter('oldState', $oldState)
            ->setParameter('newState', $newState)
            ->setParameter('stateUpdated', $stateUpdated)
            ->setParameter('portal', $portal)
            ->getQuery()
            ->execute();
    }

    /**
     * Marks a single room active again, as a statement rather than through the unit
     * of work, so that callers on kernel.terminate need not flush.
     */
    public function markActive(int $roomId): void
    {
        $this->createQueryBuilder('r')
            ->update()
            ->set('r.activityState', ':state')
            ->set('r.activityStateUpdated', ':updated')
            ->where('r.itemId = :roomId')
            ->setParameter('state', Room::ACTIVITY_ACTIVE)
            ->setParameter('updated', null)
            ->setParameter('roomId', $roomId)
            ->getQuery()
            ->execute();
    }

    public function countByPortalAndType()
    {
        return $this->createQueryBuilder('r')
            ->groupBy('r.contextId')
            ->addGroupBy('r.type')
            ->select('COUNT(r) as count', 'r.type', 'p.title as portal')
            ->innerJoin(Portal::class, 'p', Join::WITH, 'r.contextId = p.id')
            ->andWhere('r.deleter IS NULL')
            ->andWhere('r.deletionDate IS NULL')
            ->andWhere('p.deleter IS NULL')
            ->andWhere('p.deletionDate IS NULL')
            ->getQuery()
            ->getResult();
    }

    public function findAllIds(array $excludedTypes = []): array
    {
        $query = $this->getEntityManager()->createQuery('
            SELECT r.itemId FROM App\Entity\Room r
            WHERE r.type NOT IN (:excludedTypes) AND
            r.deleter IS NULL AND
            r.deletionDate IS NULL
        ');
        $query->setParameters([
            'excludedTypes' => $excludedTypes,
        ]);

        return array_column($query->getResult(), 'itemId');
    }
}
