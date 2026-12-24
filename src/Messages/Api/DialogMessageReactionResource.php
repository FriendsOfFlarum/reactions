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

use Flarum\Api\Endpoint;
use Flarum\Api\Resource\AbstractDatabaseResource;
use Flarum\Api\Schema;
use Flarum\Settings\SettingsRepositoryInterface;
use FoF\Reactions\Messages\DialogMessageReaction;

/**
 * @extends AbstractDatabaseResource<DialogMessageReaction>
 */
class DialogMessageReactionResource extends AbstractDatabaseResource
{
    public function __construct(
        protected SettingsRepositoryInterface $settings
    ) {
    }

    public function type(): string
    {
        return 'dialog-message-reactions';
    }

    public function model(): string
    {
        return DialogMessageReaction::class;
    }

    public function endpoints(): array
    {
        return [
            Endpoint\Index::make()
                ->authenticated()
                ->eagerLoadWhenIncluded(['user' => ['user.groups']])
                ->paginate(),
        ];
    }

    public function fields(): array
    {
        return [
            Schema\Integer::make('userId')->property('user_id'),
            Schema\Integer::make('dialogMessageId')->property('dialog_message_id'),
            Schema\Integer::make('reactionId')->property('reaction_id'),
            // Switching reaction keeps the row, so created_at can predate this reaction.
            Schema\DateTime::make('reactedAt')
                ->property('updated_at')
                ->nullable()
                ->visible(fn () => (bool) $this->settings->get('fof-reactions.showReactionTimes')),

            Schema\Relationship\ToOne::make('reaction')
                ->includable()
                ->type('reactions'),
            Schema\Relationship\ToOne::make('user')
                ->includable()
                ->type('users'),
        ];
    }
}
