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

use Carbon\Carbon;
use Flarum\Extend;
use Flarum\Group\Group;
use Flarum\Post\Post;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use FoF\Reactions\Event\PostWasReacted;
use FoF\Reactions\Event\PostWasUnreacted;
use FoF\Reactions\PostAnonymousReaction;
use FoF\Reactions\PostReaction;
use Illuminate\Database\Eloquent\Builder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;

class ReactTest extends TestCase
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
            'groups' => [
                ['id' => 5, 'name_singular' => 'Acme', 'name_plural' => 'Acme', 'is_hidden' => 0],
                ['id' => 6, 'name_singular' => 'Acme1', 'name_plural' => 'Acme1', 'is_hidden' => 0],
            ],
            'group_user' => [
                ['user_id' => 1, 'group_id' => 5],
                ['user_id' => 2, 'group_id' => 5],
                ['user_id' => 3, 'group_id' => 5],
                ['user_id' => 4, 'group_id' => 5],
                ['user_id' => 6, 'group_id' => 5],
                ['user_id' => 6, 'group_id' => Group::MODERATOR_ID],
            ],
            'group_permission' => [
                ['permission' => 'discussion.deleteReactionsPosts', 'group_id' => Group::MODERATOR_ID],
            ],
        ]);
    }

    protected function rewriteDefaultPermissionsAfterBoot()
    {
        $this->database()->table('group_permission')->where('permission', 'discussion.reactPosts')->delete();
        $this->database()->table('group_permission')->insert(['permission' => 'discussion.reactPosts', 'group_id' => 5]);
    }

    #[Test]
    public function a_guest_can_react_and_unreact_while_realtime_is_enabled()
    {
        $this->extension('flarum-realtime');
        $this->setting('fof-reactions.anonymousReactions', true);

        $request = $this->requestWithCsrfToken($this->request('PATCH', '/api/posts/1'));

        // The same reaction again, from the same session, takes it back.
        foreach ([1, 0] as $count) {
            $response = $this->send($this->requestWithJsonBody($request, ['data' => ['attributes' => ['reaction' => '1']]]));

            $this->assertEquals(200, $response->getStatusCode(), (string) $response->getBody());
            $this->assertEquals($count, json_decode((string) $response->getBody(), true)['data']['attributes']['reactionCounts'][1]);
        }
    }

    #[Test]
    #[DataProvider('allowedUsersToReact')]
    public function can_react_to_a_post_if_allowed(int $postId, ?int $authenticatedAs, int $reactionId, string $message, ?bool $canReactOwnPost = null, ?bool $guestReactionsEnabled = null)
    {
        if (!is_null($canReactOwnPost)) {
            $this->setting('fof-reactions.react_own_post', $canReactOwnPost);
        }

        if (!is_null($guestReactionsEnabled)) {
            $this->setting('fof-reactions.anonymousReactions', $guestReactionsEnabled);
        }

        $this->rewriteDefaultPermissionsAfterBoot();

        $response = $this->sendReactRequest($postId, $reactionId, $authenticatedAs);
        $statusCode = $response->getStatusCode();

        if ($statusCode !== 200) {
            $body = json_decode((string) $response->getBody(), true);
            print_r($message);
            print_r($body);
        }

        $this->assertEquals(200, $statusCode);

        $body = json_decode((string) $response->getBody(), true);

        $this->assertEquals(1, $body['data']['attributes']['reactionCounts'][$reactionId], $message);

        if ($authenticatedAs) {
            $postReaction = PostReaction::query()->where('post_id', $postId)->where('user_id', $authenticatedAs)->first();
            $this->assertNotNull($postReaction, 'Reaction was not saved to database');
            $this->assertEquals($postId, $postReaction->post_id);
            $this->assertEquals($authenticatedAs, $postReaction->user_id);
            $this->assertEquals($reactionId, $postReaction->reaction_id);
            $this->assertNotNull($postReaction->created_at, 'Created at timestamp not set');
            $this->assertNotNull($postReaction->updated_at, 'Updated at timestamp not set');
        } else {
            $postReaction = PostAnonymousReaction::query()->where('post_id', $postId)->where('reaction_id', $reactionId)->first();
            $this->assertNotNull($postReaction, 'Anonymous reaction was not saved to database');
            $this->assertEquals($postId, $postReaction->post_id);
            $this->assertEquals($reactionId, $postReaction->reaction_id);
            $this->assertNotNull($postReaction->created_at, 'Created at timestamp not set');
            $this->assertNotNull($postReaction->updated_at, 'Updated at timestamp not set');
            $this->assertNotNull($postReaction->guest_id, 'Guest ID not set');
            $this->assertNotEmpty($postReaction->guest_id, 'Guest ID not set');
        }
    }

    #[Test]
    #[DataProvider('unallowedUsersToReact')]
    public function cannot_react_to_a_post_if_not_allowed(int $postId, ?int $authenticatedAs, int $reactionId, string $message, ?bool $canReactOwnPost = null, ?bool $guestReactionsEnabled = null)
    {
        if (!is_null($canReactOwnPost)) {
            $this->setting('fof-reactions.react_own_post', $canReactOwnPost);
        }

        if (!is_null($guestReactionsEnabled)) {
            $this->setting('fof-reactions.anonymousReactions', $guestReactionsEnabled);
        }

        $this->rewriteDefaultPermissionsAfterBoot();

        $response = $this->sendReactRequest($postId, $reactionId, $authenticatedAs);

        $this->assertEquals(403, $response->getStatusCode(), $message);

        if ($authenticatedAs) {
            $postReaction = PostReaction::query()->where('post_id', $postId)->where('user_id', $authenticatedAs)->first();
            $this->assertNull($postReaction, 'Reaction was saved to database');
        } else {
            $postReaction = PostAnonymousReaction::query()->where('post_id', $postId)->where('reaction_id', $reactionId)->first();
            $this->assertNull($postReaction, 'Anonymous reaction was saved to database');
        }
    }

    public static function allowedUsersToReact(): array
    {
        return [
            // [$postId, $authAs, $reactionId, $message, $canReactOwnPost, $guestReactionsEnabled]
            [1, 1, 1, 'Admin can react any post when anypost enabled', true],
            [1, 3, 1, 'User with permission can react other posts'],
            [5, 3, 1, 'User with permission can react own post when anypost enabled', true],
            [1, null, 1, 'Guest can react when feature enabled', null, true],
            [1, 4, 2, 'User with permission can react when guest reacting is also enabled', false, true],
            [5, 4, 1, 'User with permission can react own post when anypost and guest reacting enabled', true, true],
        ];
    }

    public static function unallowedUsersToReact(): array
    {
        return [
            // [$postId, $authAs, $reactionId, $message, $canReactOwnPost, $guestReactionsEnabled]
            [1, 1, 1, 'Admin cannot react own post by default'],
            [5, 3, 1, 'User with permission cannot react own post by default'],
            [1, null, 1, 'Guests cannot react by default'],
            [1, null, 1, 'Guests cannot react when setting off', null, false],
            [1, 5, 3, 'User without permission cannot react any post'],
            [5, 5, 3, 'User without permission cannot react own post'],
            [5, 5, 3, 'User without permission cannot react own post when own post enabled', true],
            [5, 5, 3, 'User without permission cannot react own post when own post and guest reacting enabled', true, true],
            [5, 3, 3, 'User with permission cannot react own post if setting off', false],
            [1, 1, 3, 'Admin cannot like own post if setting off', false],
        ];
    }

    protected function sendReactRequest(int $postId, int $reactionId, ?int $authenticatedAs = null): ResponseInterface
    {
        if (!isset($authenticatedAs)) {
            $initial = $this->send(
                $this->request('GET', '/')
            );

            $token = $initial->getHeaderLine('X-CSRF-Token');
        }

        $request = $this->request('PATCH', "/api/posts/$postId", [
            'authenticatedAs' => $authenticatedAs,
            'cookiesFrom'     => $initial ?? null,
            'json'            => [
                'data' => [
                    'id'         => (string) $postId,
                    'type'       => 'posts',
                    'attributes' => [
                        'reaction' => (string) $reactionId,
                    ],
                ],
            ],
        ]);

        if (!isset($authenticatedAs)) {
            $request = $request->withHeader('X-CSRF-Token', $token);
        }

        return $this->send($request);
    }

    protected function sendUnreactRequest(int $postId, ?int $authenticatedAs = null): ResponseInterface
    {
        if (!isset($authenticatedAs)) {
            $initial = $this->send(
                $this->request('GET', '/')
            );

            $token = $initial->getHeaderLine('X-CSRF-Token');
        }

        $request = $this->request('PATCH', "/api/posts/$postId", [
            'authenticatedAs' => $authenticatedAs,
            'cookiesFrom'     => $initial ?? null,
            'json'            => [
                'data' => [
                    'id'         => (string) $postId,
                    'type'       => 'posts',
                    'attributes' => [
                        'reaction' => null,
                    ],
                ],
            ],
        ]);

        if (!isset($authenticatedAs)) {
            $request = $request->withHeader('X-CSRF-Token', $token);
        }

        return $this->send($request);
    }

    protected function disableReactionId(int $reactionId): void
    {
        $this->database()->table('reactions')->where('id', $reactionId)->update(['enabled' => false]);
    }

    #[Test]
    public function user_cannot_react_to_a_post_if_reaction_disabled()
    {
        $this->disableReactionId(1);

        $response = $this->sendReactRequest(1, 1, 3);

        $this->assertEquals(422, $response->getStatusCode());

        $body = json_decode((string) $response->getBody(), true);

        // check the error pointer
        $this->assertEquals('/data/attributes/reaction', $body['errors'][0]['source']['pointer']);

        $postReaction = PostReaction::query()->where('post_id', 1)->where('user_id', 3)->first();
        $this->assertNull($postReaction, 'Reaction was saved to database');
    }

    #[Test]
    public function guest_cannot_react_to_a_post_when_feature_is_enabled_but_reaction_disabled()
    {
        $this->setting('fof-reactions.anonymousReactions', true);
        $this->disableReactionId(1);

        $response = $this->sendReactRequest(1, 1);

        $this->assertEquals(422, $response->getStatusCode());

        $body = json_decode((string) $response->getBody(), true);

        // check the error pointer
        $this->assertEquals('/data/attributes/reaction', $body['errors'][0]['source']['pointer']);

        $postReaction = PostAnonymousReaction::query()->where('post_id', 1)->where('reaction_id', 1)->first();
        $this->assertNull($postReaction, 'Anonymous reaction was saved to database');
    }

    #[Test]
    #[DataProvider('deleteSpecificPostReactionUsersData')]
    public function user_can_delete_own_post_reaction_by_id(int $reactionAs, ?int $authAs, string $message, int $statusCode)
    {
        $this->sendReactRequest(1, 1, $reactionAs);

        $postReaction = PostReaction::query()->where('post_id', 1)->where('user_id', $reactionAs)->first();

        $this->assertNotNull($postReaction, "Reaction was not saved to database -- unable to react as user $reactionAs");

        if (is_null($authAs)) {
            $initial = $this->send(
                $this->request('GET', '/')
            );

            $token = $initial->getHeaderLine('X-CSRF-Token');
        }

        $request = $this->request('DELETE', "/api/posts/1/reactions/specific/{$postReaction->id}", [
            'authenticatedAs' => $authAs,
            'cookiesFrom'     => $initial ?? null,
        ]);

        if (is_null($authAs)) {
            $request = $request->withHeader('X-CSRF-Token', $token);
        }

        $response = $this->send($request);

        $this->assertEquals($statusCode, $response->getStatusCode(), $message);

        if ($statusCode === 204) {
            $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        }

        $postReaction->refresh();

        if ($statusCode === 204) {
            $this->assertFalse($postReaction->exists(), 'Reaction was not deleted from database');
        } else {
            $this->assertTrue($postReaction->exists(), 'Reaction should not have been deleted from database');
        }
    }

    public static function deleteSpecificPostReactionUsersData()
    {
        return [
            // [$reactionAs, $authAs, $message, $statusCode]
            [3, 1, 'Admin can delete any post reaction', 204],
            [2, 6, 'User with permission can delete other post reaction', 204],
            [5, 5, 'User with permission can delete own post reaction', 204],
            [5, 4, 'User without permission cannot delete other post reaction', 403],
            [3, null, 'Guest cannot delete any post reaction', 403],
        ];
    }

    #[Test]
    public function user_with_permission_can_react_and_is_converted_to_like_when_likes_is_enabled()
    {
        $this->extension('flarum-likes');
        $this->setting('fof-reactions.convertToLike', 'thumbsup');

        $response = $this->sendReactRequest(1, 1, 3);

        $this->assertEquals(200, $response->getStatusCode());

        $body = json_decode((string) $response->getBody(), true);

        $this->assertEquals(0, $body['data']['attributes']['reactionCounts'][1]);

        $likes = Post::query()->where('id', 1)->first()->likes()->get();

        $this->assertCount(1, $likes);

        $this->assertTrue($likes->contains(3), 'User is in the collection of users who liked the post');
    }

    #[Test]
    public function user_with_permission_can_react_and_not_have_it_converted_to_a_like()
    {
        $this->extension('flarum-likes');
        $this->setting('fof-reactions.convertToLike', 'thumbsup');

        $response = $this->sendReactRequest(1, 2, 3);

        $this->assertEquals(200, $response->getStatusCode());

        $body = json_decode((string) $response->getBody(), true);

        $this->assertEquals(1, $body['data']['attributes']['reactionCounts'][2]);

        $likes = Post::query()->where('id', 1)->first()->likes()->get();

        $this->assertCount(0, $likes);
    }

    #[Test]
    public function empty_string_as_convert_like_setting_does_nothing()
    {
        $this->extension('flarum-likes');
        $this->setting('fof-reactions.convertToLike', '');

        $response = $this->sendReactRequest(1, 1, 3);

        $this->assertEquals(200, $response->getStatusCode());

        $body = json_decode((string) $response->getBody(), true);

        $this->assertEquals(1, $body['data']['attributes']['reactionCounts'][1]);

        $likes = Post::query()->where('id', 1)->first()->likes()->get();

        $this->assertCount(0, $likes);
    }

    #[Test]
    public function user_can_unreact_by_sending_null_reaction()
    {
        $this->rewriteDefaultPermissionsAfterBoot();

        // First react
        $response = $this->sendReactRequest(3, 1, 3);
        $this->assertEquals(200, $response->getStatusCode());

        $postReaction = PostReaction::query()->where('post_id', 3)->where('user_id', 3)->first();
        $this->assertNotNull($postReaction);
        $this->assertEquals(1, $postReaction->reaction_id);

        // Then unreact via null
        $response = $this->sendUnreactRequest(3, 3);
        $this->assertEquals(200, $response->getStatusCode());

        $body = json_decode((string) $response->getBody(), true);
        $this->assertEquals(0, $body['data']['attributes']['reactionCounts'][1]);
        $this->assertNull($body['data']['attributes']['userReaction']);

        $postReaction->refresh();
        $this->assertNull($postReaction->reaction_id, 'Reaction id should be nulled out after unreact');
    }

    #[Test]
    public function user_can_unreact_by_sending_same_reaction_again()
    {
        $this->rewriteDefaultPermissionsAfterBoot();

        // React
        $response = $this->sendReactRequest(3, 1, 3);
        $this->assertEquals(200, $response->getStatusCode());

        // Send same reaction again — should toggle off
        $response = $this->sendReactRequest(3, 1, 3);
        $this->assertEquals(200, $response->getStatusCode());

        $body = json_decode((string) $response->getBody(), true);
        $this->assertEquals(0, $body['data']['attributes']['reactionCounts'][1]);
        $this->assertNull($body['data']['attributes']['userReaction']);
    }

    #[Test]
    public function unreacting_an_already_removed_reaction_does_not_dispatch_unreacted_again()
    {
        $unreacted = 0;

        $this->extend(
            (new Extend\Event())->listen(PostWasUnreacted::class, function () use (&$unreacted) {
                $unreacted++;
            })
        );

        $this->rewriteDefaultPermissionsAfterBoot();

        $this->assertEquals(200, $this->sendReactRequest(3, 1, 3)->getStatusCode());
        $this->assertEquals(200, $this->sendUnreactRequest(3, 3)->getStatusCode());
        $this->assertEquals(200, $this->sendUnreactRequest(3, 3)->getStatusCode());

        $this->assertSame(1, $unreacted);
    }

    #[Test]
    #[DataProvider('lostInsertRaceData')]
    public function a_reaction_that_loses_the_insert_race_reuses_the_existing_row(int $racingReactionId, int $expectedDispatches)
    {
        $reacted = 0;

        $this->extend(
            (new Extend\Event())->listen(PostWasReacted::class, function () use (&$reacted) {
                $reacted++;
            })
        );

        $this->rewriteDefaultPermissionsAfterBoot();

        // Stands in for a concurrent request: the first post_reactions lookup misses, and the actor's row
        // is inserted straight after it. That is before the insert's savepoint opens, so the row survives
        // the failed insert, as a row committed by another request would.
        $raced = false;
        PostReaction::addGlobalScope('race', function (Builder $query) use (&$raced, $racingReactionId) {
            if ($raced) {
                return;
            }

            $raced = true;

            $query->getConnection()->table('post_reactions')->insert([
                'post_id'     => 3,
                'user_id'     => 3,
                'reaction_id' => $racingReactionId,
                'created_at'  => Carbon::now(),
                'updated_at'  => Carbon::now(),
            ]);

            $query->whereRaw('1 = 0');
        });

        $response = $this->sendReactRequest(3, 1, 3);

        $this->assertEquals(200, $response->getStatusCode());

        $postReactions = PostReaction::query()->where('post_id', 3)->where('user_id', 3)->get();
        $this->assertCount(1, $postReactions, 'The losing insert must not leave a duplicate row');
        $this->assertEquals(1, $postReactions->first()->reaction_id);

        $body = json_decode((string) $response->getBody(), true);
        $this->assertEquals(1, $body['data']['attributes']['reactionCounts'][1]);
        $this->assertSame($expectedDispatches, $reacted);
    }

    public static function lostInsertRaceData(): array
    {
        return [
            // [$racingReactionId, $expectedDispatches]
            'racing request saved the same reaction' => [1, 0],
            'racing request saved another reaction'  => [2, 1],
        ];
    }

    #[Test]
    public function guest_can_unreact_by_sending_null_reaction_when_anonymous_reactions_enabled()
    {
        $this->setting('fof-reactions.anonymousReactions', true);

        // First react as guest
        $initial = $this->send($this->request('GET', '/'));
        $token = $initial->getHeaderLine('X-CSRF-Token');

        $reactRequest = $this->request('PATCH', '/api/posts/3', [
            'cookiesFrom' => $initial,
            'json'        => [
                'data' => [
                    'id'         => '3',
                    'type'       => 'posts',
                    'attributes' => ['reaction' => '1'],
                ],
            ],
        ])->withHeader('X-CSRF-Token', $token);

        $response = $this->send($reactRequest);
        $this->assertEquals(200, $response->getStatusCode());

        $body = json_decode((string) $response->getBody(), true);
        $this->assertEquals(1, $body['data']['attributes']['reactionCounts'][1]);

        // Now unreact via null, reusing same session
        $unreactRequest = $this->request('PATCH', '/api/posts/3', [
            'cookiesFrom' => $initial,
            'json'        => [
                'data' => [
                    'id'         => '3',
                    'type'       => 'posts',
                    'attributes' => ['reaction' => null],
                ],
            ],
        ])->withHeader('X-CSRF-Token', $token);

        $response = $this->send($unreactRequest);
        $this->assertEquals(200, $response->getStatusCode());

        $body = json_decode((string) $response->getBody(), true);
        $this->assertEquals(0, $body['data']['attributes']['reactionCounts'][1]);
    }
}
