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
use Flarum\Api\Endpoint;
use Flarum\Database\IntegerKey;
use Flarum\Foundation\ValidationException;
use Flarum\Locale\TranslatorInterface;
use Flarum\Messages\DialogMessage;
use FoF\Reactions\Messages\DialogMessageReaction;
use FoF\Reactions\Messages\Event\DialogMessageWasReacted;
use FoF\Reactions\Messages\Event\DialogMessageWasUnreacted;
use FoF\Reactions\Messages\ReactionCountResolver;
use FoF\Reactions\Reaction;
use Illuminate\Contracts\Events\Dispatcher;

class DialogMessageReactionEndpoints
{
    public function __construct(
        protected Dispatcher $events,
        protected TranslatorInterface $translator,
        protected ReactionCountResolver $resolver
    ) {
    }

    public function __invoke(): array
    {
        return [
            Endpoint\Endpoint::make('react')
                ->route('POST', '/{id}/reactions/{reactionId}')
                ->authenticated()
                ->can('react')
                ->action(fn (Context $context) => $this->react($context->model, $context)),
            // No ability: whoever can still see the message can take back a
            // reaction they gave before the forum stopped letting them react.
            Endpoint\Endpoint::make('unreact')
                ->route('DELETE', '/{id}/reactions')
                ->authenticated()
                ->action(fn (Context $context) => $this->unreact($context->model, $context)),
        ];
    }

    protected function react(DialogMessage $message, Context $context): DialogMessage
    {
        $actor = $context->getActor();
        $reactionId = $context->request->getAttribute('routeParameters')['reactionId'] ?? null;
        $reaction = is_string($reactionId) && ctype_digit($reactionId) && IntegerKey::fits(new Reaction(), $reactionId)
            ? Reaction::query()->find((int) $reactionId)
            : null;

        if (!$reaction || !$reaction->enabled) {
            throw new ValidationException([
                'reaction' => $this->translator->trans('fof-reactions.forum.disabled-reaction'),
            ]);
        }

        $key = ['dialog_message_id' => $message->id, 'user_id' => $actor->id];

        // The unique key keeps one row per member, even with concurrent requests.
        $messageReaction = DialogMessageReaction::query()->createOrFirst($key, ['reaction_id' => $reaction->id]);
        $messageReaction->reaction_id = $reaction->id;
        $changed = $messageReaction->wasRecentlyCreated || $messageReaction->isDirty('reaction_id');
        $messageReaction->save();

        if ($changed) {
            $this->events->dispatch(new DialogMessageWasReacted($message, $messageReaction, $actor, $reaction));
        }

        $this->resolver->forget($message->id, $context->request);

        return $message;
    }

    protected function unreact(DialogMessage $message, Context $context): DialogMessage
    {
        $actor = $context->getActor();

        $messageReaction = DialogMessageReaction::query()
            ->where('dialog_message_id', $message->id)
            ->where('user_id', $actor->id)
            ->first();

        // Only the request that deleted the row tells anyone, should two arrive at once.
        if ($messageReaction && DialogMessageReaction::query()->whereKey($messageReaction->id)->delete()) {
            $this->events->dispatch(new DialogMessageWasUnreacted($message, $messageReaction, $actor));
        }

        $this->resolver->forget($message->id, $context->request);

        return $message;
    }
}
