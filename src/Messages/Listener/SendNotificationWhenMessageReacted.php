<?php

/*
 * This file is part of fof/reactions.
 *
 * Copyright (c) FriendsOfFlarum.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace FoF\Reactions\Messages\Listener;

use Flarum\Messages\DialogMessage;
use Flarum\Messages\DialogMessage\Event\Hidden;
use Flarum\Messages\DialogMessage\Event\Restored;
use Flarum\Notification\Notification;
use Flarum\Notification\NotificationSyncer;
use Flarum\User\User;
use FoF\Reactions\Messages\DialogMessageReaction;
use FoF\Reactions\Messages\Event\DialogMessageWasReacted;
use FoF\Reactions\Messages\Event\DialogMessageWasUnreacted;
use FoF\Reactions\Messages\Notification\MessageReactedBlueprint;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\Eloquent\Builder;

class SendNotificationWhenMessageReacted
{
    public function __construct(
        protected NotificationSyncer $notifications
    ) {
    }

    public function subscribe(Dispatcher $events): void
    {
        $events->listen(DialogMessageWasReacted::class, $this->whenReacted(...));
        $events->listen(DialogMessageWasUnreacted::class, $this->whenUnreacted(...));
        $events->listen(Hidden::class, fn (Hidden $event) => $this->whenHidden($event->message));
        $events->listen(Restored::class, fn (Restored $event) => $this->whenRestored($event->message));
    }

    public function whenReacted(DialogMessageWasReacted $event): void
    {
        $author = $event->message->user;

        if (!$author || $author->is($event->user)) {
            return;
        }

        $this->withdraw($event->message, $event->user);

        if ($this->authorMayBeTold($event->message, $author, $event->user)) {
            $this->notifications->sync(new MessageReactedBlueprint($event->message, $event->user, $event->reaction), [$author]);
        }
    }

    public function whenUnreacted(DialogMessageWasUnreacted $event): void
    {
        $this->withdraw($event->message, $event->user);
    }

    protected function whenHidden(DialogMessage $message): void
    {
        $this->alerts($message)->update(['is_deleted' => true]);

        Notification::forgetCachedCounts([$message->user_id]);
    }

    protected function whenRestored(DialogMessage $message): void
    {
        $current = DialogMessageReaction::query()->where('dialog_message_id', $message->id)->with('reaction')->get()
            ->mapWithKeys(fn (DialogMessageReaction $row) => [$row->user_id => $row->reaction?->identifier]);

        // Only the alert for each reactor's current reaction: one switched away from stays withdrawn.
        $ids = $this->alerts($message)->whereIn('from_user_id', $current->keys())->get()
            ->filter(fn (Notification $alert) => ($alert->data['identifier'] ?? null) === $current[$alert->from_user_id])
            ->modelKeys();

        if ($ids) {
            Notification::query()->whereKey($ids)->update(['is_deleted' => false]);
            Notification::forgetCachedCounts([$message->user_id]);
        }
    }

    /**
     * By reactor: the blueprint's match compares the stored reaction, so it can't find one since switched.
     * Marked rather than deleted, as the author's browser may still hold the alert and mark it read.
     */
    protected function withdraw(DialogMessage $message, User $user): void
    {
        if ($this->alerts($message)->where('from_user_id', $user->id)->where('is_deleted', false)->update(['is_deleted' => true]) && $message->user_id) {
            Notification::forgetCachedCounts([$message->user_id]);
        }
    }

    /**
     * @return Builder<Notification>
     */
    protected function alerts(DialogMessage $message): Builder
    {
        return Notification::query()
            ->where('user_id', $message->user_id)
            ->where('type', MessageReactedBlueprint::getType())
            ->where('subject_id', $message->id);
    }

    protected function authorMayBeTold(DialogMessage $message, User $author, User $reactor): bool
    {
        return $reactor->can('message', $author)
            && DialogMessage::query()->whereVisibleTo($author)->whereKey($message->id)->exists();
    }
}
