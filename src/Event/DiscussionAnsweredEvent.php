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

namespace App\Event;

use cs_discussion_item;
use cs_discussionarticle_item;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Dispatched when a new post (an answer or a reply to one) is published in a
 * discussion. Carries the discussion and the post, so a listener can attribute
 * the event to the post's author. Editing an existing post is not an answer: it
 * goes through CommsyEditEvent::SAVE for the discussion.
 */
class DiscussionAnsweredEvent extends Event
{
    final public const NAME = 'discussion.answered';

    public function __construct(
        private readonly cs_discussion_item $discussion,
        private readonly cs_discussionarticle_item $article,
    ) {
    }

    public function getDiscussion(): cs_discussion_item
    {
        return $this->discussion;
    }

    public function getArticle(): cs_discussionarticle_item
    {
        return $this->article;
    }
}
