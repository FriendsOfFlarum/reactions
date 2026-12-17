<?php

/*
 * This file is part of fof/reactions.
 *
 * Copyright (c) FriendsOfFlarum.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace FoF\Reactions\Access;

use Flarum\Discussion\Discussion;
use Flarum\User\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

class ScopePostReactionVisibility
{
    public function __invoke(User $actor, Builder $query): void
    {
        $query->whereHas('post', function (Builder $query) use ($actor) {
            $query->whereVisibleTo($actor)
                ->whereIn('posts.discussion_id', function (QueryBuilder $query) use ($actor) {
                    $query->select('discussions.id')
                        ->from('discussions')
                        ->where(function (QueryBuilder $query) use ($actor) {
                            $scopes = function (QueryBuilder $query) use ($actor) {
                                Discussion::query()->setQuery($query)->whereVisibleTo($actor, 'canSeeReactions');
                            };

                            // The seed decides the result when no extension scopes the ability per discussion:
                            // the global permission then allows every discussion, and its absence none.
                            if ($actor->hasPermission('discussion.canSeeReactions')) {
                                $query->whereRaw('1 = 1')->where($scopes);
                            } else {
                                $query->whereRaw('1 = 0')->orWhere($scopes);
                            }
                        });
                });
        });
    }
}
