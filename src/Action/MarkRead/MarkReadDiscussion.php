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

namespace App\Action\MarkRead;

use App\Utils\ReaderService;
use cs_discussion_item;
use cs_item;

/**
 * Marks a discussion read with its annotations and its answers, as opening it does.
 */
class MarkReadDiscussion implements MarkReadInterface
{
    public function __construct(private readonly ReaderService $readerService)
    {
    }

    public function markRead(cs_item $item): void
    {
        $this->readerService->markItemsAndAnnotationsAsRead([$item]);

        if ($item instanceof cs_discussion_item) {
            $this->readerService->markItemsAndAnnotationsAsRead($item->getAllArticles()?->to_array() ?? [], false);
        }
    }
}
