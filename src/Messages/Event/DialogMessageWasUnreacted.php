<?php

/*
 * This file is part of fof/reactions.
 *
 * Copyright (c) FriendsOfFlarum.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace FoF\Reactions\Messages\Event;

use Flarum\Messages\DialogMessage;
use Flarum\User\User;
use FoF\Reactions\Messages\DialogMessageReaction;

class DialogMessageWasUnreacted
{
    public function __construct(
        public DialogMessage $message,
        public DialogMessageReaction $messageReaction,
        public User $user
    ) {
    }
}
