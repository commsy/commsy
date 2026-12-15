<?php

/*
 * This file is part of CommSy.
 *
 * (c) Matthias Finck, Dirk Fust, Oliver Hankel, Iver Jackewitz, Michael Janneck,
 * Martti Jeenicke, Detlev Krause, Irina L. Marinescu, Timo Nolte, Bernd Pape,
 * Edouard Simon, Monique Strauss, Jose Mauel Gonzalez Vazquez, Johannes Schultze
 */

namespace Tests\Application;

use App\Entity\Account;
use App\Entity\Portal;
use App\Repository\RoomRepository;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Story\AccountStory;
use Zenstruck\Foundry\Attribute\WithStory;

/**
 * "May create rooms" is set on the portal profile of an account; the dashboard
 * and the list of all rooms are opened in its private room.
 */
#[WithStory(AccountStory::class)]
class RoomCreationRightTest extends AbstractApplicationTestCase
{
    #[DataProvider('choices')]
    public function testTheChoiceOfTheAccountDecidesWhetherItIsOfferedToCreateARoom(
        bool $authSourceAllows,
        ?string $choice,
        bool $offered
    ): void {
        /** @var Account $account */
        $account = AccountStory::get('account');
        $portalId = $account->getPortal()->getId();
        $username = $account->getUsername();
        $password = $account->getPlainPassword();
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $account->getAuthSource()->setCreateRoom($authSourceAllows);
        $entityManager->find(Portal::class, $portalId)->setProjectRoomCreationStatus('portal');
        $entityManager->flush();

        // the private room exists before the right is changed
        $this->loginAsUser($portalId, $username, $password);
        $this->client->request('GET', "/helper/portal/{$portalId}/enter");
        $privateRoomId = self::getContainer()->get(RoomRepository::class)
            ->findOnePrivateByPortalIdAndAccount($portalId, $account)->getItemId();

        if (null !== $choice) {
            $portalProfileId = (int) $entityManager->getConnection()->fetchOne(
                'SELECT item_id FROM user WHERE context_id = ? AND user_id = ?',
                [$portalId, $username]
            );
            $this->client->request('GET', '/logout');
            $this->loginAsRoot();
            $this->client->request('GET', "/portal/{$portalId}/settings/accountindex/detail/{$portalProfileId}/edit");
            $this->client->submitForm('account_index_detail_edit_save', [
                'account_index_detail_edit[mayCreateContext]' => $choice,
            ]);
            $this->assertResponseIsSuccessful();
            $this->client->request('GET', '/logout');
            $this->loginAsUser($portalId, $username, $password);
        }

        $link = "a[href\$=\"/room/{$privateRoomId}/all/create\"]";
        $dashboard = $this->client->request('GET', "/dashboard/{$privateRoomId}");
        $this->assertResponseIsSuccessful();
        $list = $this->client->request('GET', "/room/{$privateRoomId}/all");
        $this->assertResponseIsSuccessful();

        $this->assertSame(
            ['dashboard' => $offered, 'list of all rooms' => $offered],
            ['dashboard' => $dashboard->filter($link)->count() > 0, 'list of all rooms' => $list->filter($link)->count() > 0]
        );

        $this->client->request('GET', "/room/{$privateRoomId}/all/create");
        $this->assertSame($offered, $this->client->getResponse()->isSuccessful());
    }

    public static function choices(): iterable
    {
        yield 'no choice, auth source allows' => [true, null, true];
        yield 'no choice, auth source denies' => [false, null, false];
        yield 'yes, auth source denies' => [false, '1', true];
        yield 'no, auth source allows' => [true, '-1', false];
    }
}
