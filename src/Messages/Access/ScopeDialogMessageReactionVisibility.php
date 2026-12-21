<?php

/*
 * This file is part of fof/reactions.
 *
 * Copyright (c) FriendsOfFlarum.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace FoF\Reactions\Messages\Access;

use Flarum\User\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Who reacted to a message is seen by whoever sees the message: its
 * conversation's members.
 */
class ScopeDialogMessageReactionVisibility
{
    public function __invoke(User $actor, Builder $query): void
    {
        $query->whereHas('message', fn (Builder $query) => $query->whereVisibleTo($actor));
    }
}
