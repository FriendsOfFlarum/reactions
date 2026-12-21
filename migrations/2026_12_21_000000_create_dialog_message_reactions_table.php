<?php

/*
 * This file is part of fof/reactions.
 *
 * Copyright (c) FriendsOfFlarum.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

use Flarum\Database\Migration;
use Flarum\Extension\Condition;
use Illuminate\Database\Schema\Blueprint;

return Migration::createTable(
    'dialog_message_reactions',
    function (Blueprint $table) {
        $table->increments('id');
        $table->unsignedInteger('dialog_message_id');
        $table->unsignedInteger('user_id');
        $table->unsignedInteger('reaction_id');
        $table->timestamps();

        // Named, as generated names with a table prefix can pass MySQL's 64 characters.
        $table->unique(['dialog_message_id', 'user_id'], 'dm_reactions_message_user_unique');
        $table->index(['dialog_message_id', 'reaction_id'], 'dm_reactions_message_reaction_index');
        $table->foreign('dialog_message_id')->references('id')->on('dialog_messages')->cascadeOnDelete();
        $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        $table->foreign('reaction_id')->references('id')->on('reactions')->cascadeOnDelete();
    },
    shouldRun: Condition::extensionEnabled('flarum-messages')
);
