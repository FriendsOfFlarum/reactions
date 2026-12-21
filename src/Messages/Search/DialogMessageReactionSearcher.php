<?php

/*
 * This file is part of fof/reactions.
 *
 * Copyright (c) FriendsOfFlarum.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace FoF\Reactions\Messages\Search;

use Flarum\Search\Database\AbstractSearcher;
use Flarum\Search\SearchCriteria;
use Flarum\Search\SearchResults;
use Flarum\User\User;
use FoF\Reactions\Messages\DialogMessageReaction;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class DialogMessageReactionSearcher extends AbstractSearcher
{
    public function getQuery(User $actor): Builder
    {
        return DialogMessageReaction::query()->whereVisibleTo($actor)->orderBy('id');
    }

    public function search(SearchCriteria $criteria): SearchResults
    {
        // Listed one message at a time: unfiltered, visibility would be checked row by row across every conversation.
        if (!isset($criteria->filters['message'])) {
            return new SearchResults(new Collection(), false, fn () => 0);
        }

        return parent::search($criteria);
    }
}
