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

namespace App\Notification;

use App\Entity\Account;
use App\Enum\NotificationType;
use App\Repository\NotificationRepository;
use App\Utils\ItemService;
use App\Utils\ReaderService;
use App\Utils\UserService;
use cs_discussion_item;
use cs_item;
use cs_material_item;
use cs_todo_item;

/**
 * Marks the entries behind an account's unread content notifications read, as
 * opening each detail page would: the entry, its sections, steps or articles,
 * and its annotations. Notifications and the reader table are separate stores;
 * opening an entry updates both, so "mark all read" has to as well, or the
 * rubric lists keep flagging entries the activity list shows as read.
 */
final readonly class NotificationSourceItemReader
{
    public function __construct(
        private NotificationRepository $notificationRepository,
        private ItemService $itemService,
        private UserService $userService,
        private ReaderService $readerService,
    ) {
    }

    /**
     * @param int|null $contextId limits to one room; null covers all of the account's rooms
     */
    public function markSourceItemsRead(Account $account, ?int $contextId = null): void
    {
        /** @var array<int, cs_item[]> $byRoom */
        $byRoom = [];
        foreach ($this->notificationRepository->findUnreadSourceItemIds($account, $contextId, NotificationType::contentTypes()) as $itemId) {
            $item = $this->itemService->getTypedItem($itemId);
            if ($item === null || $item->isDeleted()) {
                continue;
            }
            $byRoom[(int) $item->getContextID()][] = $item;
        }

        foreach ($byRoom as $roomId => $items) {
            // Read state is kept per room membership; without one there is nothing to mark.
            $user = $this->userService->getUserInContext($account, $roomId);
            if ($user === null) {
                continue;
            }

            $readable = [];
            foreach ($items as $item) {
                array_push($readable, $item, ...$this->subItems($item), ...$item->getAnnotationList()->to_array());
            }

            $this->readerService->markItemsWithVersionsAsRead(
                $readable,
                array_map(static fn (cs_item $entry): int => (int) $entry->getVersionID(), $readable),
                [$user->getItemID()],
            );
        }
    }

    /**
     * The parts a detail page marks along with the entry.
     *
     * @return cs_item[]
     */
    private function subItems(cs_item $item): array
    {
        $list = match (true) {
            $item instanceof cs_material_item => $item->getSectionList(),
            $item instanceof cs_todo_item => $item->getStepItemList(),
            $item instanceof cs_discussion_item => $item->getAllArticles(),
            default => null,
        };

        return $list?->to_array() ?? [];
    }
}
