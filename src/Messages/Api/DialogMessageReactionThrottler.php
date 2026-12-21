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

use Flarum\Http\RequestUtil;
use Illuminate\Cache\RateLimiter;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Each reaction goes out live to every online member of the conversation, so, as flarum/messages does for likes, changes are limited.
 */
class DialogMessageReactionThrottler
{
    public static int $maxAttempts = 30;

    public static int $maxPerMessage = 6;

    public static int $decaySeconds = 60;

    public function __construct(
        protected RateLimiter $limiter
    ) {
    }

    public function __invoke(ServerRequestInterface $request): ?bool
    {
        if (!in_array($request->getAttribute('routeName'), ['dialog-messages.react', 'dialog-messages.unreact'], true)) {
            return null;
        }

        $actor = RequestUtil::getActor($request);

        if ($actor->isGuest() || $actor->can('dialog.sendMessageWithoutThrottle')) {
            return null;
        }

        $key = 'fof-reactions.messages:'.$actor->id;
        $messageKey = $key.':'.(int) ($request->getAttribute('routeParameters')['id'] ?? 0);

        if ($this->limiter->tooManyAttempts($key, static::$maxAttempts)
            || $this->limiter->tooManyAttempts($messageKey, static::$maxPerMessage)) {
            return true;
        }

        $this->limiter->hit($key, static::$decaySeconds);
        $this->limiter->hit($messageKey, static::$decaySeconds);

        return null;
    }
}
