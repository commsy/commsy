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

namespace Tests\Integration\Database;

use App\Database\RootProfileRepair;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use RuntimeException;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Root has one live profile in the server context, linked to the root
 * account; the repair restores a deleted one and creates a missing one.
 */
final class RootProfileRepairTest extends KernelTestCase
{
    private Connection $connection;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->connection = self::getContainer()->get(EntityManagerInterface::class)->getConnection();
    }

    public function testAPresentProfileStays(): void
    {
        $before = $this->profile();

        self::assertSame('Root profile 98 is present.', $this->repair());
        self::assertSame($before, $this->profile());
    }

    public function testADeletedProfileIsRestoredWithItsId(): void
    {
        $this->connection->update('user', ['deletion_date' => '2026-12-02 16:15:32', 'deleter_id' => 0, 'account_id' => null], ['item_id' => 98]);
        $this->connection->update('items', ['deletion_date' => '2026-12-02 16:15:32', 'deleter_id' => 0], ['item_id' => 98]);

        self::assertSame('Root profile 98 restored.', $this->repair());

        $profile = $this->profile();
        self::assertNull($profile['deletion_date']);
        self::assertSame($this->rootAccountId(), (int) $profile['account_id']);
        self::assertSame(['deletion_date' => null, 'type' => 'user'], $this->item(98));
    }

    public function testAMissingProfileIsCreatedWithTheInstallationsId(): void
    {
        $this->removeProfile();

        self::assertSame('Root profile 98 created.', $this->repair());

        $profile = $this->profile();
        self::assertSame(99, (int) $profile['context_id']);
        self::assertSame(3, (int) $profile['status']);
        self::assertSame($this->rootAccountId(), (int) $profile['account_id']);
        self::assertSame(['deletion_date' => null, 'type' => 'user'], $this->item(98));
    }

    public function testTheIdTakenBySomethingElseStopsTheRepair(): void
    {
        $this->removeProfile();
        $this->connection->insert('items', ['item_id' => 98, 'context_id' => 99, 'type' => 'material']);

        $this->expectException(RuntimeException::class);
        $this->repair();
    }

    private function repair(): string
    {
        return new RootProfileRepair($this->connection)->repair();
    }

    private function removeProfile(): void
    {
        $this->connection->delete('user', ['item_id' => 98]);
        $this->connection->delete('items', ['item_id' => 98]);
    }

    /**
     * @return array<string, mixed>
     */
    private function profile(): array
    {
        $profile = $this->connection->fetchAssociative("SELECT * FROM user WHERE user_id = 'root' AND context_id = 99");
        self::assertNotFalse($profile, 'the root profile exists');

        return $profile;
    }

    /**
     * @return array<string, mixed>|false
     */
    private function item(int $itemId): array|false
    {
        return $this->connection->fetchAssociative('SELECT deletion_date, type FROM items WHERE item_id = ?', [$itemId]);
    }

    private function rootAccountId(): int
    {
        return (int) $this->connection->fetchOne("SELECT id FROM accounts WHERE username = 'root' AND portal_id IS NULL");
    }
}
