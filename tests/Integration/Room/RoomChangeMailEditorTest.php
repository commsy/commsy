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

namespace Tests\Integration\Room;

use App\Entity\Account;
use App\Entity\Portal;
use App\Entity\Room;
use App\Message\WorkspaceActivityStateTransitions;
use App\MessageHandler\WorkspaceActivityStateTransitionsHandler;
use App\Room\RoomStatus;
use App\Services\LegacyEnvironment;
use App\Utils\UserService;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Bundle\FrameworkBundle\Test\MailerAssertionsTrait;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Mime\Email;
use Tests\Factory\RoomFactory;
use Tests\Factory\RoomUserFactory;
use Tests\Story\AccountStory;
use Zenstruck\Foundry\Attribute\WithStory;

/**
 * The mails about a room change name the editor, if there is one.
 */
#[WithStory(AccountStory::class)]
final class RoomChangeMailEditorTest extends KernelTestCase
{
    use MailerAssertionsTrait;

    private const string EDITOR_LINE = '~(Bearbeiter|Editor):~';

    private Account $account;
    private Portal $portal;

    protected function setUp(): void
    {
        self::bootKernel();
        $container = self::getContainer();
        $container->get(RequestStack::class)->push(new Request());

        $this->account = AccountStory::get('account');
        $portal = $this->account->getPortal();
        self::assertInstanceOf(Portal::class, $portal);
        $portal->setClearInactiveRoomsFeatureEnabled(true);
        $container->get(EntityManagerInterface::class)->flush();
        $this->portal = $portal;

        $legacyEnvironment = $container->get(LegacyEnvironment::class)->getEnvironment();
        $legacyEnvironment->setCurrentPortalID($portal->getId());
        $legacyEnvironment->setCurrentContextID($portal->getId());
    }

    public function testALockForInactivityNamesNoEditor(): void
    {
        $room = $this->room();

        $handler = self::getContainer()->get(WorkspaceActivityStateTransitionsHandler::class);
        $handler(new WorkspaceActivityStateTransitions([$room->getItemId()]));

        foreach ($this->mailBodies() as $body) {
            self::assertDoesNotMatchRegularExpression(self::EDITOR_LINE, $body);
        }
    }

    public function testALockByAPersonNamesTheEditor(): void
    {
        $room = $this->room();
        $editor = self::getContainer()->get(UserService::class)->getPortalUser($this->account);
        $legacyEnvironment = self::getContainer()->get(LegacyEnvironment::class)->getEnvironment();
        $legacyEnvironment->setCurrentUserItem($editor);

        $legacyRoom = $legacyEnvironment->getRoomManager()->getItem($room->getItemId());
        $legacyRoom->lock();
        $legacyRoom->save();

        self::assertNotSame('', $editor->getFullName());
        foreach ($this->mailBodies() as $body) {
            self::assertMatchesRegularExpression(self::EDITOR_LINE, $body);
            self::assertStringContainsString(htmlspecialchars($editor->getFullName(), ENT_QUOTES), $body);
        }
    }

    /**
     * A project room with a moderator, due to be locked for inactivity.
     */
    private function room(): Room
    {
        $room = RoomFactory::new()->project()->create([
            'portal' => $this->portal,
            'contextId' => $this->portal->getId(),
            'status' => RoomStatus::OPEN->value,
            'lastlogin' => new DateTime('-400 days'),
            'activityState' => Room::ACTIVITY_ACTIVE_NOTIFIED,
            'activityStateUpdated' => new DateTime('-400 days'),
        ]);
        RoomUserFactory::new()->asModerator()->create(['account' => $this->account, 'room' => $room]);
        self::getContainer()->get('mailer.message_logger_listener')->reset();

        return $room;
    }

    /**
     * @return non-empty-list<string>
     */
    private function mailBodies(): array
    {
        $bodies = [];
        foreach (self::getMailerMessages() as $message) {
            if ($message instanceof Email) {
                $bodies[] = (string) $message->getHtmlBody();
            }
        }
        self::assertNotEmpty($bodies);

        return $bodies;
    }
}
