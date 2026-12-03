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

use App\Entity\Items;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository as ServiceEntityRepositoryAlias;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\ORM\NonUniqueResultException;
use Doctrine\ORM\NoResultException;
use Doctrine\Persistence\ManagerRegistry;

class ItemRepository extends ServiceEntityRepositoryAlias
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Items::class);
    }

    /**
     * @throws NoResultException
     * @throws NonUniqueResultException
     */
    public function getNumItems(int $itemId): int
    {
        $query = $this->getEntityManager()->createQuery('
            SELECT COUNT(i.itemId) FROM App\Entity\Items i
            WHERE i.itemId = :itemId
        ');
        $query->setParameter('itemId', $itemId);

        return $query->getSingleScalarResult();
    }

    public function getPinnedItemsByRoomId(int $roomId): array
    {
        return $this->getPinnedItemsByRoomIdAndType($roomId, []);
    }

    /**
     * Loads whole entities: a partly hydrated one would stay in the identity
     * map, and later lookups of the same item in this request would read its
     * missing fields (e.g. `type`) as defaults.
     */
    public function getPinnedItemsByRoomIdAndType(int $roomId, array $types): array
    {
        $queryBuilder = $this->createQueryBuilder('i')
            ->where('i.pinned = 1')
            ->andWhere('i.contextId = :roomId')
            ->andWhere('i.draft = 0')
            ->andWhere('i.deletionDate IS NULL')
            ->andWhere('i.deleterId IS NULL')
            ->orderBy('i.modificationDate', 'DESC')
            ->setParameter('roomId', $roomId);

        if (!empty($types)) {
            $queryBuilder
                ->andWhere('i.type IN (:types)')
                ->setParameter('types', $types);
        }

        return $queryBuilder->getQuery()->execute();
    }
}
