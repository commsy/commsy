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

namespace Tests\Application\Controller;

use App\Entity\Account;
use App\Entity\Room;
use App\Entity\User;
use App\Services\LegacyEnvironment;
use App\Utils\CategoryService;
use App\Utils\LabelService;
use Doctrine\DBAL\Connection;
use Tests\Application\AbstractApplicationTestCase;
use Tests\Factory\AccountFactory;
use Tests\Factory\MaterialFactory;
use Tests\Factory\RoomUserFactory;
use Tests\Story\RoomWithMemberStory;
use Zenstruck\Foundry\Attribute\WithStory;

/**
 * Only a change to the category itself makes someone its modifier: a category
 * the saved structure leaves where it was, or one an entry is assigned to,
 * keeps its modifier and modification date.
 */
#[WithStory(RoomWithMemberStory::class)]
final class CategoryModifierTest extends AbstractApplicationTestCase
{
    private const string EARLIER = '2020-01-01 00:00:00';

    private Connection $connection;
    private Room $room;
    private User $member;
    private User $author;
    private int $first;
    private int $second;

    public function setUp(): void
    {
        parent::setUp();

        $this->connection = self::getContainer()->get(Connection::class);
        /** @var Account $account */
        $account = RoomWithMemberStory::get('account');
        $this->room = RoomWithMemberStory::get('room');
        $this->member = RoomWithMemberStory::get('roomUser');
        $this->connection->update('user', ['status' => 3], ['item_id' => $this->member->getItemId()]);
        $this->connection->update('room', ['extras' => serialize(['WITHTAGS' => 2])], ['item_id' => $this->room->getItemId()]);

        $portal = $account->getPortal();
        $this->author = RoomUserFactory::createOne([
            'account' => AccountFactory::createOne(['portal' => $portal, 'authSource' => $account->getAuthSource()]),
            'room' => $this->room,
            'status' => 3,
        ]);

        $this->first = $this->category('Erste');
        $this->second = $this->category('Zweite');
        $this->connection->executeStatement(
            'UPDATE tag SET modification_date = ? WHERE item_id IN (?, ?)',
            [self::EARLIER, $this->first, $this->second],
        );
        $this->connection->update('tag2tag', ['sorting_place' => 1], ['to_item_id' => $this->first]);
        $this->connection->update('tag2tag', ['sorting_place' => 2], ['to_item_id' => $this->second]);

        $this->loginAsUser((int) $portal?->getId(), $account->getUsername(), $account->getPlainPassword());
    }

    public function testSavingTheStructureChangesOnlyTheMovedCategory(): void
    {
        $crawler = $this->client->request('GET', "/room/{$this->room->getItemId()}/category/edit");
        $form = $crawler->selectButton('category_edit[update]')->form();
        $form['category_edit[structure]'] = json_encode([
            ['itemId' => $this->first, 'children' => [['itemId' => $this->second]]],
        ]);
        $this->client->submit($form);

        self::assertResponseRedirects();
        self::assertSame([$this->author->getItemId(), self::EARLIER], $this->modificationOf($this->first));
        self::assertSame($this->first, (int) $this->connection->fetchOne(
            'SELECT from_item_id FROM tag2tag WHERE to_item_id = ? AND deletion_date IS NULL',
            [$this->second],
        ));
        self::assertSame($this->member->getItemId(), $this->modificationOf($this->second)[0]);
    }

    public function testAssigningAnEntryLeavesTheCategoryUnchanged(): void
    {
        $entry = MaterialFactory::createOne(['room' => $this->room, 'creator' => $this->member]);
        $this->asCurrentUser($this->member);

        self::getContainer()->get(LabelService::class)->addCategoriesById([$this->first], [$entry->getItemId()], $this->room->getItemId());

        self::assertSame(1, (int) $this->connection->fetchOne(
            'SELECT COUNT(*) FROM link_items WHERE first_item_id = ? AND second_item_id = ? AND deletion_date IS NULL',
            [$entry->getItemId(), $this->first],
        ) + (int) $this->connection->fetchOne(
            'SELECT COUNT(*) FROM link_items WHERE first_item_id = ? AND second_item_id = ? AND deletion_date IS NULL',
            [$this->first, $entry->getItemId()],
        ));
        self::assertSame([$this->author->getItemId(), self::EARLIER], $this->modificationOf($this->first));
    }

    /**
     * @return array{0: int, 1: string} modifier id and modification date
     */
    private function modificationOf(int $categoryId): array
    {
        $row = $this->connection->fetchAssociative('SELECT modifier_id, modification_date FROM tag WHERE item_id = ?', [$categoryId]);

        return [(int) $row['modifier_id'], (string) $row['modification_date']];
    }

    private function category(string $title): int
    {
        $this->asCurrentUser($this->author);

        return (int) self::getContainer()->get(CategoryService::class)->addTag($title, $this->room->getItemId())->getItemID();
    }

    private function asCurrentUser(User $user): void
    {
        $environment = self::getContainer()->get(LegacyEnvironment::class)->getEnvironment();
        $environment->setCurrentPortalID((int) $this->room->getPortal()?->getId());
        $environment->setCurrentContextID($this->room->getItemId());
        $environment->setCurrentUserItem($environment->getUserManager()->getItem($user->getItemId()));
    }
}
