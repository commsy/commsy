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

namespace App\Controller;

use App\Services\LegacyEnvironment;
use App\Utils\GroupService;
use App\Utils\ItemService;
use App\Utils\LabelService;
use App\Utils\RoomService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ITEM_ENTER', subject: 'roomId')]
class LinkController extends AbstractController
{
    #[Route(path: '/room/{roomId}/link/{itemId}/{rubric}')]
    #[IsGranted('ITEM_SEE', subject: 'itemId')]
    public function show(
        GroupService $groupService,
        ItemService $itemService,
        LabelService $labelService,
        RoomService $roomService,
        LegacyEnvironment $legacyEnvironment,
        int $roomId,
        int $itemId
    ): Response {
        $item = $itemService->getItem($itemId);

        $linkedItems = [];
        if ('label' == $item->getItemType()) {
            $tempLabel = $labelService->getLabel($item->getItemId());
            if ('group' == $tempLabel->getLabelType()) {
                $group = $groupService->getGroup($tempLabel->getItemID());
                $membersList = $group->getMemberItemList();
                $linkedItems = $membersList->to_array();
            }
        }
        $ids = $item->getAllLinkeditemIDArray();
        foreach ($ids as $id) {
            $linkedItems[] = $itemService->getItem($id);
        }

        usort($linkedItems, fn ($firstItem, $secondItem) => $secondItem->getModificationDate() <=> $firstItem->getModificationDate());

        $environment = $legacyEnvironment->getEnvironment();
        $linkedFullItems = [];
        foreach ($linkedItems as $linkedItem) {
            $manager = $environment->getManager($linkedItem->getItemType());
            $item = $manager->getItem($linkedItem->getItemId());
            if ('user' == $item->getItemType()) {
                $item->setTitle($item->getFullName());
            }
            $linkedFullItems[] = $item;
        }

        $linkedFullItemsSortedByRubric = [];
        foreach ($linkedFullItems as $linkedFullItem) {
            $linkedFullItemsSortedByRubric[$linkedFullItem->getItemType()][] = $linkedFullItem;
        }

        $rubrics = $roomService->getRubricInformation($roomId);

        $returnArray = [];
        foreach ($rubrics as $rubric) {
            if (isset($linkedFullItemsSortedByRubric[$rubric])) {
                $returnArray[$rubric] = $linkedFullItemsSortedByRubric[$rubric];
            }
        }

        return $this->render('link/show.html.twig', ['linkedItemsByRubric' => $returnArray]);
    }

    #[Route(path: '/room/{roomId}/material/link/{itemId}')]
    #[IsGranted('ITEM_SEE', subject: 'itemId')]
    public function showDetail(
        GroupService $groupService,
        ItemService $itemService,
        LabelService $labelService,
        RoomService $roomService,
        LegacyEnvironment $legacyEnvironment,
        int $roomId,
        int $itemId
    ): Response {
        $item = $itemService->getItem($itemId);

        $linkedItems = [];
        if ('label' == $item->getItemType()) {
            $tempLabel = $labelService->getLabel($item->getItemId());
            if ('group' == $tempLabel->getLabelType()) {
                $group = $groupService->getGroup($tempLabel->getItemID());
                $membersList = $group->getMemberItemList();
                $linkedItems = $membersList->to_array();
            }
        }
        $ids = $item->getAllLinkeditemIDArray();
        foreach ($ids as $id) {
            $linkedItems[] = $itemService->getItem($id);
        }

        usort($linkedItems, fn ($firstItem, $secondItem) => $secondItem->getModificationDate() <=> $firstItem->getModificationDate());

        $environment = $legacyEnvironment->getEnvironment();
        $linkedFullItems = [];
        foreach ($linkedItems as $linkedItem) {
            $manager = $environment->getManager($linkedItem->getItemType());
            $item = $manager->getItem($linkedItem->getItemId());
            if ('user' == $item->getItemType()) {
                $item->setTitle($item->getFullName());
            }
            $linkedFullItems[] = $item;
        }

        $linkedFullItemsSortedByRubric = [];
        foreach ($linkedFullItems as $linkedFullItem) {
            $linkedFullItemsSortedByRubric[$linkedFullItem->getItemType()][] = $linkedFullItem;
        }

        $rubrics = $roomService->getRubricInformation($roomId);

        $returnArray = [];
        foreach ($rubrics as $rubric) {
            if (isset($linkedFullItemsSortedByRubric[$rubric])) {
                $returnArray[$rubric] = $linkedFullItemsSortedByRubric[$rubric];
            }
        }

        return $this->render('link/show_detail.html.twig', ['linkedItemsByRubric' => $returnArray]);
    }

    #[Route(path: '/room/{roomId}/material/link/{itemId}')]
    #[IsGranted('ITEM_SEE', subject: 'itemId')]
    public function showDetailPrint(
        GroupService $groupService,
        ItemService $itemService,
        LabelService $labelService,
        RoomService $roomService,
        LegacyEnvironment $legacyEnvironment,
        int $roomId,
        int $itemId
    ): Response {
        $item = $itemService->getItem($itemId);

        $linkedItems = [];
        if ('label' == $item->getItemType()) {
            $tempLabel = $labelService->getLabel($item->getItemId());
            if ('group' == $tempLabel->getLabelType()) {
                $group = $groupService->getGroup($tempLabel->getItemID());
                $membersList = $group->getMemberItemList();
                $linkedItems = $membersList->to_array();
            }
        }
        $ids = $item->getAllLinkeditemIDArray();
        foreach ($ids as $id) {
            $linkedItems[] = $itemService->getItem($id);
        }

        usort($linkedItems, fn ($firstItem, $secondItem) => $secondItem->getModificationDate() <=> $firstItem->getModificationDate());

        $environment = $legacyEnvironment->getEnvironment();
        $linkedFullItems = [];
        foreach ($linkedItems as $linkedItem) {
            $manager = $environment->getManager($linkedItem->getItemType());
            $item = $manager->getItem($linkedItem->getItemId());
            if ('user' == $item->getItemType()) {
                $item->setTitle($item->getFullName());
            }
            $linkedFullItems[] = $item;
        }

        $linkedFullItemsSortedByRubric = [];
        foreach ($linkedFullItems as $linkedFullItem) {
            $linkedFullItemsSortedByRubric[$linkedFullItem->getItemType()][] = $linkedFullItem;
        }

        $rubrics = $roomService->getRubricInformation($roomId);

        $returnArray = [];
        foreach ($rubrics as $rubric) {
            if (isset($linkedFullItemsSortedByRubric[$rubric])) {
                $returnArray[$rubric] = $linkedFullItemsSortedByRubric[$rubric];
            }
        }

        return $this->render('link/show_detail_print.html.twig', ['linkedItemsByRubric' => $returnArray]);
    }

    #[Route(path: '/room/{roomId}/material/link/{itemId}')]
    #[IsGranted('ITEM_SEE', subject: 'itemId')]
    public function showDetailShort(
        ItemService $itemService,
        RoomService $roomService,
        LegacyEnvironment $legacyEnvironment,
        int $roomId,
        int $itemId
    ): Response {
        $item = $itemService->getItem($itemId);

        $linkedItems = [];
        $ids = $item->getAllLinkeditemIDArray();
        foreach ($ids as $id) {
            $linkedItems[] = $itemService->getItem($id);
        }

        usort($linkedItems, fn ($firstItem, $secondItem) => $secondItem->getModificationDate() <=> $firstItem->getModificationDate());

        $environment = $legacyEnvironment->getEnvironment();
        $linkedFullItems = [];
        foreach ($linkedItems as $linkedItem) {
            $manager = $environment->getManager($linkedItem->getItemType());
            $item = $manager->getItem($linkedItem->getItemId());
            if ('user' == $item->getItemType()) {
                $item->setTitle($item->getFullName());
            }
            $linkedFullItems[] = $item;
        }

        $linkedFullItemsSortedByRubric = [];
        foreach ($linkedFullItems as $linkedFullItem) {
            $linkedFullItemsSortedByRubric[$linkedFullItem->getItemType()][] = $linkedFullItem;
        }

        $rubrics = $roomService->getRubricInformation($roomId);

        $returnArray = [];
        foreach ($rubrics as $rubric) {
            if (isset($linkedFullItemsSortedByRubric[$rubric])) {
                $returnArray[$rubric] = $linkedFullItemsSortedByRubric[$rubric];
            }
        }

        return $this->render('link/show_detail_short.html.twig', ['linkedItemsByRubric' => $returnArray]);
    }

    #[Route(path: '/room/{roomId}/material/link/{itemId}')]
    #[IsGranted('ITEM_SEE', subject: 'itemId')]
    public function showDetailLong(
        ItemService $itemService,
        RoomService $roomService,
        LegacyEnvironment $legacyEnvironment,
        int $roomId,
        int $itemId): Response
    {
        $item = $itemService->getItem($itemId);

        $linkedItems = [];
        $ids = $item->getAllLinkedItemIDArray();
        foreach ($ids as $id) {
            $linkedItems[] = $itemService->getItem($id);
        }

        usort($linkedItems, fn ($firstItem, $secondItem) => $secondItem->getModificationDate() <=> $firstItem->getModificationDate());

        $environment = $legacyEnvironment->getEnvironment();
        $linkedFullItems = [];
        foreach ($linkedItems as $linkedItem) {
            $manager = $environment->getManager($linkedItem->getItemType());
            $item = $manager->getItem($linkedItem->getItemId());
            if ('user' == $item->getItemType()) {
                $item->setTitle($item->getFullName());
            }
            $linkedFullItems[] = $item;
        }

        $linkedFullItemsSortedByRubric = [];
        foreach ($linkedFullItems as $linkedFullItem) {
            $linkedFullItemsSortedByRubric[$linkedFullItem->getItemType()][] = $linkedFullItem;
        }

        $rubrics = $roomService->getRubricInformation($roomId);

        $returnArray = [];
        foreach ($rubrics as $rubric) {
            if (isset($linkedFullItemsSortedByRubric[$rubric])) {
                $returnArray[$rubric] = $linkedFullItemsSortedByRubric[$rubric];
            }
        }

        return $this->render('link/show_detail_long.html.twig', ['linkedItemsByRubric' => $returnArray]);
    }

    #[Route(path: '/room/{roomId}/material/link/{itemId}')]
    #[IsGranted('ITEM_SEE', subject: 'itemId')]
    public function showDetailLongToggle(
        ItemService $itemService,
        RoomService $roomService,
        LegacyEnvironment $legacyEnvironment,
        int $roomId,
        int $itemId
    ): Response {
        $item = $itemService->getItem($itemId);

        $linkedItems = [];
        $ids = $item->getAllLinkedItemIDArray();
        foreach ($ids as $id) {
            $linkedItems[] = $itemService->getItem($id);
        }

        usort($linkedItems, fn ($firstItem, $secondItem) => $secondItem->getModificationDate() <=> $firstItem->getModificationDate());

        $environment = $legacyEnvironment->getEnvironment();
        $linkedFullItems = [];
        foreach ($linkedItems as $linkedItem) {
            $manager = $environment->getManager($linkedItem->getItemType());
            $item = $manager->getItem($linkedItem->getItemId());
            if ('user' == $item->getItemType()) {
                $item->setTitle($item->getFullName());
            }
            $linkedFullItems[] = $item;
        }

        $linkedFullItemsSortedByRubric = [];
        foreach ($linkedFullItems as $linkedFullItem) {
            $linkedFullItemsSortedByRubric[$linkedFullItem->getItemType()][] = $linkedFullItem;
        }

        $rubrics = $roomService->getRubricInformation($roomId);

        $returnArray = [];
        foreach ($rubrics as $rubric) {
            if (isset($linkedFullItemsSortedByRubric[$rubric])) {
                $returnArray[$rubric] = $linkedFullItemsSortedByRubric[$rubric];
            }
        }

        return $this->render('link/show_detail_long_toggle.html.twig', ['linkedItemsByRubric' => $returnArray]);
    }
}
