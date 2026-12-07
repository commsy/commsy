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
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Tests\Application\AbstractApplicationTestCase;
use Tests\Factory\MaterialFactory;
use Tests\Story\RoomWithMemberStory;
use Zenstruck\Foundry\Attribute\WithStory;

/**
 * A file that does not exist, or no longer does, is not found; it is no
 * server error.
 */
#[WithStory(RoomWithMemberStory::class)]
final class FileNotFoundTest extends AbstractApplicationTestCase
{
    private Account $account;
    private Room $room;
    private User $roomUser;

    public function setUp(): void
    {
        parent::setUp();

        $this->account = RoomWithMemberStory::get('account');
        $this->room = RoomWithMemberStory::get('room');
        $this->roomUser = RoomWithMemberStory::get('roomUser');

        $this->loginAsUser((int) $this->account->getPortal()?->getId(), $this->account->getUsername(), $this->account->getPlainPassword());
    }

    public function testAnUnknownFileIsNotFound(): void
    {
        $this->client->request('GET', '/file/999999999/inline');

        self::assertResponseStatusCodeSame(404);
    }

    public function testADeletedFileIsNotFound(): void
    {
        $fileId = $this->upload();
        $this->client->request('GET', "/file/$fileId/attachment");
        self::assertResponseIsSuccessful();

        static::getContainer()->get(EntityManagerInterface::class)->getConnection()
            ->update('files', ['deleter_id' => $this->roomUser->getItemId(), 'deletion_date' => '2026-01-01 00:00:00'], ['files_id' => $fileId]);

        $this->client->request('GET', "/file/$fileId/attachment");
        self::assertResponseStatusCodeSame(404);
    }

    /**
     * Attaches a file to a new material; its id.
     */
    private function upload(): int
    {
        $material = MaterialFactory::createOne(['room' => $this->room, 'creator' => $this->roomUser])->getItemId();
        $path = (string) tempnam(sys_get_temp_dir(), 'commsy_test_');
        file_put_contents($path, 'text');

        $this->client->request('POST', "/room/{$this->room->getItemId()}/attach/$material", [], [
            'files' => [new UploadedFile(path: $path, originalName: 'notes.txt', mimeType: null, error: null, test: true)],
        ]);
        self::assertResponseIsSuccessful();

        return (int) array_key_first(json_decode((string) $this->client->getInternalResponse()->getContent(), true)['fileIds'] ?? []);
    }
}
