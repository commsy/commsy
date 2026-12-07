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

namespace App\EventSubscriber;

use App\Enum\EntryAction;
use App\Event\CommsyEditEvent;
use App\Event\DiscussionAnsweredEvent;
use App\Event\ItemAnnotatedEvent;
use App\Event\ItemDeletedEvent;
use App\Event\ItemPublishedEvent;
use App\Message\NotifyNewEntryMessage;
use App\Notification\NotificationPayloadFactory;
use App\Repository\NotificationRepository;
use App\Rubric\Label\LabelType;
use App\Rubric\RubricType;
use cs_item;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Messenger\MessageBusInterface;

use function Symfony\Component\Clock\now;

/**
 * Bridges item lifecycle events into the activity-notifications feature, mirroring
 * what the room/dashboard feed surfaces:
 *  - publishing (undrafting) a top-level entry is a "created" event;
 *  - saving an already-published top-level entry is an "edited" event — each
 *    edit is logged as its own notification;
 *  - deleting an item drops its notifications.
 *
 * Create vs edit hinges on the draft flag. The create flow saves while the entry
 * is still a draft (CommsyEditEvent::SAVE, skipped here) and only becomes
 * notification-worthy at publish time (ItemPublishedEvent); a SAVE on a
 * non-draft entry is therefore a genuine edit. First-publish never double-fires
 * because the undraft step emits ItemPublishedEvent, not SAVE. Only top-level
 * content rubrics notify; sub-items (discussion article, step, section, …) are
 * intentionally absent. Purely additive — it reads existing events and never
 * touches a legacy write path.
 */
final readonly class NotificationEventSubscriber implements EventSubscriberInterface
{
    /**
     * Top-level rubrics that produce an activity notification — the same set the
     * room/dashboard feed surfaces (groups and topics included), minus user. The
     * set spans two enums because groups and topics are label types. Sub-items
     * (discussion article, step, section, …) are absent here on purpose: their
     * controllers dispatch the SAVE event for the parent entry, so editing a
     * sub-item notifies about the entry it belongs to. A new post in a
     * discussion notifies about the discussion via DiscussionAnsweredEvent.
     */
    private const NOTIFIABLE_TYPES = [
        RubricType::Announcement->value,
        RubricType::Material->value,
        RubricType::Date->value,
        RubricType::Discussion->value,
        RubricType::Todo->value,
        LabelType::Group->value,
        LabelType::Topic->value,
    ];

    public function __construct(
        private MessageBusInterface $messageBus,
        private NotificationRepository $notificationRepository,
        private NotificationPayloadFactory $payloadFactory,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            ItemPublishedEvent::NAME => 'onPublished',
            CommsyEditEvent::SAVE => 'onSaved',
            ItemAnnotatedEvent::NAME => 'onAnnotated',
            DiscussionAnsweredEvent::NAME => 'onAnswered',
            ItemDeletedEvent::NAME => 'onItemDeleted',
        ];
    }

    public function onPublished(ItemPublishedEvent $event): void
    {
        $this->dispatchFor($event->getItem(), EntryAction::Created);
    }

    public function onSaved(CommsyEditEvent $event): void
    {
        $item = $event->getItem();

        // A draft save belongs to the create flow (it notifies via
        // ItemPublishedEvent); only saving an already-published entry is an edit.
        if ($item->isDraft()) {
            return;
        }

        $this->dispatchFor($item, EntryAction::Edited);
    }

    public function onAnnotated(ItemAnnotatedEvent $event): void
    {
        $parent = $event->getItem();

        if (!in_array($parent->getItemType(), self::NOTIFIABLE_TYPES, true)) {
            return;
        }

        $this->dispatchContribution($parent, $event->getAnnotation(), EntryAction::Annotated);
    }

    /**
     * A new post in a discussion is activity of the discussion, attributed to
     * the post's author.
     */
    public function onAnswered(DiscussionAnsweredEvent $event): void
    {
        // a discussion still in draft has no activity yet
        if ($event->getDiscussion()->isDraft()) {
            return;
        }

        $this->dispatchContribution($event->getDiscussion(), $event->getArticle(), EntryAction::Answered);
    }

    public function onItemDeleted(ItemDeletedEvent $event): void
    {
        $this->notificationRepository->removeForSourceItem($event->getItem()->getItemID());
    }

    /**
     * Signals an entry that got a contribution (annotation, post); the
     * contribution's author is the actor: notified too, but pre-read.
     */
    private function dispatchContribution(cs_item $parent, cs_item $contribution, EntryAction $action): void
    {
        $this->messageBus->dispatch(new NotifyNewEntryMessage(
            $parent->getItemID(),
            $parent->getContextID(),
            $parent->getItemType(),
            $parent->getTitle(),
            $parent->getCreatorID(),
            $contribution->getCreatorID(),
            $contribution->getCreatorItem()?->getFullName(),
            (bool) $parent->isNotActivated(),
            $action,
            $this->occurredAt($contribution),
            $this->payloadFactory->fromItem($parent)->toArray(),
        ));
    }

    private function dispatchFor(cs_item $item, EntryAction $action): void
    {
        if (!in_array($item->getItemType(), self::NOTIFIABLE_TYPES, true)) {
            return;
        }

        $this->messageBus->dispatch($this->signalFor($item, $action));
    }

    private function signalFor(cs_item $item, EntryAction $action): NotifyNewEntryMessage
    {
        // The actor is whoever caused this event — the creator on a create, the
        // modificator on an edit. Their own row is stored already read.
        $actorUserItemId = $action === EntryAction::Edited
            ? (int) ($item->getModificatorItem()?->getItemID() ?? $item->getCreatorID())
            : (int) $item->getCreatorID();

        return new NotifyNewEntryMessage(
            $item->getItemID(),
            $item->getContextID(),
            $item->getItemType(),
            $item->getTitle(),
            $item->getCreatorID(),
            $actorUserItemId,
            $item->getModificatorItem()?->getFullName(),
            (bool) $item->isNotActivated(),
            $action,
            $this->occurredAt($item),
            $this->payloadFactory->fromItem($item)->toArray(),
        );
    }

    private function occurredAt(cs_item $item): \DateTimeImmutable
    {
        $parsed = \DateTimeImmutable::createFromFormat('Y-m-d H:i:s', (string) $item->getModificationDate());

        return $parsed instanceof \DateTimeImmutable ? $parsed : now();
    }
}
