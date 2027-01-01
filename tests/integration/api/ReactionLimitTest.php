<?php

/*
 * This file is part of fof/reactions.
 *
 * Copyright (c) FriendsOfFlarum.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace FoF\Reactions\Tests\integration\api;

use Carbon\Carbon;
use Flarum\Group\Group;
use Flarum\Testing\integration\TestCase;
use FoF\Reactions\Tests\integration\ReactsToPosts;
use Laminas\Diactoros\ServerRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;

class ReactionLimitTest extends TestCase
{
    use ReactsToPosts;

    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('fof-reactions');

        $this->prepareDiscussion();

        $this->setting('fof-reactions.anonymousReactions', true);
        $this->setting('fof-reactions.memberReactionLimit', '2');
        $this->setting('fof-reactions.guestReactionLimit', '3');
        $this->setting('fof-reactions.react_own_post', true);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    #[Test]
    public function a_member_over_the_limit_is_refused_until_the_minute_is_over(): void
    {
        $this->assertSame(200, $this->react('1')->getStatusCode());
        $this->assertSame(200, $this->react(null)->getStatusCode());
        $this->assertSame(429, $this->react('2')->getStatusCode());
        $this->assertSame([], $this->reactions());

        Carbon::setTestNow(Carbon::now()->addSeconds(61));

        $this->assertSame(200, $this->react('2')->getStatusCode());
    }

    #[Test]
    public function each_member_has_their_own_limit(): void
    {
        $this->react('1');
        $this->react('2');

        $this->assertSame(429, $this->react('1')->getStatusCode());
        $this->assertSame(200, $this->react('1', 2)->getStatusCode());
    }

    #[Test]
    public function the_limit_covers_all_posts_together(): void
    {
        $this->prepareDatabase([
            'posts' => [
                ['id' => 2, 'number' => 2, 'discussion_id' => 1, 'created_at' => Carbon::now(), 'user_id' => 2, 'type' => 'comment', 'content' => '<t><p>something</p></t>'],
                ['id' => 3, 'number' => 3, 'discussion_id' => 1, 'created_at' => Carbon::now(), 'user_id' => 2, 'type' => 'comment', 'content' => '<t><p>something</p></t>'],
            ],
        ]);

        $this->assertSame(200, $this->react('1', 3, 1)->getStatusCode());
        $this->assertSame(200, $this->react('1', 3, 2)->getStatusCode());
        $this->assertSame(429, $this->react('1', 3, 3)->getStatusCode());
    }

    #[Test]
    public function a_guest_cannot_get_round_the_limit_with_a_new_session(): void
    {
        foreach (range(1, 3) as $ignored) {
            $this->assertSame(200, $this->reactAsGuestFrom('203.0.113.7')->getStatusCode());
        }

        $this->assertSame(429, $this->reactAsGuestFrom('203.0.113.7')->getStatusCode());

        $this->assertSame(200, $this->reactAsGuestFrom('203.0.113.8')->getStatusCode());
        $this->assertSame(200, $this->react('1')->getStatusCode(), 'Members are limited apart from guests.');
    }

    #[Test]
    public function addresses_in_one_ipv6_subnet_share_the_guest_limit(): void
    {
        $this->reactAsGuestFrom('2001:db8:1:1::1');
        $this->reactAsGuestFrom('2001:db8:1:1::2');
        $this->reactAsGuestFrom('2001:db8:1:1::3');

        $this->assertSame(429, $this->reactAsGuestFrom('2001:db8:1:1::4')->getStatusCode());
        $this->assertSame(200, $this->reactAsGuestFrom('2001:db8:1:2::1')->getStatusCode());
    }

    #[Test]
    #[DataProvider('turnedOff')]
    public function the_guest_limit_can_be_turned_off_alone(string $value): void
    {
        $this->setting('fof-reactions.guestReactionLimit', $value);

        foreach (range(1, 4) as $ignored) {
            $this->assertSame(200, $this->reactAsGuestFrom('203.0.113.7')->getStatusCode());
        }

        $this->react('1');
        $this->react('2');
        $this->assertSame(429, $this->react('1')->getStatusCode(), 'The member limit still applies.');
    }

    #[Test]
    #[DataProvider('turnedOff')]
    public function the_member_limit_can_be_turned_off_alone(string $value): void
    {
        $this->setting('fof-reactions.memberReactionLimit', $value);

        foreach (['1', '2', '1', '2'] as $reaction) {
            $this->assertSame(200, $this->react($reaction)->getStatusCode());
        }

        foreach (range(1, 3) as $ignored) {
            $this->reactAsGuestFrom('203.0.113.7');
        }
        $this->assertSame(429, $this->reactAsGuestFrom('203.0.113.7')->getStatusCode(), 'The guest limit still applies.');
    }

    public static function turnedOff(): array
    {
        return ['zero' => ['0'], 'empty' => ['']];
    }

    #[Test]
    public function those_who_may_post_without_waiting_are_not_limited(): void
    {
        $this->prepareDatabase([
            'group_permission' => [['group_id' => Group::MEMBER_ID, 'permission' => 'postWithoutThrottle']],
        ]);

        foreach (['1', '2', '1'] as $reaction) {
            $this->assertSame(200, $this->react($reaction)->getStatusCode());
        }
    }

    #[Test]
    public function other_changes_to_a_post_neither_count_nor_are_refused(): void
    {
        $hide = fn (bool $isHidden) => $this->send($this->request('PATCH', '/api/posts/1', [
            'authenticatedAs' => 2,
            'json'            => ['data' => ['type' => 'posts', 'id' => '1', 'attributes' => ['isHidden' => $isHidden]]],
        ]));

        $this->assertSame(200, $hide(true)->getStatusCode());
        $this->assertSame(200, $hide(false)->getStatusCode());
        $this->assertSame(200, $this->react('1', 2)->getStatusCode());
        $this->assertSame(200, $this->react('2', 2)->getStatusCode());
        $this->assertSame(429, $this->react('1', 2)->getStatusCode());
        $this->assertSame(200, $hide(true)->getStatusCode());
    }

    private function reactAsGuestFrom(string $ip): ResponseInterface
    {
        return $this->send($this->requestWithCsrfToken($this->requestWithJsonBody(
            new ServerRequest(['REMOTE_ADDR' => $ip], [], '/api/posts/1', 'PATCH'),
            ['data' => ['type' => 'posts', 'id' => '1', 'attributes' => ['reaction' => '1']]]
        )));
    }
}
