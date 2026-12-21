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
use Flarum\Group\Group;

return Migration::addPermissions(
    ['dialog.reactMessages' => Group::MEMBER_ID],
    shouldRun: Condition::extensionEnabled('flarum-messages')
);
