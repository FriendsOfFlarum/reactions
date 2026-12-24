<?php

/*
 * This file is part of fof/reactions.
 *
 * Copyright (c) FriendsOfFlarum.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace FoF\Reactions\Tests\integration\api\messages;

use Carbon\Carbon;
use Flarum\Extend;
use Flarum\Group\Group;
use Flarum\Messages\Dialog;
use Flarum\Messages\DialogMessage;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use Flarum\User\User;
use FoF\Reactions\Messages\Event\DialogMessageWasReacted;
use FoF\Reactions\Messages\Event\DialogMessageWasUnreacted;
use PHPUnit\Framework\Attributes\Test;

class MessageReactionsTest extends TestCase
{
    use RetrievesAuthorizedUsers;

    /** @var list<object> */
    public static array $events = [];

    protected function setUp(): void
    {
        parent::setUp();

        self::$events = [];

        $this->extension('flarum-messages', 'fof-reactions');

        $this->extend(
            (new Extend\Event())
                ->listen(DialogMessageWasReacted::class, fn ($event) => self::$events[] = $event)
                ->listen(DialogMessageWasUnreacted::class, fn ($event) => self::$events[] = $event)
        );

        $this->prepareDatabase([
            User::class => [
                ['id' => 3, 'username' => 'alice', 'email' => 'alice@machine.local', 'is_email_confirmed' => 1],
                ['id' => 4, 'username' => 'bob', 'email' => 'bob@machine.local', 'is_email_confirmed' => 1],
                ['id' => 5, 'username' => 'carol', 'email' => 'carol@machine.local', 'is_email_confirmed' => 1],
                ['id' => 6, 'username' => 'dave', 'email' => 'dave@machine.local', 'is_email_confirmed' => 1],
            ],
            Dialog::class => [
                ['id' => 201, 'type' => 'direct', 'first_message_id' => 201, 'last_message_id' => 203, 'last_message_at' => Carbon::now(), 'created_at' => Carbon::now()->subHour()],
                ['id' => 202, 'type' => 'group', 'first_message_id' => 204, 'last_message_id' => 205, 'last_message_at' => Carbon::now(), 'created_at' => Carbon::now()->subHour()],
            ],
            DialogMessage::class => [
                ['id' => 201, 'dialog_id' => 201, 'user_id' => 4, 'content' => '<t><p>Hi Alice</p></t>', 'number' => 1, 'created_at' => Carbon::now()->subMinutes(30)],
                ['id' => 202, 'dialog_id' => 201, 'user_id' => 3, 'content' => '<t><p>Hi Bob</p></t>', 'number' => 2, 'created_at' => Carbon::now()->subMinutes(20)],
                ['id' => 203, 'dialog_id' => 201, 'user_id' => 3, 'type' => 'renamed', 'content' => '{"name":"Chat"}', 'number' => 3, 'created_at' => Carbon::now()->subMinutes(10)],
                ['id' => 204, 'dialog_id' => 202, 'user_id' => 3, 'content' => '<t><p>Hi all</p></t>', 'number' => 1, 'created_at' => Carbon::now()->subMinutes(10)],
                ['id' => 205, 'dialog_id' => 202, 'user_id' => 5, 'content' => '<t><p>Gone</p></t>', 'number' => 2, 'created_at' => Carbon::now()->subMinutes(5), 'hidden_at' => Carbon::now(), 'hidden_user_id' => 5],
            ],
            'dialog_user' => [
                ['dialog_id' => 201, 'user_id' => 3, 'joined_at' => Carbon::now()->subHour()],
                ['dialog_id' => 201, 'user_id' => 4, 'joined_at' => Carbon::now()->subHour()],
                ['dialog_id' => 202, 'user_id' => 3, 'joined_at' => Carbon::now()->subHour()],
                ['dialog_id' => 202, 'user_id' => 5, 'joined_at' => Carbon::now()->subHour()],
                ['dialog_id' => 202, 'user_id' => 6, 'joined_at' => Carbon::now()->subHour(), 'left_at' => Carbon::now()->subMinutes(5)],
            ],
        ]);
    }

    protected function react(int $messageId, ?int $as, ?int $reactionId = 1): array
    {
        $response = $this->send($this->request(
            $reactionId === null ? 'DELETE' : 'POST',
            "/api/dialog-messages/$messageId/reactions".($reactionId === null ? '' : "/$reactionId"),
            $as ? ['authenticatedAs' => $as] : []
        ));

        return [$response->getStatusCode(), json_decode((string) $response->getBody(), true)];
    }

    /** @return array<int, int> Reaction IDs by user ID. */
    protected function reactions(int $messageId): array
    {
        return $this->database()->table('dialog_message_reactions')
            ->where('dialog_message_id', $messageId)->orderBy('user_id')
            ->pluck('reaction_id', 'user_id')->map(fn ($id) => (int) $id)->all();
    }

    #[Test]
    public function the_conditional_migrations_created_the_table_and_seeded_the_permission(): void
    {
        $this->app();

        $this->assertTrue($this->database()->getSchemaBuilder()->hasTable('dialog_message_reactions'));
        $this->assertTrue($this->database()->table('group_permission')
            ->where('permission', 'dialog.reactMessages')->where('group_id', Group::MEMBER_ID)->exists());
    }

    #[Test]
    public function a_member_can_react_and_sees_it_in_the_response(): void
    {
        [$status, $body] = $this->react(201, 3);

        $this->assertEquals(200, $status, json_encode($body));
        $this->assertEquals([3 => 1], $this->reactions(201));
        $this->assertTrue($body['data']['attributes']['canReact']);
        $this->assertEquals(1, $body['data']['attributes']['userReaction']);
        $this->assertEquals(1, $body['data']['attributes']['reactionCounts'][1]);
    }

    #[Test]
    public function reacting_again_switches_and_events_fire_only_on_change(): void
    {
        $this->react(201, 3, 1);
        $this->react(201, 3, 1);
        [$status, $body] = $this->react(201, 3, 2);

        $this->assertEquals(200, $status, json_encode($body));
        $this->assertEquals([3 => 2], $this->reactions(201));
        $this->assertEquals(0, $body['data']['attributes']['reactionCounts'][1]);
        $this->assertEquals(1, $body['data']['attributes']['reactionCounts'][2]);
        $this->assertCount(2, self::$events);
        $this->assertContainsOnlyInstancesOf(DialogMessageWasReacted::class, self::$events);
    }

    #[Test]
    public function a_member_can_take_their_reaction_back(): void
    {
        $this->react(201, 3);
        [$status, $body] = $this->react(201, 3, null);
        [$again] = $this->react(201, 3, null);

        $this->assertEquals(200, $status, json_encode($body));
        $this->assertEquals(200, $again);
        $this->assertEquals([], $this->reactions(201));
        $this->assertNull($body['data']['attributes']['userReaction']);
        $this->assertCount(2, self::$events);
        $this->assertInstanceOf(DialogMessageWasUnreacted::class, self::$events[1]);
    }

    #[Test]
    public function nobody_outside_the_conversation_can_react_or_see_reactions(): void
    {
        $this->react(201, 3);

        [$outsider] = $this->react(201, 5);
        [$admin] = $this->react(201, 1);
        [$adminUnreact] = $this->react(201, 1, null);

        $this->assertEquals(404, $outsider);
        $this->assertEquals(404, $admin);
        $this->assertEquals(404, $adminUnreact);
        $this->assertEquals([3 => 1], $this->reactions(201));

        $response = $this->send($this->request('GET', '/api/dialog-message-reactions', ['authenticatedAs' => 5])->withQueryParams(['filter' => ['message' => '201']]));
        $this->assertEquals(200, $response->getStatusCode());
        $this->assertEquals([], json_decode((string) $response->getBody(), true)['data']);
    }

    #[Test]
    public function a_guest_cannot_react_or_take_a_reaction_back(): void
    {
        // Past the CSRF check, which a guest without a session never gets through.
        $this->extend(
            (new Extend\Csrf())
                ->exemptRoute('dialog-messages.react')
                ->exemptRoute('dialog-messages.unreact')
        );

        $this->database()->table('dialog_message_reactions')->insert(['dialog_message_id' => 201, 'user_id' => 3, 'reaction_id' => 1]);

        [$react] = $this->react(201, null);
        [$unreact] = $this->react(201, null, null);

        $this->assertEquals(404, $react);
        $this->assertEquals(404, $unreact);
        $this->assertEquals([3 => 1], $this->reactions(201));
    }

    #[Test]
    public function members_see_who_reacted(): void
    {
        $this->setting('fof-reactions.react_own_post', true);

        $this->react(201, 3, 2);
        $this->react(201, 4, 1);

        $response = $this->send($this->request('GET', '/api/dialog-message-reactions', ['authenticatedAs' => 4])
            ->withQueryParams(['filter' => ['message' => '201'], 'include' => 'user,reaction']));

        $this->assertEquals(200, $response->getStatusCode(), (string) $response->getBody());

        $data = json_decode((string) $response->getBody(), true)['data'];
        $this->assertEquals([[3, 2], [4, 1]], array_map(fn ($row) => [$row['attributes']['userId'], $row['attributes']['reactionId']], $data));
    }

    /** @return array<string, mixed> The attributes of Alice's reaction to Bob's message, as Bob sees them. */
    protected function reactionSeenByBob(): array
    {
        $this->react(201, 3);

        $this->database()->table('dialog_message_reactions')->update([
            'created_at' => '2026-03-02 18:42:00',
            'updated_at' => '2026-11-14 09:30:00',
        ]);

        $response = $this->send($this->request('GET', '/api/dialog-message-reactions', ['authenticatedAs' => 4])
            ->withQueryParams(['filter' => ['message' => '201']]));

        $data = json_decode((string) $response->getBody(), true)['data'];
        $this->assertCount(1, $data);

        return $data[0]['attributes'];
    }

    #[Test]
    public function a_message_reaction_tells_when_it_was_last_changed(): void
    {
        $this->assertEquals('2026-11-14T09:30:00+00:00', $this->reactionSeenByBob()['reactedAt']);
    }

    #[Test]
    public function message_reaction_times_are_left_out_when_the_forum_turns_them_off(): void
    {
        $this->setting('fof-reactions.showReactionTimes', false);

        $this->assertArrayNotHasKey('reactedAt', $this->reactionSeenByBob());
    }

    #[Test]
    public function notices_deleted_messages_and_departed_members_cannot_be_reacted_to(): void
    {
        [$notice] = $this->react(203, 4);
        [$hidden] = $this->react(205, 3);
        [$departed] = $this->react(204, 6);

        $this->assertEquals(403, $notice);
        $this->assertEquals(403, $hidden);
        $this->assertEquals(404, $departed);
        $this->assertEquals([], $this->reactions(203) + $this->reactions(205) + $this->reactions(204));
    }

    #[Test]
    public function reacting_needs_the_permission(): void
    {
        $this->app();
        $this->database()->table('group_permission')->where('permission', 'dialog.reactMessages')->delete();

        [$status, $body] = $this->react(201, 3);
        $this->assertEquals(403, $status);

        $this->assertFalse($this->showMessage(201, 3)['canReact']);
    }

    #[Test]
    public function own_messages_cannot_be_reacted_to_by_default(): void
    {
        [$own] = $this->react(202, 3);

        $this->assertEquals(403, $own);
    }

    #[Test]
    public function own_messages_can_be_reacted_to_when_the_setting_allows(): void
    {
        $this->setting('fof-reactions.react_own_post', true);

        [$own] = $this->react(202, 3);

        $this->assertEquals(200, $own);
    }

    #[Test]
    public function reactions_are_shown_when_the_conversation_is_read(): void
    {
        $this->database()->table('dialog_message_reactions')->insert([
            ['dialog_message_id' => 201, 'user_id' => 3, 'reaction_id' => 2],
            ['dialog_message_id' => 202, 'user_id' => 4, 'reaction_id' => 1],
        ]);

        $response = $this->send($this->request('GET', '/api/dialog-messages', ['authenticatedAs' => 4])->withQueryParams(['filter' => ['dialog' => '201']]));
        $this->assertEquals(200, $response->getStatusCode(), (string) $response->getBody());

        $messages = collect(json_decode((string) $response->getBody(), true)['data'])->keyBy('id');

        $this->assertEquals(1, $messages['201']['attributes']['reactionCounts'][2]);
        $this->assertNull($messages['201']['attributes']['userReaction']);
        $this->assertFalse($messages['201']['attributes']['canReact']);
        $this->assertEquals(1, $messages['202']['attributes']['userReaction']);
        $this->assertTrue($messages['202']['attributes']['canReact']);
    }

    protected function showMessage(int $id, int $as): array
    {
        $response = $this->send($this->request('GET', "/api/dialog-messages/$id", ['authenticatedAs' => $as]));

        return json_decode((string) $response->getBody(), true)['data']['attributes'];
    }

    #[Test]
    public function a_disabled_or_unknown_reaction_is_refused(): void
    {
        $this->database()->table('reactions')->where('id', 1)->update(['enabled' => false]);

        [$disabled] = $this->react(201, 3, 1);
        [$unknown] = $this->react(201, 3, 9999);

        $this->assertEquals(422, $disabled);
        $this->assertEquals(422, $unknown);
        $this->assertEquals([], $this->reactions(201));
    }

    #[Test]
    public function the_author_is_alerted_and_the_alert_follows_the_reaction(): void
    {
        $alerts = fn () => $this->database()->table('notifications')
            ->where('type', 'messageReacted')->where('user_id', 4)->where('subject_id', 201)->orderBy('id')
            ->get(['from_user_id', 'data', 'is_deleted'])
            ->map(fn ($row) => [(int) $row->from_user_id, json_decode($row->data, true)['identifier'] ?? null, (bool) $row->is_deleted])
            ->all();

        $this->react(201, 3, 1);
        $first = $this->database()->table('reactions')->where('id', 1)->value('identifier');
        $this->assertEquals([[3, $first, false]], $alerts());

        $this->react(201, 3, 2);
        $second = $this->database()->table('reactions')->where('id', 2)->value('identifier');
        $this->assertEquals([[3, $first, true], [3, $second, false]], $alerts());

        $response = $this->send($this->request('GET', '/api/notifications', ['authenticatedAs' => 4]));
        $this->assertEquals(200, $response->getStatusCode(), (string) $response->getBody());
        $this->assertEquals('messageReacted', json_decode((string) $response->getBody(), true)['data'][0]['attributes']['contentType']);

        $this->react(201, 3, null);
        $this->assertEquals([[3, $first, true], [3, $second, true]], $alerts());

        $this->react(201, 3, 1);
        $this->assertEquals([[3, $first, false], [3, $second, true]], $alerts());
    }

    #[Test]
    public function a_reaction_can_be_taken_back_without_the_permission_to_react(): void
    {
        $this->app();
        $this->database()->table('dialog_message_reactions')->insert(['dialog_message_id' => 201, 'user_id' => 3, 'reaction_id' => 1]);
        $this->database()->table('group_permission')->where('permission', 'dialog.reactMessages')->delete();

        [$status] = $this->react(201, 3, null);

        $this->assertEquals(200, $status);
        $this->assertEquals([], $this->reactions(201));
    }

    #[Test]
    public function the_list_needs_a_message(): void
    {
        $this->database()->table('dialog_message_reactions')->insert(['dialog_message_id' => 201, 'user_id' => 3, 'reaction_id' => 1]);

        $response = $this->send($this->request('GET', '/api/dialog-message-reactions', ['authenticatedAs' => 4]));

        $this->assertEquals(200, $response->getStatusCode(), (string) $response->getBody());
        $this->assertEquals([], json_decode((string) $response->getBody(), true)['data']);
    }

    #[Test]
    public function a_reaction_id_that_is_not_a_key_is_refused(): void
    {
        foreach (['1.9', '99999999999999999999', 'x'] as $id) {
            $response = $this->send($this->request('POST', "/api/dialog-messages/201/reactions/$id", ['authenticatedAs' => 3]));

            $this->assertEquals(422, $response->getStatusCode(), $id.': '.$response->getBody());
        }

        $this->assertEquals([], $this->reactions(201));
    }

    #[Test]
    public function deleting_the_message_withdraws_the_alert_and_restoring_brings_back_the_current_one(): void
    {
        $alerts = fn () => $this->database()->table('notifications')->where('type', 'messageReacted')->where('subject_id', 201)->orderBy('id')
            ->pluck('is_deleted')->map(fn ($deleted) => (bool) $deleted)->all();

        $this->react(201, 3, 1);
        $this->react(201, 3, 2);
        $this->assertEquals([true, false], $alerts());

        $hide = fn (bool $hidden) => $this->send($this->request('PATCH', '/api/dialog-messages/201', [
            'authenticatedAs' => 1,
            'json'            => ['data' => ['type' => 'dialog-messages', 'id' => '201', 'attributes' => ['isHidden' => $hidden]]],
        ]));

        $this->database()->table('dialog_user')->insert(['dialog_id' => 201, 'user_id' => 1, 'joined_at' => Carbon::now()]);

        $response = $hide(true);
        $this->assertEquals(200, $response->getStatusCode(), (string) $response->getBody());
        $this->assertEquals([true, true], $alerts());

        $response = $hide(false);
        $this->assertEquals(200, $response->getStatusCode(), (string) $response->getBody());
        $this->assertEquals([true, false], $alerts());
    }
}
