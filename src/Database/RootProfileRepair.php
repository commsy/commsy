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

namespace App\Database;

use Doctrine\DBAL\Connection;
use RuntimeException;

/**
 * Makes sure root has its one live profile in the server context, which
 * signing in as root and several background tasks look up. A deleted one is
 * restored with its id, so that references to it hold; a missing one is
 * created with the id the installation gives it.
 */
final readonly class RootProfileRepair
{
    public const int SERVER_ID = 99;
    public const int PROFILE_ID = 98;

    public function __construct(private Connection $connection)
    {
    }

    /**
     * @return string what was done, for the migration's output
     */
    public function repair(): string
    {
        $accountId = $this->rootAccountId();

        $live = $this->profileId(deleted: false);
        if (null !== $live) {
            $this->restoreItem($live);
            $this->linkAccount($live, $accountId);

            return "Root profile $live is present.";
        }

        $deleted = $this->profileId(deleted: true);
        if (null !== $deleted) {
            $this->connection->update('user', ['deletion_date' => null, 'deleter_id' => null], ['item_id' => $deleted]);
            $this->restoreItem($deleted);
            $this->linkAccount($deleted, $accountId);

            return "Root profile $deleted restored.";
        }

        $this->create($accountId);

        return 'Root profile '.self::PROFILE_ID.' created.';
    }

    private function rootAccountId(): ?int
    {
        $id = $this->connection->createQueryBuilder()
            ->select('a.id')
            ->from('accounts', 'a')
            ->where("a.username = 'root'")
            ->andWhere('a.portal_id IS NULL')
            ->executeQuery()
            ->fetchOne();

        return false === $id ? null : (int) $id;
    }

    /**
     * The root profile in the server context, the installation's id first.
     */
    private function profileId(bool $deleted): ?int
    {
        $id = $this->connection->createQueryBuilder()
            ->select('u.item_id')
            ->from('user', 'u')
            ->where("u.user_id = 'root'")
            ->andWhere('u.context_id = :server')
            ->andWhere($deleted ? 'u.deletion_date IS NOT NULL' : 'u.deletion_date IS NULL')
            ->orderBy('u.item_id = :installed', 'DESC')
            ->addOrderBy('u.item_id')
            ->setMaxResults(1)
            ->setParameter('server', self::SERVER_ID)
            ->setParameter('installed', self::PROFILE_ID)
            ->executeQuery()
            ->fetchOne();

        return false === $id ? null : (int) $id;
    }

    /**
     * The twin row in items, live.
     */
    private function restoreItem(int $profileId): void
    {
        if (null === $this->item($profileId)) {
            $this->connection->insert('items', [
                'item_id' => $profileId,
                'context_id' => self::SERVER_ID,
                'type' => 'user',
            ]);

            return;
        }

        $this->connection->update('items', ['deletion_date' => null, 'deleter_id' => null], ['item_id' => $profileId]);
    }

    private function linkAccount(int $profileId, ?int $accountId): void
    {
        if (null === $accountId) {
            return;
        }

        $this->connection->createQueryBuilder()
            ->update('user')
            ->set('account_id', ':account')
            ->where('item_id = :profile')
            ->andWhere('account_id IS NULL')
            ->setParameter('account', $accountId)
            ->setParameter('profile', $profileId)
            ->executeStatement();
    }

    private function create(?int $accountId): void
    {
        $id = self::PROFILE_ID;
        $taken = $this->connection->createQueryBuilder()
            ->select('1')->from('user', 'u')->where('u.item_id = :id')->setParameter('id', $id)
            ->executeQuery()->fetchOne();
        if (false !== $taken) {
            throw new RuntimeException("The root profile cannot be created: profile id $id belongs to someone else.");
        }

        $item = $this->item($id);
        if (null !== $item && ((int) $item['context_id'] !== self::SERVER_ID || 'user' !== $item['type'])) {
            throw new RuntimeException("The root profile cannot be created: item id $id is a {$item['type']} in context {$item['context_id']}.");
        }

        $this->restoreItem($id);

        $now = date('Y-m-d H:i:s');
        $this->connection->insert('user', [
            'item_id' => $id,
            'context_id' => self::SERVER_ID,
            'account_id' => $accountId,
            'creation_date' => $now,
            'modification_date' => $now,
            'user_id' => 'root',
            'status' => 3,
            'is_contact' => 1,
            'firstname' => 'CommSy',
            'lastname' => 'Administrator',
            'email' => '',
            'city' => '',
            'visible' => 1,
        ]);
    }

    /**
     * @return array{context_id: int|string|null, type: string}|null
     */
    private function item(int $itemId): ?array
    {
        $item = $this->connection->createQueryBuilder()
            ->select('i.context_id', 'i.type')
            ->from('items', 'i')
            ->where('i.item_id = :id')
            ->setParameter('id', $itemId)
            ->executeQuery()
            ->fetchAssociative();

        /** @var array{context_id: int|string|null, type: string}|false $item */
        return false === $item ? null : $item;
    }
}
