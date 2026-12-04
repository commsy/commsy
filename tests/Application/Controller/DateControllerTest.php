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
use Doctrine\DBAL\Connection;
use Tests\Application\AbstractApplicationTestCase;
use Tests\Story\AccountStory;
use Zenstruck\Foundry\Attribute\WithStory;

#[WithStory(AccountStory::class)]
class DateControllerTest extends AbstractApplicationTestCase
{
    private Account $account;
    private int $roomId;

    public function setUp(): void
    {
        parent::setUp();

        $this->account = AccountStory::get('account');
        $this->loginAsUser($this->account->getContextId(), $this->account->getUsername(), $this->account->getPlainPassword());
        $this->roomId = $this->createRoom($this->account->getContextId(), 'Testportal');
    }

    public function testCreate(): void
    {
        $this->client->request('GET', "/room/$this->roomId/date/create/now");
        $this->client->followRedirect();
        $this->assertResponseIsSuccessful();
    }

    public function testDetail(): void
    {
        $this->client->request('GET', "/room/$this->roomId/date/create/now");
        $this->assertResponseRedirects();

        $this->client->followRedirect();
        $this->assertResponseIsSuccessful();

        $itemId = (int) $this->client->getRequest()->attributes->get('itemId');

        $this->client->request('GET', "/room/$this->roomId/date/$itemId");
        $this->assertResponseIsSuccessful();

        // Forbidden
        $this->logout();
        $this->client->request('GET', "/room/$this->roomId/date/$itemId");
        $this->assertResponseRedirects("/login/{$this->account->getContextId()}");
    }

    public function testEdit(): void
    {
        $this->client->request('GET', "/room/$this->roomId/date/create/now");
        $this->assertResponseRedirects();

        $this->client->followRedirect();
        $this->assertResponseIsSuccessful();

        $itemId = (int) $this->client->getRequest()->attributes->get('itemId');

        $this->client->request('GET', "/room/$this->roomId/date/$itemId/edit");
        $this->assertResponseIsSuccessful();
    }

    public function testFeed(): void
    {
        $this->client->request('GET', "/room/$this->roomId/date/feed");
        $this->assertResponseIsSuccessful();
    }

    public function testList(): void
    {
        $this->client->request('GET', "/room/$this->roomId/date");
        $this->assertResponseIsSuccessful();
    }

    public function testEditSubmitUpdatesTitle(): void
    {
        [$itemId, $crawler] = $this->createDateAndOpenEdit();

        $form = $crawler->selectButton('date[save]')->form();
        $form['date[title]'] = 'frischer-termin';
        $this->client->submit($form);

        $this->assertResponseRedirects();
        $crawler = $this->client->followRedirect();
        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('frischer-termin', $crawler->html());
        $this->assertGreaterThan(0, $itemId);
    }

    public function testEditSubmitWithBlankTitleShowsError(): void
    {
        [$itemId, $crawler] = $this->createDateAndOpenEdit();

        $form = $crawler->selectButton('date[save]')->form();
        $form['date[title]'] = '';
        $this->client->submit($form);

        $this->assertResponseStatusCodeSame(422);
        $this->assertGreaterThan(0, $itemId);
    }

    /**
     * A date may name its days without times: it is saved with empty times
     * and its form shows them empty again.
     */
    public function testADateWithoutTimesIsSavedAndShownWithoutTimes(): void
    {
        [$itemId, $crawler] = $this->createDateAndOpenEdit();

        $form = $crawler->selectButton('date[save]')->form();
        $form['date[title]'] = 'ohne-uhrzeit';
        $startDay = $form->get('date[start][date]')->getValue();
        self::assertIsString($startDay);
        $form['date[end][date]'] = $startDay;
        $form['date[start][time]'] = '';
        $form['date[end][time]'] = '';
        $this->client->submit($form);

        $this->assertResponseRedirects();
        $row = self::getContainer()->get(Connection::class)
            ->fetchAssociative('SELECT start_time, end_time, start_day, end_day, datetime_start, datetime_end FROM dates WHERE item_id = ?', [$itemId]);
        self::assertSame('', (string) $row['start_time']);
        self::assertSame('', (string) $row['end_time']);
        self::assertSame($row['start_day'].' 00:00:00', $row['datetime_start']);
        self::assertSame($row['end_day'].' 00:00:00', $row['datetime_end']);

        $crawler = $this->client->request('GET', "/room/$this->roomId/date/$itemId/edit");
        $form = $crawler->selectButton('date[save]')->form();
        self::assertSame('', $form['date[start][time]']->getValue());
        self::assertSame('', $form['date[end][time]']->getValue());
    }

    /**
     * @return array{0: int, 1: \Symfony\Component\DomCrawler\Crawler}
     */
    private function createDateAndOpenEdit(): array
    {
        $this->client->request('GET', "/room/$this->roomId/date/create/now");
        $this->assertResponseRedirects();
        $this->client->followRedirect();
        $this->assertResponseIsSuccessful();
        $itemId = (int) $this->client->getRequest()->attributes->get('itemId');

        $crawler = $this->client->request('GET', "/room/$this->roomId/date/$itemId/edit");
        $this->assertResponseIsSuccessful();

        return [$itemId, $crawler];
    }
}
