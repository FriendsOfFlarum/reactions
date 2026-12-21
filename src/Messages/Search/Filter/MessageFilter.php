<?php

/*
 * This file is part of fof/reactions.
 *
 * Copyright (c) FriendsOfFlarum.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace FoF\Reactions\Messages\Search\Filter;

use Flarum\Search\Database\DatabaseSearchState;
use Flarum\Search\Filter\FilterInterface;
use Flarum\Search\SearchState;
use Flarum\Search\ValidateFilterTrait;
use FoF\Reactions\Messages\DialogMessageReaction;

/**
 * @implements FilterInterface<DatabaseSearchState>
 */
class MessageFilter implements FilterInterface
{
    use ValidateFilterTrait;

    public function getFilterKey(): string
    {
        return 'message';
    }

    public function filter(SearchState $state, string|array $value, bool $negate): void
    {
        $ids = $this->asKey($value, new DialogMessageReaction(), 'dialog_message_id');

        $negate
            ? $state->getQuery()->whereNotIn('dialog_message_id', $ids)
            : $state->getQuery()->whereIn('dialog_message_id', $ids);
    }
}
