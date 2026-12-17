<?php

/*
 * This file is part of fof/reactions.
 *
 * Copyright (c) FriendsOfFlarum.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace FoF\Reactions\Tests\Integration\Api;

use Carbon\Carbon;
use Flarum\Group\Group;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;

/**
 * Who reacted to a post is listed only where the discussion's canSeeReactions attribute allows it.
 */
class TagScopedReactionVisibilityTest extends TestCase
{
    use RetrievesAuthorizedUsers;

    public function setUp(): void
    {
        parent::setUp();

        $this->extension('flarum-tags', 'fof-reactions');

        $discussion = fn (int $id) => ['id' => $id, 'title' => "Discussion $id", 'created_at' => Carbon::now(), 'last_posted_at' => Carbon::now(), 'user_id' => 2, 'first_post_id' => $id, 'comment_count' => 1, 'slug' => "discussion-$id"];
        $post = fn (int $id) => ['id' => $id, 'number' => 1, 'discussion_id' => $id, 'created_at' => Carbon::now(), 'user_id' => 2, 'type' => 'comment', 'content' => '<t><p>something</p></t>'];

        $this->prepareDatabase([
            'users' => [
                $this->normalUser(),
                ['id' => 3, 'username' => 'Acme', 'email' => 'acme@machine.local', 'is_email_confirmed' => 1, 'password' => '$2y$10$LO59tiT7uggl6Oe23o/O6.utnF6ipngYjvMvaxo1TciKqBttDNKim'],
            ],
            'tags' => [
                ['id' => 1, 'name' => 'Open', 'slug' => 'open', 'position' => 0],
                ['id' => 2, 'name' => 'Restricted', 'slug' => 'restricted', 'position' => 1, 'is_restricted' => true],
                ['id' => 3, 'name' => 'Restricted with reactions', 'slug' => 'restricted-with-reactions', 'position' => 2, 'is_restricted' => true],
            ],
            // 1: untagged, 2: open tag, 3: restricted tag that may be viewed, 4: restricted tag that grants reactions,
            // 5: open tag and the granting tag, 6: both restricted tags.
            'discussions'    => array_map($discussion, range(1, 6)),
            'discussion_tag' => [
                ['discussion_id' => 2, 'tag_id' => 1],
                ['discussion_id' => 3, 'tag_id' => 2],
                ['discussion_id' => 4, 'tag_id' => 3],
                ['discussion_id' => 5, 'tag_id' => 1],
                ['discussion_id' => 5, 'tag_id' => 3],
                ['discussion_id' => 6, 'tag_id' => 2],
                ['discussion_id' => 6, 'tag_id' => 3],
            ],
            'posts'            => array_map($post, range(1, 6)),
            'post_reactions'   => array_map(fn (int $id) => ['id' => $id, 'post_id' => $id, 'reaction_id' => 1, 'user_id' => 3], range(1, 6)),
            'group_permission' => [
                ['permission' => 'tag2.viewForum', 'group_id' => Group::MEMBER_ID],
                ['permission' => 'tag3.viewForum', 'group_id' => Group::MEMBER_ID],
                ['permission' => 'tag3.discussion.canSeeReactions', 'group_id' => Group::MEMBER_ID],
            ],
        ]);
    }

    protected function grantGlobally(): void
    {
        $this->database()->table('group_permission')->insert(['permission' => 'discussion.canSeeReactions', 'group_id' => Group::MEMBER_ID]);
    }

    protected function list(array $filter = [], ?int $authenticatedAs = 2): ResponseInterface
    {
        return $this->send(
            $this->request('GET', '/api/post_reactions', ['authenticatedAs' => $authenticatedAs])
                ->withQueryParams($filter ? ['filter' => $filter] : [])
        );
    }

    protected function listedPosts(array $filter = [], ?int $authenticatedAs = 2): array
    {
        $response = $this->list($filter, $authenticatedAs);

        $this->assertEquals(200, $response->getStatusCode(), (string) $response->getBody());

        $posts = array_map(
            fn (array $item) => (int) $item['relationships']['post']['data']['id'],
            json_decode((string) $response->getBody(), true)['data']
        );
        sort($posts);

        return $posts;
    }

    protected function discussionsAllowingReactions(int $authenticatedAs = 2): array
    {
        $allowed = [];

        foreach (range(1, 6) as $id) {
            $response = $this->send($this->request('GET', "/api/discussions/$id", ['authenticatedAs' => $authenticatedAs]));

            $this->assertEquals(200, $response->getStatusCode(), (string) $response->getBody());

            if (json_decode((string) $response->getBody(), true)['data']['attributes']['canSeeReactions'] ?? false) {
                $allowed[] = $id;
            }
        }

        return $allowed;
    }

    #[Test]
    public function with_the_global_permission_reactions_are_listed_except_in_restricted_tags_that_do_not_grant_it()
    {
        $this->grantGlobally();

        $this->assertEquals([1, 2, 4, 5], $this->discussionsAllowingReactions());
        $this->assertEquals([1, 2, 4, 5], $this->listedPosts());
    }

    #[Test]
    public function without_the_global_permission_reactions_are_listed_only_in_restricted_tags_that_grant_it()
    {
        $this->assertEquals([4, 5], $this->discussionsAllowingReactions());
        $this->assertEquals([4, 5], $this->listedPosts());
    }

    #[Test]
    public function a_post_in_a_restricted_tag_that_grants_it_lists_its_reactions()
    {
        $this->assertEquals([4], $this->listedPosts(['post' => '4']));
    }

    #[Test]
    public function a_post_in_a_restricted_tag_that_does_not_grant_it_is_refused()
    {
        $this->grantGlobally();

        $this->assertEquals(403, $this->list(['post' => '3'])->getStatusCode());
    }

    #[Test]
    public function an_untagged_post_lists_its_reactions_with_the_global_permission()
    {
        $this->grantGlobally();

        $this->assertEquals([1], $this->listedPosts(['post' => '1']));
    }

    #[Test]
    public function a_post_in_an_open_tag_lists_its_reactions_with_the_global_permission()
    {
        $this->grantGlobally();

        $this->assertEquals([2], $this->listedPosts(['post' => '2']));
    }

    #[Test]
    public function a_guest_granted_the_permission_only_in_a_tag_sees_reactions_only_there()
    {
        $this->database()->table('group_permission')->insert([
            ['permission' => 'tag3.viewForum', 'group_id' => Group::GUEST_ID],
            ['permission' => 'tag3.discussion.canSeeReactions', 'group_id' => Group::GUEST_ID],
        ]);

        $this->assertEquals([4, 5], $this->listedPosts([], null));
    }

    #[Test]
    public function an_admin_sees_every_reaction()
    {
        $this->assertEquals([1, 2, 3, 4, 5, 6], $this->listedPosts([], 1));
    }
}
