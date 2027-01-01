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
use FoF\Gamification\Events\PostWasVoted;
use FoF\Reactions\Event\PostWasUnreacted;
use FoF\Reactions\Tests\integration\ReactsToPosts;
use Illuminate\Contracts\Events\Dispatcher;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;

/**
 * A reaction mapped to a vote (fof-reactions.convertToUpvote, convertToDownvote) casts only a vote the actor
 * could cast with fof/gamification's own buttons; anyone else gets the plain reaction.
 */
class VoteConversionTest extends TestCase
{
    use ReactsToPosts;

    private const UP = '1';
    private const DOWN = '2';
    private const UNMAPPED = '3';

    public function setUp(): void
    {
        parent::setUp();

        $this->extension('flarum-tags', 'fof-gamification', 'fof-reactions');

        $this->setting('fof-reactions.convertToUpvote', 'thumbsup');
        $this->setting('fof-reactions.convertToDownvote', 'thumbsdown');
        $this->setting('fof-gamification.enabled-tags', '["1"]');

        $this->prepareDiscussion();
        $this->prepareDatabase([
            'posts' => [
                ['id' => 2, 'number' => 2, 'discussion_id' => 1, 'created_at' => Carbon::now(), 'user_id' => 2, 'type' => 'comment', 'content' => '<t><p>reply</p></t>'],
            ],
            'tags' => [
                ['id' => 1, 'name' => 'Gamified', 'slug' => 'gamified', 'position' => 0],
            ],
            'discussion_tag' => [
                ['discussion_id' => 1, 'tag_id' => 1],
            ],
        ]);
    }

    protected function permissions(bool $canVote): void
    {
        $abilities = ['discussion.reactPosts', 'discussion.votePosts', 'discussion.canSeeVotes'];

        $this->database()->table('group_permission')->whereIn('permission', $abilities)->delete();

        foreach ($canVote ? $abilities : ['discussion.reactPosts', 'discussion.canSeeVotes'] as $permission) {
            $this->database()->table('group_permission')->insert(['permission' => $permission, 'group_id' => Group::MEMBER_ID]);
        }
    }

    /**
     * @return array<int, int> user id => value, without the votes that were taken back
     */
    protected function votes(int $postId = 1): array
    {
        return $this->database()->table('post_votes')->where('post_id', $postId)->where('value', '!=', 0)
            ->pluck('value', 'user_id')->map(fn ($value) => (int) $value)->all();
    }

    protected function attributes(ResponseInterface $response): array
    {
        return json_decode((string) $response->getBody(), true)['data']['attributes'];
    }

    #[Test]
    public function the_mapped_reactions_cast_votes()
    {
        $this->permissions(true);

        $voted = 0;
        $this->app()->getContainer()->make(Dispatcher::class)->listen(PostWasVoted::class, function () use (&$voted) {
            $voted++;
        });

        $response = $this->react(self::UP);

        $this->assertEquals(200, $response->getStatusCode());
        $this->assertEquals([3 => 1], $this->votes());
        $this->assertEquals([], $this->reactions());
        $this->assertEquals(1, $voted);
        $this->assertEquals(1, $this->database()->table('users')->where('id', 2)->value('votes'));
        $this->assertEquals(1, $this->database()->table('discussions')->where('id', 1)->value('votes'));

        $attributes = $this->attributes($response);
        $this->assertEquals(1, $attributes['votes']);
        $this->assertTrue($attributes['hasUpvoted']);
        $this->assertNull($attributes['userReaction']);

        $response = $this->react(self::DOWN);

        $this->assertEquals(200, $response->getStatusCode());
        $this->assertEquals([3 => -1], $this->votes());
        $this->assertEquals([], $this->reactions());

        $attributes = $this->attributes($response);
        $this->assertEquals(-1, $attributes['votes']);
        $this->assertFalse($attributes['hasUpvoted']);
        $this->assertTrue($attributes['hasDownvoted']);
    }

    #[Test]
    public function choosing_the_mapped_reaction_again_takes_the_vote_back()
    {
        $this->permissions(true);

        foreach ([self::UP, self::DOWN] as $reaction) {
            $this->react($reaction);
            $response = $this->react($reaction);

            $this->assertEquals(200, $response->getStatusCode());
            $this->assertEquals([], $this->votes());
            $this->assertEquals([], $this->reactions());
            $this->assertEquals(0, $this->attributes($response)['votes']);
        }
    }

    #[Test]
    public function an_unmapped_reaction_leaves_the_vote_in_place()
    {
        $this->permissions(true);

        $this->react(self::UP);
        $this->assertEquals(200, $this->react(self::UNMAPPED)->getStatusCode());

        $this->assertEquals([3 => 1], $this->votes());
        $this->assertEquals([3], $this->reactions());

        $this->assertEquals(200, $this->react(null)->getStatusCode());

        $this->assertEquals([3 => 1], $this->votes());
        $this->assertEquals([], $this->reactions());
    }

    #[Test]
    public function taking_a_vote_back_leaves_another_reaction_in_place()
    {
        $this->permissions(true);

        $this->react(self::UP);
        $this->react(self::UNMAPPED);
        $this->assertEquals(200, $this->react(self::UP)->getStatusCode());

        $this->assertEquals([], $this->votes());
        $this->assertEquals([3], $this->reactions());
    }

    #[Test]
    public function switching_to_a_mapped_reaction_replaces_the_plain_one()
    {
        $this->permissions(true);

        $unreacted = 0;
        $this->app()->getContainer()->make(Dispatcher::class)->listen(PostWasUnreacted::class, function () use (&$unreacted) {
            $unreacted++;
        });

        $this->react(self::UNMAPPED);
        $response = $this->react(self::UP);

        $this->assertEquals(200, $response->getStatusCode());
        $this->assertEquals([3 => 1], $this->votes());
        $this->assertEquals([], $this->reactions());
        $this->assertEquals(1, $unreacted);
        $this->assertNull($this->attributes($response)['userReaction']);
    }

    #[Test]
    public function a_plain_reaction_from_before_it_was_mapped_can_still_be_removed()
    {
        $this->permissions(true);
        $this->database()->table('post_reactions')->insert(['post_id' => 1, 'user_id' => 3, 'reaction_id' => 1]);

        $this->assertEquals(200, $this->react(self::UP)->getStatusCode());

        $this->assertEquals([], $this->votes());
        $this->assertEquals([], $this->reactions());
    }

    #[Test]
    public function a_member_who_may_not_see_votes_gets_the_plain_reaction()
    {
        $this->permissions(true);
        $this->database()->table('group_permission')->where('permission', 'discussion.canSeeVotes')->delete();

        $this->assertEquals(200, $this->react(self::UP)->getStatusCode());

        $this->assertEquals([], $this->votes());
        $this->assertEquals([1], $this->reactions());
    }

    #[Test]
    public function a_member_who_may_not_vote_gets_the_plain_reaction()
    {
        $this->permissions(false);

        $this->assertEquals(200, $this->react(self::UP)->getStatusCode());

        $this->assertEquals([], $this->votes());
        $this->assertEquals([1], $this->reactions());
    }

    #[Test]
    public function voting_on_your_own_post_follows_the_gamification_setting()
    {
        $this->setting('fof-reactions.react_own_post', true);
        $this->setting('fof-gamification.allowSelfVotes', false);
        $this->permissions(true);

        $this->assertEquals(200, $this->react(self::UP, 2)->getStatusCode());

        $this->assertEquals([], $this->votes());
        $this->assertEquals([1], $this->reactions());
    }

    #[Test]
    public function a_reply_gets_the_plain_reaction_when_only_first_posts_take_votes()
    {
        $this->setting('fof-gamification.firstPostOnly', true);
        $this->permissions(true);

        $this->assertEquals(200, $this->react(self::UP, postId: 2)->getStatusCode());

        $this->assertEquals([], $this->votes(2));
        $this->assertEquals([1], $this->reactions(postId: 2));
    }

    #[Test]
    public function the_downvote_reaction_stays_plain_when_only_upvotes_are_allowed()
    {
        $this->setting('fof-gamification.upVotesOnly', true);
        $this->permissions(true);

        $this->assertEquals(200, $this->react(self::DOWN)->getStatusCode());

        $this->assertEquals([], $this->votes());
        $this->assertEquals([2], $this->reactions());

        $this->assertEquals(200, $this->react(self::UP)->getStatusCode());

        $this->assertEquals([3 => 1], $this->votes());
    }

    #[Test]
    public function the_vote_rate_limit_applies()
    {
        $this->setting('fof-gamification.rateLimit', true);
        $this->permissions(true);

        $this->assertEquals(200, $this->react(self::UP)->getStatusCode());
        $this->assertEquals(429, $this->react(self::DOWN)->getStatusCode());

        $this->assertEquals([3 => 1], $this->votes());
        $this->assertEquals([], $this->reactions());
    }

    #[Test]
    public function a_guest_gets_the_plain_anonymous_reaction_even_when_guests_may_vote()
    {
        $this->setting('fof-reactions.anonymousReactions', true);
        $this->permissions(true);
        $this->database()->table('group_permission')->insert([
            ['permission' => 'discussion.votePosts', 'group_id' => Group::GUEST_ID],
            ['permission' => 'discussion.canSeeVotes', 'group_id' => Group::GUEST_ID],
        ]);

        $this->assertEquals(200, $this->react(self::UP, null)->getStatusCode());

        $this->assertEquals([], $this->votes());
        $this->assertEquals([1], $this->reactions('post_anonymous_reactions'));
    }

    #[Test]
    public function a_disabled_mapped_reaction_only_takes_a_vote_back()
    {
        $this->permissions(true);

        $this->react(self::UP);
        $this->database()->table('reactions')->where('id', 1)->update(['enabled' => false]);

        $this->assertEquals(200, $this->react(self::UP)->getStatusCode());
        $this->assertEquals([], $this->votes());

        $this->assertEquals(422, $this->react(self::UP)->getStatusCode());
        $this->assertEquals([], $this->votes());
        $this->assertEquals([], $this->reactions());
    }
}
