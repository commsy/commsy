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
use Doctrine\DBAL\Connection;
use Tests\Application\AbstractApplicationTestCase;
use Tests\Factory\AccountFactory;
use Tests\Factory\RoomUserFactory;
use Tests\Story\RoomWithMemberStory;
use Zenstruck\Foundry\Attribute\WithStory;

/**
 * A category whose creator no longer exists can still be moved, renamed and
 * merged; whoever changes it becomes its modifier.
 */
#[WithStory(RoomWithMemberStory::class)]
final class CategoryOfRemovedUserTest extends AbstractApplicationTestCase
{
    private Connection $connection;
    private Room $room;
    private User $member;
    private int $parent;
    private int $orphan;
    private int $orphanChild;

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
        $formerMember = RoomUserFactory::createOne([
            'account' => AccountFactory::createOne(['portal' => $portal, 'authSource' => $account->getAuthSource()]),
            'room' => $this->room,
            'status' => 3,
        ]);

        $this->parent = $this->category($this->member, 'Oberkategorie');
        $this->orphan = $this->category($formerMember, 'Kategorie einer gelöschten Kennung');
        $this->orphanChild = $this->category($formerMember, 'Unterkategorie', $this->orphan);
        $this->connection->delete('user', ['item_id' => $formerMember->getItemId()]);

        $this->loginAsUser((int) $portal?->getId(), $account->getUsername(), $account->getPlainPassword());
    }

    public function testItMovesUnderAnotherCategory(): void
    {
        $crawler = $this->client->request('GET', $this->editPath());
        $form = $crawler->selectButton('category_edit[update]')->form();
        $form['category_edit[structure]'] = json_encode([
            ['itemId' => $this->parent, 'children' => [['itemId' => $this->orphan]]],
        ]);
        $this->client->submit($form);

        self::assertResponseRedirects();
        self::assertSame([$this->parent], $this->parentsOf($this->orphan));
        self::assertSame($this->member->getItemId(), $this->modifierOf($this->orphan));
    }

    public function testItIsRenamed(): void
    {
        $crawler = $this->client->request('GET', $this->editPath($this->orphan));
        $form = $crawler->selectButton('category_new[update]')->form();
        $form['category_new[title]'] = 'Umbenannt';
        $this->client->submit($form);

        self::assertResponseRedirects();
        self::assertSame('Umbenannt', $this->connection->fetchOne('SELECT title FROM tag WHERE item_id = ?', [$this->orphan]));
        self::assertSame($this->member->getItemId(), $this->modifierOf($this->orphan));
    }

    public function testItsChildMovesUnderAMergedCategory(): void
    {
        $this->asCurrentUser($this->member);
        // in-process only: the tree cached the children before the child existed
        self::getContainer()->get(LegacyEnvironment::class)->getEnvironment()->getTag2TagManager()->resetCachedChildrenIdArray();

        self::getContainer()->get(CategoryService::class)->combineTags($this->orphan, $this->parent, $this->room->getItemId());

        self::assertSame($this->member->getItemId(), $this->modifierOf($this->orphanChild));
    }

    private function editPath(?int $categoryId = null): string
    {
        return "/room/{$this->room->getItemId()}/category/edit".(null !== $categoryId ? "/{$categoryId}" : '');
    }

    /**
     * @return list<int> the live parents of the category in the tree
     */
    private function parentsOf(int $categoryId): array
    {
        return array_map(intval(...), $this->connection->fetchFirstColumn(
            'SELECT from_item_id FROM tag2tag WHERE to_item_id = ? AND deletion_date IS NULL ORDER BY from_item_id',
            [$categoryId],
        ));
    }

    private function modifierOf(int $categoryId): int
    {
        return (int) $this->connection->fetchOne('SELECT modifier_id FROM tag WHERE item_id = ?', [$categoryId]);
    }

    private function category(User $creator, string $title, ?int $parent = null): int
    {
        $this->asCurrentUser($creator);

        return (int) self::getContainer()->get(CategoryService::class)->addTag($title, $this->room->getItemId(), $parent)->getItemID();
    }

    private function asCurrentUser(User $user): void
    {
        $environment = self::getContainer()->get(LegacyEnvironment::class)->getEnvironment();
        $environment->setCurrentPortalID((int) $this->room->getPortal()?->getId());
        $environment->setCurrentContextID($this->room->getItemId());
        $environment->setCurrentUserItem($environment->getUserManager()->getItem($user->getItemId()));
    }
}
