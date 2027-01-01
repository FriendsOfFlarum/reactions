<?php

/*
 * This file is part of fof/reactions.
 *
 * Copyright (c) FriendsOfFlarum.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace FoF\Reactions\Api;

use Flarum\Http\RequestUtil;
use Flarum\Settings\SettingsRepositoryInterface;
use Illuminate\Cache\RateLimiter;
use Illuminate\Support\Arr;
use Psr\Http\Message\ServerRequestInterface;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Each change of a reaction can notify the post's author and goes out live to everyone online who can see the post.
 */
class PostReactionThrottler
{
    public static int $decaySeconds = 60;

    public function __construct(
        protected RateLimiter $limiter,
        protected SettingsRepositoryInterface $settings
    ) {
    }

    public function __invoke(ServerRequestInterface $request): ?bool
    {
        if ($request->getAttribute('routeName') !== 'posts.update'
            || !Arr::has((array) $request->getParsedBody(), 'data.attributes.reaction')) {
            return null;
        }

        $actor = RequestUtil::getActor($request);
        $limit = (int) $this->settings->get('fof-reactions.'.($actor->isGuest() ? 'guest' : 'member').'ReactionLimit');

        if ($limit <= 0 || $actor->can('postWithoutThrottle')) {
            return null;
        }

        $key = 'fof-reactions.posts:'.($actor->isGuest() ? 'guest:'.$this->guestKey($request) : $actor->id);

        return $this->limiter->hit($key, static::$decaySeconds) > $limit ? true : null;
    }

    /**
     * By address, as a guest gets a new session by dropping their cookies. One connection usually has a
     * whole IPv6 /64 to pick addresses from.
     */
    protected function guestKey(ServerRequestInterface $request): string
    {
        $ip = (string) $request->getAttribute('ipAddress');

        return sha1(filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) ? IpUtils::anonymize($ip, 0, 8) : $ip);
    }
}
