<?php

/*
 * This file is part of fof/reactions.
 *
 * Copyright (c) FriendsOfFlarum.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace FoF\Reactions\Messages;

use Flarum\User\User;
use FoF\Reactions\Reaction;
use FoF\Reactions\ReactionCountResolver as PostReactionCountResolver;
use FoF\Reactions\ReactionCountState;
use Psr\Http\Message\ServerRequestInterface;

/**
 * The same batching per request as for posts, keyed by message ID. Messages
 * have no guest reactions: only members see them.
 */
class ReactionCountResolver extends PostReactionCountResolver
{
    protected function loadCounts(ReactionCountState $state, array $postIds): void
    {
        $counts = DialogMessageReaction::query()
            ->whereIn('dialog_message_id', $postIds)
            ->groupBy(['dialog_message_id', 'reaction_id'])
            ->selectRaw('dialog_message_id, reaction_id, COUNT(*) as count')
            ->get()
            ->groupBy('dialog_message_id');

        $types = $state->reactionTypes ??= Reaction::all();

        foreach ($postIds as $messageId) {
            $messageCounts = $counts->get($messageId, collect())->keyBy('reaction_id');

            $state->counts[$messageId] = $types
                ->mapWithKeys(fn (Reaction $reaction) => [$reaction->id => (int) ($messageCounts->get($reaction->id)->count ?? 0)])
                ->all();
        }
    }

    protected function loadUserReactions(ReactionCountState $state, array $postIds, User $actor, ServerRequestInterface $request): void
    {
        $reactions = $actor->isGuest() ? collect() : DialogMessageReaction::query()
            ->whereIn('dialog_message_id', $postIds)
            ->where('user_id', $actor->id)
            ->pluck('reaction_id', 'dialog_message_id');

        foreach ($postIds as $messageId) {
            $id = $reactions->get($messageId);
            $state->userReaction[$messageId] = $id === null ? null : (int) $id;
        }
    }
}
