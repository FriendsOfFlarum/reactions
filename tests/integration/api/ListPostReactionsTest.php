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

class ListPostReactionsTest extends TestCase
{
    use RetrievesAuthorizedUsers;

    public function setUp(): void
    {
        parent::setUp();

        $this->extension('fof-reactions');

        $this->prepareDatabase([
            'users' => [
                $this->normalUser(),
                ['id' => 3, 'username' => 'Acme', 'email' => 'acme@machine.local', 'is_email_confirmed' => 1, 'password' => '$2y$10$LO59tiT7uggl6Oe23o/O6.utnF6ipngYjvMvaxo1TciKqBttDNKim'],
                ['id' => 4, 'username' => 'Acme2', 'email' => 'acme2@machine.local', 'is_email_confirmed' => 1, 'password' => '$2y$10$LO59tiT7uggl6Oe23o/O6.utnF6ipngYjvMvaxo1TciKqBttDNKim'],
                ['id' => 5, 'username' => 'Acme3', 'email' => 'acme3@machine.local', 'is_email_confirmed' => 1, 'password' => '$2y$10$LO59tiT7uggl6Oe23o/O6.utnF6ipngYjvMvaxo1TciKqBttDNKim'],
                ['id' => 6, 'username' => 'Acme4', 'email' => 'acme4@machine.local', 'is_email_confirmed' => 1, 'password' => '$2y$10$LO59tiT7uggl6Oe23o/O6.utnF6ipngYjvMvaxo1TciKqBttDNKim'],
            ],
            'discussions' => [
                ['id' => 1, 'title' => __CLASS__, 'created_at' => Carbon::now(), 'last_posted_at' => Carbon::now(), 'user_id' => 1, 'first_post_id' => 1, 'comment_count' => 2, 'slug' => 'fof-reactions-tests-integration-api-react-test'],
            ],
            'posts' => [
                ['id' => 1, 'number' => 1, 'discussion_id' => 1, 'created_at' => Carbon::now(), 'user_id' => 1, 'type' => 'comment', 'content' => '<t><p>something</p></t>'],
                ['id' => 3, 'number' => 2, 'discussion_id' => 1, 'created_at' => Carbon::now(), 'user_id' => 2, 'type' => 'comment', 'content' => '<t><p>something</p></t>'],
                ['id' => 5, 'number' => 3, 'discussion_id' => 1, 'created_at' => Carbon::now(), 'user_id' => 3, 'type' => 'discussionRenamed', 'content' => '<t><p>something</p></t>'],
                ['id' => 6, 'number' => 4, 'discussion_id' => 1, 'created_at' => Carbon::now(), 'user_id' => 1, 'type' => 'comment', 'content' => '<t><p>something</p></t>'],
                ['id' => 7, 'number' => 5, 'discussion_id' => 1, 'created_at' => Carbon::now(), 'user_id' => 5, 'type' => 'comment', 'content' => '<t><p>something</p></t>'],
            ],
            'post_reactions' => [
                ['id' => 1, 'post_id' => 1, 'reaction_id' => 1, 'user_id' => 2],
                ['id' => 2, 'post_id' => 1, 'reaction_id' => 1, 'user_id' => 3],
                ['id' => 3, 'post_id' => 1, 'reaction_id' => 2, 'user_id' => 4],
                ['id' => 4, 'post_id' => 1, 'reaction_id' => 4, 'user_id' => 5],
                ['id' => 5, 'post_id' => 1, 'reaction_id' => null, 'user_id' => 6],
            ],
            'post_anonymous_reactions' => [
                ['id' => 1, 'post_id' => 1, 'reaction_id' => 1, 'guest_id' => '1234567'],
                ['id' => 2, 'post_id' => 1, 'reaction_id' => 1, 'guest_id' => 'abfdb'],
                ['id' => 3, 'post_id' => 1, 'reaction_id' => 1, 'guest_id' => '123098'],
                ['id' => 4, 'post_id' => 1, 'reaction_id' => 1, 'guest_id' => 'gd'],
                ['id' => 5, 'post_id' => 1, 'reaction_id' => null, 'guest_id' => 'gsadasdd'],
            ],
            'groups' => [
                ['id' => 5, 'name_singular' => 'Acme', 'name_plural' => 'Acme', 'is_hidden' => 0],
                ['id' => 6, 'name_singular' => 'Acme1', 'name_plural' => 'Acme1', 'is_hidden' => 0],
            ],
            'group_user' => [
                ['user_id' => 1, 'group_id' => 5],
                ['user_id' => 2, 'group_id' => 5],
                ['user_id' => 3, 'group_id' => 5],
                ['user_id' => 4, 'group_id' => 5],
                ['user_id' => 5, 'group_id' => 5],
            ],
            'group_permission' => [
                ['permission' => 'discussion.canSeeReactions', 'group_id' => 5],
            ],
        ]);
    }

    protected function addGuestViewPermission()
    {
        $this->database()->table('group_permission')->insert([
            ['permission' => 'discussion.canSeeReactions', 'group_id' => Group::GUEST_ID],
        ]);
    }

    protected function getReactionsForPost(int $postId = 1, ?int $userId = null): ResponseInterface
    {
        $params = [
            'include' => 'user,reaction',
            'filter'  => [
                'post_id' => $postId,
            ],
        ];

        $response = $this->send(
            $this->request('GET', '/api/post_reactions', [
                'authenticatedAs' => $userId,
            ])->withQueryParams($params)
        );

        return $response;
    }

    #[Test]
    public function guest_cannot_see_reactions_when_permission_not_given_on_a_post_when_guest_reacting_is_off()
    {
        $response = $this->getReactionsForPost();

        $this->assertEquals(200, $response->getStatusCode());

        $response = json_decode($response->getBody()->getContents(), true);

        // Guest without permission sees no reactions (filtered by scope)
        $this->assertEquals(0, count($response['data']));
    }

    #[Test]
    public function guest_can_see_reactions_when_permission_given_on_a_post_when_guest_reacting_is_off()
    {
        $this->addGuestViewPermission();

        $response = $this->getReactionsForPost();

        $this->assertEquals(200, $response->getStatusCode());

        $response = json_decode($response->getBody()->getContents(), true);

        $this->assertEquals(4, count($response['data']));

        $this->assertEquals(1, $response['data'][0]['attributes']['reactionId']);
        $this->assertEquals(1, $response['data'][1]['attributes']['reactionId']);
        $this->assertEquals(2, $response['data'][2]['attributes']['reactionId']);
        $this->assertEquals(4, $response['data'][3]['attributes']['reactionId']);

        $this->assertEquals(2, $response['data'][0]['attributes']['userId']);
        $this->assertEquals(3, $response['data'][1]['attributes']['userId']);
        $this->assertEquals(4, $response['data'][2]['attributes']['userId']);
        $this->assertEquals(5, $response['data'][3]['attributes']['userId']);

        $this->assertEquals(1, $response['data'][0]['attributes']['postId']);
        $this->assertEquals(1, $response['data'][1]['attributes']['postId']);
        $this->assertEquals(1, $response['data'][2]['attributes']['postId']);
        $this->assertEquals(1, $response['data'][3]['attributes']['postId']);

        $this->assertEquals('reactions', $response['data'][0]['relationships']['reaction']['data']['type']);
        $this->assertEquals('reactions', $response['data'][1]['relationships']['reaction']['data']['type']);
        $this->assertEquals('reactions', $response['data'][2]['relationships']['reaction']['data']['type']);
        $this->assertEquals('reactions', $response['data'][3]['relationships']['reaction']['data']['type']);

        $this->assertEquals('users', $response['data'][0]['relationships']['user']['data']['type']);
        $this->assertEquals('users', $response['data'][1]['relationships']['user']['data']['type']);
        $this->assertEquals('users', $response['data'][2]['relationships']['user']['data']['type']);
        $this->assertEquals('users', $response['data'][3]['relationships']['user']['data']['type']);
    }

    #[Test]
    public function guest_can_see_reactions_on_a_post_when_guest_reacting_is_on()
    {
        $this->setting('fof-reactions.anonymousReactions', true);
        $this->addGuestViewPermission();

        $response = $this->getReactionsForPost();

        $this->assertEquals(200, $response->getStatusCode());

        $response = json_decode($response->getBody()->getContents(), true);

        // Only registered user reactions are returned in the API
        // Anonymous reactions are aggregated in the post's reactionCounts attribute
        $this->assertEquals(4, count($response['data']));
    }

    #[Test]
    public function user_with_view_permission_can_see_reactions_on_a_post_when_guest_reacting_is_off()
    {
        $response = $this->getReactionsForPost(userId: 2);

        $this->assertEquals(200, $response->getStatusCode());

        $response = json_decode($response->getBody()->getContents(), true);

        $this->assertEquals(4, count($response['data']));

        $this->assertEquals(1, $response['data'][0]['attributes']['reactionId']);
        $this->assertEquals(1, $response['data'][1]['attributes']['reactionId']);
        $this->assertEquals(2, $response['data'][2]['attributes']['reactionId']);
        $this->assertEquals(4, $response['data'][3]['attributes']['reactionId']);

        $this->assertEquals(2, $response['data'][0]['attributes']['userId']);
        $this->assertEquals(3, $response['data'][1]['attributes']['userId']);
        $this->assertEquals(4, $response['data'][2]['attributes']['userId']);
        $this->assertEquals(5, $response['data'][3]['attributes']['userId']);

        $this->assertEquals(1, $response['data'][0]['attributes']['postId']);
        $this->assertEquals(1, $response['data'][1]['attributes']['postId']);
        $this->assertEquals(1, $response['data'][2]['attributes']['postId']);
        $this->assertEquals(1, $response['data'][3]['attributes']['postId']);

        $this->assertEquals('reactions', $response['data'][0]['relationships']['reaction']['data']['type']);
        $this->assertEquals('reactions', $response['data'][1]['relationships']['reaction']['data']['type']);
        $this->assertEquals('reactions', $response['data'][2]['relationships']['reaction']['data']['type']);
        $this->assertEquals('reactions', $response['data'][3]['relationships']['reaction']['data']['type']);

        $this->assertEquals('users', $response['data'][0]['relationships']['user']['data']['type']);
        $this->assertEquals('users', $response['data'][1]['relationships']['user']['data']['type']);
        $this->assertEquals('users', $response['data'][2]['relationships']['user']['data']['type']);
        $this->assertEquals('users', $response['data'][3]['relationships']['user']['data']['type']);
    }

    #[Test]
    public function user_with_view_permission_can_see_reactions_on_a_post_when_guest_reacting_is_on()
    {
        $this->setting('fof-reactions.anonymousReactions', true);

        $response = $this->getReactionsForPost(userId: 2);

        $this->assertEquals(200, $response->getStatusCode());

        $response = json_decode($response->getBody()->getContents(), true);

        // Only registered user reactions are returned in the API
        // Anonymous reactions are aggregated in the post's reactionCounts attribute
        $this->assertEquals(4, count($response['data']));
    }

    #[Test]
    public function user_without_view_permission_cannot_see_reactions_on_a_post_when_guest_reacting_is_off()
    {
        $response = $this->getReactionsForPost(userId: 6);

        $this->assertEquals(200, $response->getStatusCode());

        $response = json_decode($response->getBody()->getContents(), true);

        // User without permission sees no reactions (filtered by scope)
        $this->assertEquals(0, count($response['data']));
    }

    #[Test]
    public function user_without_view_permission_cannot_see_reactions_on_a_post_when_guest_reacting_is_on()
    {
        $this->setting('fof-reactions.anonymousReactions', true);

        $response = $this->getReactionsForPost(userId: 6);

        $this->assertEquals(200, $response->getStatusCode());

        $response = json_decode($response->getBody()->getContents(), true);

        // User without permission sees no reactions (filtered by scope)
        $this->assertEquals(0, count($response['data']));
    }

    #[Test]
    public function post_reactions_api_only_returns_registered_user_reactions()
    {
        // The /api/post_reactions endpoint should only return registered user reactions,
        // not anonymous reactions. Anonymous reactions are aggregated in the post's
        // reactionCounts attribute for privacy and architectural consistency.
        $this->setting('fof-reactions.anonymousReactions', true);

        // Test with a user who has permission
        $response = $this->getReactionsForPost(userId: 2);
        $this->assertEquals(200, $response->getStatusCode());

        $responseData = json_decode($response->getBody()->getContents(), true);

        // Should return only registered user reactions (4 reactions)
        // Anonymous reactions (from post_anonymous_reactions table) are NOT included
        $this->assertEquals(4, count($responseData['data']));

        // Verify all returned reactions have user_id (not guest_id)
        foreach ($responseData['data'] as $reaction) {
            $this->assertArrayHasKey('userId', $reaction['attributes']);
            $this->assertNotNull($reaction['attributes']['userId']);
        }

        // Test with a user without permission - should return empty results
        $response = $this->getReactionsForPost(userId: 6);
        $this->assertEquals(200, $response->getStatusCode());

        $responseData = json_decode($response->getBody()->getContents(), true);

        // User without permission sees no reactions due to visibility scoping
        $this->assertEquals(0, count($responseData['data']));
    }

    /**
     * What the reactions modal of post 1 loads, for a user who may see who reacted.
     *
     * @return list<array<string, mixed>>
     */
    protected function reactionsInModal(): array
    {
        $response = $this->send(
            $this->request('GET', '/api/post_reactions', ['authenticatedAs' => 2])
                ->withQueryParams(['include' => 'user,reaction', 'filter' => ['post' => '1']])
        );

        $this->assertEquals(200, $response->getStatusCode(), (string) $response->getBody());

        return json_decode((string) $response->getBody(), true)['data'];
    }

    #[Test]
    public function a_reaction_tells_when_it_was_last_changed()
    {
        $this->app();

        // User 2 reacted in 2024 and switched to another reaction in 2026.
        $this->database()->table('post_reactions')->where('id', 1)->update([
            'created_at' => '2024-03-02 18:42:00',
            'updated_at' => '2026-11-14 09:30:00',
        ]);

        $data = $this->reactionsInModal();

        $this->assertEquals(1, $data[0]['id']);
        $this->assertEquals('2026-11-14T09:30:00+00:00', $data[0]['attributes']['reactedAt']);
    }

    #[Test]
    public function reaction_times_are_left_out_when_the_forum_turns_them_off()
    {
        $this->setting('fof-reactions.showReactionTimes', false);

        $data = $this->reactionsInModal();

        $this->assertCount(4, $data);
        $this->assertArrayNotHasKey('reactedAt', $data[0]['attributes']);
    }

    #[Test]
    public function a_reaction_from_before_times_were_recorded_has_no_time()
    {
        $data = $this->reactionsInModal();

        $this->assertArrayHasKey('reactedAt', $data[0]['attributes']);
        $this->assertNull($data[0]['attributes']['reactedAt']);
    }

    #[Test]
    public function reacting_again_after_removing_a_reaction_shows_the_new_time()
    {
        $this->app();

        // User 6 removed the reaction they gave in 2024; the row stays, without a reaction.
        $this->database()->table('post_reactions')->where('id', 5)->update([
            'created_at' => '2024-03-02 18:42:00',
            'updated_at' => '2024-03-05 08:00:00',
        ]);

        $before = Carbon::now()->startOfSecond();

        $response = $this->send($this->request('PATCH', '/api/posts/1', [
            'authenticatedAs' => 6,
            'json'            => ['data' => ['type' => 'posts', 'id' => '1', 'attributes' => ['reaction' => '2']]],
        ]));
        $this->assertEquals(200, $response->getStatusCode(), (string) $response->getBody());

        $data = $this->reactionsInModal();
        $row = array_column($data, null, 'id')[5];

        $this->assertTrue($before->lte(Carbon::parse($row['attributes']['reactedAt'])), $row['attributes']['reactedAt']);
    }
}
