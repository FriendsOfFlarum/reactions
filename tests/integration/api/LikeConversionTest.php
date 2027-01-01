<?php

/*
 * This file is part of fof/reactions.
 *
 * Copyright (c) FriendsOfFlarum.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace FoF\Reactions\tests\integration\api;

use Flarum\Group\Group;
use Flarum\Likes\Event\PostWasLiked;
use Flarum\Likes\Event\PostWasUnliked;
use Flarum\Testing\integration\TestCase;
use FoF\Reactions\Tests\integration\ReactsToPosts;
use Illuminate\Contracts\Events\Dispatcher;
use PHPUnit\Framework\Attributes\Test;

/**
 * A reaction mapped to a like (fof-reactions.convertToLike) records a like only for someone who may like
 * the post; anyone else gets the plain reaction.
 */
class LikeConversionTest extends TestCase
{
    use ReactsToPosts;

    /** @var string[] */
    protected array $dispatched = [];

    public function setUp(): void
    {
        parent::setUp();

        $this->extension('flarum-likes', 'fof-reactions');

        $this->setting('fof-reactions.convertToLike', 'thumbsup');

        $this->prepareDiscussion();
    }

    protected function permissions(bool $canLike): void
    {
        $this->database()->table('group_permission')->whereIn('permission', ['discussion.reactPosts', 'discussion.likePosts'])->delete();
        $this->database()->table('group_permission')->insert(['permission' => 'discussion.reactPosts', 'group_id' => Group::MEMBER_ID]);

        if ($canLike) {
            $this->database()->table('group_permission')->insert(['permission' => 'discussion.likePosts', 'group_id' => Group::MEMBER_ID]);
        }
    }

    protected function listenForLikeEvents(): void
    {
        $events = $this->app()->getContainer()->make(Dispatcher::class);

        $events->listen(PostWasLiked::class, fn () => $this->dispatched[] = 'liked');
        $events->listen(PostWasUnliked::class, fn () => $this->dispatched[] = 'unliked');
    }

    protected function likedBy(): array
    {
        return $this->database()->table('post_likes')->where('post_id', 1)->pluck('user_id')->map(fn ($id) => (int) $id)->all();
    }

    #[Test]
    public function a_member_who_may_like_gets_a_like()
    {
        $this->permissions(true);
        $this->listenForLikeEvents();

        $this->assertEquals(200, $this->react('1')->getStatusCode());

        $this->assertEquals([3], $this->likedBy());
        $this->assertEquals([], $this->reactions());
        $this->assertEquals(['liked'], $this->dispatched);
    }

    #[Test]
    public function choosing_the_mapped_reaction_again_unlikes()
    {
        $this->permissions(true);
        $this->listenForLikeEvents();

        $this->react('1');
        $this->assertEquals(200, $this->react('1')->getStatusCode());

        $this->assertEquals([], $this->likedBy());
        $this->assertEquals([], $this->reactions());
        $this->assertEquals(['liked', 'unliked'], $this->dispatched);
    }

    #[Test]
    public function a_member_who_may_not_like_gets_the_plain_reaction()
    {
        $this->permissions(false);
        $this->listenForLikeEvents();

        $this->assertEquals(200, $this->react('1')->getStatusCode());

        $this->assertEquals([], $this->likedBy());
        $this->assertEquals([1], $this->reactions());
        $this->assertEquals([], $this->dispatched);
    }

    #[Test]
    public function liking_your_own_post_follows_the_likes_setting()
    {
        $this->setting('fof-reactions.react_own_post', true);
        $this->setting('flarum-likes.like_own_post', false);
        $this->permissions(true);

        $this->assertEquals(200, $this->react('1', 2)->getStatusCode());

        $this->assertEquals([], $this->likedBy());
        $this->assertEquals([1], $this->reactions());
    }

    #[Test]
    public function a_guest_gets_the_plain_anonymous_reaction()
    {
        $this->setting('fof-reactions.anonymousReactions', true);
        $this->permissions(true);

        $this->assertEquals(200, $this->react('1', null)->getStatusCode());

        $this->assertEquals([], $this->likedBy());
        $this->assertEquals([1], $this->reactions('post_anonymous_reactions'));
    }

    #[Test]
    public function a_guest_gets_the_plain_anonymous_reaction_even_when_guests_may_like()
    {
        $this->setting('fof-reactions.anonymousReactions', true);
        $this->permissions(true);
        $this->database()->table('group_permission')->insert(['permission' => 'discussion.likePosts', 'group_id' => Group::GUEST_ID]);

        $this->assertEquals(200, $this->react('1', null)->getStatusCode());

        $this->assertEquals([], $this->likedBy());
        $this->assertEquals([1], $this->reactions('post_anonymous_reactions'));
    }

    #[Test]
    public function a_disabled_mapped_reaction_is_refused()
    {
        $this->permissions(true);
        $this->database()->table('reactions')->where('id', 1)->update(['enabled' => false]);

        $this->assertEquals(422, $this->react('1')->getStatusCode());

        $this->assertEquals([], $this->likedBy());
        $this->assertEquals([], $this->reactions());
    }

    #[Test]
    public function a_like_can_be_removed_with_the_mapped_reaction_after_it_was_disabled()
    {
        $this->permissions(true);
        $this->listenForLikeEvents();

        $this->react('1');
        $this->database()->table('reactions')->where('id', 1)->update(['enabled' => false]);

        $this->assertEquals(200, $this->react('1')->getStatusCode());

        $this->assertEquals([], $this->likedBy());
        $this->assertEquals([], $this->reactions());
        $this->assertEquals(['liked', 'unliked'], $this->dispatched);
    }
}
