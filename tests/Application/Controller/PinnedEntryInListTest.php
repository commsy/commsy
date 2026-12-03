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
use App\Entity\Room;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Application\AbstractApplicationTestCase;
use Tests\Factory\DiscussionFactory;
use Tests\Factory\MaterialFactory;
use Tests\Factory\RoomFactory;
use Tests\Factory\RoomUserFactory;
use Tests\Story\AccountStory;
use Zenstruck\Foundry\Attribute\WithStory;

/**
 * A pinned entry is listed in its rubric like any other: the pinned box above
 * the list loads the same items earlier in the request and must not leave the
 * permission checks of the list with an incomplete entry.
 */
#[WithStory(AccountStory::class)]
class PinnedEntryInListTest extends AbstractApplicationTestCase
{
    private Account $member;
    private Room $room;
    private User $roomUser;

    public function setUp(): void
    {
        parent::setUp();

        $this->member = AccountStory::get('account');
        $portal = $this->member->getPortal();
        $this->room = RoomFactory::new()->project()->create(['contextId' => $portal->getId(), 'portal' => $portal]);
        $this->roomUser = RoomUserFactory::new()->asModerator()->create(['account' => $this->member, 'room' => $this->room]);
    }

    /**
     * @return iterable<string, array{0: string}>
     */
    public static function rubricProvider(): iterable
    {
        yield 'material' => ['material'];
        yield 'discussion' => ['discussion'];
    }

    #[DataProvider('rubricProvider')]
    public function testAPinnedEntryIsListedWithItsLinkAndActions(string $rubric): void
    {
        $itemId = $this->createPinnedEntry($rubric, 'Angeheftet');
        $this->loginAsUser($this->member->getPortal()->getId(), $this->member->getUsername(), $this->member->getPlainPassword());

        $roomId = $this->room->getItemId();
        $crawler = $this->client->request('GET', "/room/$roomId/$rubric");

        $this->assertResponseIsSuccessful();
        $article = $crawler->filter("#{$rubric}s-feed article")->reduce(
            static fn ($node): bool => str_contains($node->filter('h4.uk-comment-title')->text(), 'Angeheftet')
        );
        $this->assertCount(1, $article, 'the pinned entry is part of the list');
        $this->assertCount(1, $article->filter("h4.uk-comment-title a[href$=\"/$rubric/$itemId\"]"), 'it links to its detail page');
        $this->assertStringNotContainsString('Deaktivierter Eintrag', $article->text());
        $this->assertStringNotContainsString('Deactivated entry', $article->text());

        $actions = json_decode((string) $article->attr('data-allowed-actions'), true);
        $this->assertContains('activate', $actions, 'the moderator may edit it from the list');
    }

    private function createPinnedEntry(string $rubric, string $title): int
    {
        $owner = ['room' => $this->room, 'creator' => $this->roomUser, 'title' => $title];
        $itemId = match ($rubric) {
            'material' => MaterialFactory::createOne($owner)->getItemId(),
            'discussion' => DiscussionFactory::createOne($owner)->getItemId(),
        };

        static::getContainer()->get(EntityManagerInterface::class)->getConnection()
            ->update('items', ['pinned' => 1], ['item_id' => $itemId]);

        return $itemId;
    }
}
