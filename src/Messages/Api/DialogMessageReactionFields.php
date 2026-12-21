<?php

/*
 * This file is part of fof/reactions.
 *
 * Copyright (c) FriendsOfFlarum.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace FoF\Reactions\Messages\Api;

use Flarum\Api\Context;
use Flarum\Api\Schema;
use Flarum\Messages\DialogMessage;
use FoF\Reactions\Messages\ReactionCountResolver;

class DialogMessageReactionFields
{
    public function __construct(
        protected ReactionCountResolver $resolver
    ) {
    }

    public function __invoke(): array
    {
        return [
            Schema\Boolean::make('canReact')
                ->get(fn (DialogMessage $message, Context $context) => $context->getActor()->can('react', $message)),
            Schema\Arr::make('reactionCounts')
                ->get(fn (DialogMessage $message, Context $context) => $this->resolver->deferCounts($message->id, $context->request)),
            Schema\Number::make('userReaction')
                ->nullable()
                ->get(fn (DialogMessage $message, Context $context) => $this->resolver->deferUserReaction($message->id, $context->getActor(), $context->request)),
        ];
    }
}
