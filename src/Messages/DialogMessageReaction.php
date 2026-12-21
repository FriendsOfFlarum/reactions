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

use Flarum\Database\AbstractModel;
use Flarum\Database\ScopeVisibilityTrait;
use Flarum\Messages\DialogMessage;
use Flarum\User\User;
use FoF\Reactions\Reaction;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A member's reaction to a message, with flarum/messages enabled. One per
 * member and message: unreacting deletes it.
 *
 * @property int                $id
 * @property int                $dialog_message_id
 * @property int                $user_id
 * @property int                $reaction_id
 * @property DialogMessage|null $message
 * @property User|null          $user
 * @property Reaction|null      $reaction
 */
class DialogMessageReaction extends AbstractModel
{
    use ScopeVisibilityTrait;

    protected $table = 'dialog_message_reactions';

    public $timestamps = true;

    protected $casts = [
        'dialog_message_id' => 'integer',
        'user_id'           => 'integer',
        'reaction_id'       => 'integer',
        'created_at'        => 'datetime',
        'updated_at'        => 'datetime',
    ];

    protected $fillable = ['dialog_message_id', 'user_id', 'reaction_id'];

    public function message(): BelongsTo
    {
        return $this->belongsTo(DialogMessage::class, 'dialog_message_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reaction(): BelongsTo
    {
        return $this->belongsTo(Reaction::class);
    }
}
