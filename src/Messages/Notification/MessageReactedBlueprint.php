<?php

/*
 * This file is part of fof/reactions.
 *
 * Copyright (c) FriendsOfFlarum.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace FoF\Reactions\Messages\Notification;

use Flarum\Database\AbstractModel;
use Flarum\Messages\DialogMessage;
use Flarum\Notification\AlertableInterface;
use Flarum\Notification\Blueprint\BlueprintInterface;
use Flarum\User\User;
use FoF\Reactions\Reaction;

class MessageReactedBlueprint implements BlueprintInterface, AlertableInterface
{
    public function __construct(
        public DialogMessage $message,
        public User $user,
        public Reaction $reaction
    ) {
    }

    public static function getType(): string
    {
        return 'messageReacted';
    }

    public static function getSubjectModel(): string
    {
        return DialogMessage::class;
    }

    public function getSubject(): ?AbstractModel
    {
        return $this->message;
    }

    public function getFromUser(): ?User
    {
        return $this->user;
    }

    /**
     * @return array{identifier: string, type: string}
     */
    public function getData(): array
    {
        return [
            'identifier' => $this->reaction->identifier,
            'type'       => $this->reaction->type,
        ];
    }
}
