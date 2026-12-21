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

use Flarum\Messages\Access\MessagingPermission;
use Flarum\Messages\DialogMessage;
use Flarum\Settings\SettingsRepositoryInterface;
use Flarum\User\Access\AbstractPolicy;
use Flarum\User\User;

class DialogMessagePolicy extends AbstractPolicy
{
    public const PERMISSION = 'dialog.reactMessages';

    public function __construct(
        protected SettingsRepositoryInterface $settings
    ) {
    }

    /**
     * As flarum/messages' like rule: a reaction answers a message, so only a member who may still write in the conversation may react.
     */
    public function react(User $actor, DialogMessage $message): bool
    {
        if (!$message->isComment() || $message->isHidden() || !$actor->hasPermission(self::PERMISSION)) {
            return false;
        }

        if ($actor->id === $message->user_id && !(bool) $this->settings->get('fof-reactions.react_own_post')) {
            return false;
        }

        return $message->dialog !== null && MessagingPermission::canSendIn($actor, $message->dialog);
    }
}
