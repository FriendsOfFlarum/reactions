<?php

/*
 * This file is part of fof/reactions.
 *
 * Copyright (c) FriendsOfFlarum.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace FoF\Reactions;

use Flarum\Api\Context;
use Flarum\Api\Endpoint;
use Flarum\Api\Resource;
use Flarum\Api\Schema;
use Flarum\Discussion\Discussion;
use Flarum\Extend;
use Flarum\Extension\Condition;
use Flarum\Messages\Api\LoadLikedMessageSubjects;
use Flarum\Messages\Api\Resource\DialogMessageResource;
use Flarum\Messages\DialogMessage;
use Flarum\Post\Event\Deleted;
use Flarum\Post\Post;
use Flarum\Realtime\Extend\Realtime as RealtimeExtend;
use Flarum\Search\Database\DatabaseSearchDriver;
use FoF\Reactions\Notification\PostReactedBlueprint;
use FoF\Reactions\Search\Filter\PostFilter;
use FoF\Reactions\Search\PostReactionSearcher;

return [
    (new Extend\ServiceProvider())
        ->register(Provider\ResolverProvider::class),

    (new Extend\Frontend('admin'))
        ->css(__DIR__.'/resources/less/admin.less')
        ->js(__DIR__.'/js/dist/admin.js'),

    (new Extend\Frontend('forum'))
        ->css(__DIR__.'/resources/less/forum.less')
        ->js(__DIR__.'/js/dist/forum.js')
        ->jsDirectory(__DIR__.'/js/dist/forum'),

    new Extend\Locales(__DIR__.'/resources/locale'),

    (new Extend\ModelVisibility(PostReaction::class))
        ->scope(Access\ScopePostReactionVisibility::class),

    (new Extend\Event())
        ->listen(Event\PostWasReacted::class, Listener\SendNotificationWhenPostIsReacted::class)
        ->listen(Event\PostWasUnreacted::class, Listener\SendNotificationWhenPostIsUnreacted::class)
        ->subscribe(Listener\WithdrawNotificationsWhenReactionsAreRemoved::class)
        ->listen(Deleted::class, function (Deleted $event) {
            PostReaction::where('post_id', $event->post->id)->delete();
            PostAnonymousReaction::where('post_id', $event->post->id)->delete();
        }),

    (new Extend\Notification())
        ->type(PostReactedBlueprint::class, ['alert']),

    new Extend\ApiResource(Api\Resource\PostReactionResource::class),

    new Extend\ApiResource(Api\Resource\ReactionResource::class),

    (new Extend\ApiResource(Resource\ForumResource::class))
        ->fields(ForumResourceFields::class)
        ->endpoint(Endpoint\Show::class, fn (Endpoint\Show $show) => $show->addDefaultInclude(['reactions'])),

    (new Extend\ApiResource(Resource\PostResource::class))
        ->fields(PostResourceFields::class)
        ->endpoints(PostResourceEndpoints::class)
        ->endpoint(Endpoint\Update::class, function (Endpoint\Update $endpoint) {
            return $endpoint->authenticated(false);
        }),

    (new Extend\ApiResource(Resource\DiscussionResource::class))
        ->fields(fn (): array => [
            Schema\Boolean::make('canSeeReactions')
                ->get(fn (Discussion $discussion, Context $context) => $context->getActor()->can('canSeeReactions', $discussion)),
        ]),

    (new Extend\SearchDriver(DatabaseSearchDriver::class))
        ->addSearcher(PostReaction::class, PostReactionSearcher::class)
        ->addFilter(PostReactionSearcher::class, PostFilter::class),

    (new Extend\Settings())
        ->default('fof-reactions.react_own_post', false)
        ->default('fof-reactions.anonymousReactions', false)
        ->default('fof-reactions.showReactionTimes', true)
        ->default('fof-reactions.memberReactionLimit', 30)
        ->default('fof-reactions.guestReactionLimit', 30)
        ->serializeToForum('fofReactionsAllowAnonymous', 'fof-reactions.anonymousReactions', 'boolVal')
        ->serializeToForum('fofReactionsCdnUrl', 'fof-reactions.cdnUrl', 'strval'),

    (new Extend\ThrottleApi())
        ->set('fofPostReactionLimit', Api\PostReactionThrottler::class),

    (new Extend\Conditional())
        ->whenExtensionEnabled('flarum-realtime', fn () => [
            (new RealtimeExtend())
                ->broadcastModelEvent(
                    [Event\PostWasReacted::class, Event\PostWasUnreacted::class],
                    fn ($event) => $event->post,
                    // The broadcast is queued, and a guest has no row for the job to load them from.
                    fn ($event) => $event->user->isGuest() ? null : $event->user,
                    'reactionMutation'
                )
                // Reactions removed through the reactions modal, by a moderator or their owner.
                ->broadcastModelEvent(
                    [Event\PostReactionDeleted::class, Event\PostReactionsCleared::class],
                    fn ($event) => $event->post,
                    fn ($event) => $event->actor,
                    'reactionMutation'
                ),
        ])
        ->whenExtensionEnabled('flarum-audit', fn () => [
            (new \Flarum\Audit\Extend\Audit())
                ->using(new AuditIntegration()),
        ])
        // Reactions on private messages. Their table and permission come from
        // migrations that wait for flarum/messages to be enabled.
        ->whenExtensionEnabled('flarum-messages', fn () => [
            new Extend\ApiResource(Messages\Api\DialogMessageReactionResource::class),

            (new Extend\ApiResource(DialogMessageResource::class))
                ->fields(Messages\Api\DialogMessageReactionFields::class)
                ->endpoints(Messages\Api\DialogMessageReactionEndpoints::class)
                // Whether a member may react turns on whether they may reply in
                // the conversation, which reads its members' groups.
                ->endpoint([Endpoint\Show::class, Endpoint\Index::class], fn (Endpoint\Show|Endpoint\Index $endpoint) => $endpoint
                    ->eagerLoad(['dialog.users.groups'])),

            (new Extend\ApiResource(Resource\NotificationResource::class))
                ->endpoint([Endpoint\Show::class, Endpoint\Index::class], fn (Endpoint\Show|Endpoint\Index $endpoint) => $endpoint
                    // flarum/messages' loader for notifications about messages; it loads what is missing only.
                    ->beforeSerialization(fn (Context $context, mixed $data) => resolve(LoadLikedMessageSubjects::class)($context, $data))),

            (new Extend\ModelVisibility(Messages\DialogMessageReaction::class))
                ->scope(Messages\Access\ScopeDialogMessageReactionVisibility::class),

            (new Extend\Policy())
                ->modelPolicy(DialogMessage::class, Messages\Access\DialogMessagePolicy::class),

            (new Extend\SearchDriver(DatabaseSearchDriver::class))
                ->addSearcher(Messages\DialogMessageReaction::class, Messages\Search\DialogMessageReactionSearcher::class)
                ->addFilter(Messages\Search\DialogMessageReactionSearcher::class, Messages\Search\Filter\MessageFilter::class),

            (new Extend\ThrottleApi())
                ->set('fofMessageReactionTimeout', Messages\Api\DialogMessageReactionThrottler::class),

            (new Extend\Notification())
                ->type(Messages\Notification\MessageReactedBlueprint::class, ['alert']),

            (new Extend\Event())
                ->subscribe(Messages\Listener\SendNotificationWhenMessageReacted::class),
        ])
        ->when(Condition::extensionsEnabled(['flarum-messages', 'flarum-realtime']), fn () => [
            (new RealtimeExtend())
                ->broadcastDialogEvent(
                    [Messages\Event\DialogMessageWasReacted::class, Messages\Event\DialogMessageWasUnreacted::class],
                    fn ($event) => $event->message,
                ),
        ]),

    (new Extend\Policy())
        ->modelPolicy(Post::class, Access\ReactPostPolicy::class)
        ->modelPolicy(PostReaction::class, Access\PostReactionPolicy::class),
];
