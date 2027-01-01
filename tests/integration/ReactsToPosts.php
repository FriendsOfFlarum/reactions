<?php

/*
 * This file is part of fof/reactions.
 *
 * Copyright (c) FriendsOfFlarum.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace FoF\Reactions\Tests\integration;

use Carbon\Carbon;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Psr\Http\Message\ResponseInterface;

trait ReactsToPosts
{
    use RetrievesAuthorizedUsers;

    /**
     * A discussion by user 2, with user 3 to react to its first post.
     */
    protected function prepareDiscussion(): void
    {
        $this->prepareDatabase([
            'users' => [
                $this->normalUser(),
                ['id' => 3, 'username' => 'Acme', 'email' => 'acme@machine.local', 'is_email_confirmed' => 1, 'password' => '$2y$10$LO59tiT7uggl6Oe23o/O6.utnF6ipngYjvMvaxo1TciKqBttDNKim'],
            ],
            'discussions' => [
                ['id' => 1, 'title' => 'Reactions', 'created_at' => Carbon::now(), 'last_posted_at' => Carbon::now(), 'user_id' => 2, 'first_post_id' => 1, 'comment_count' => 1, 'slug' => 'reactions'],
            ],
            'posts' => [
                ['id' => 1, 'number' => 1, 'discussion_id' => 1, 'created_at' => Carbon::now(), 'user_id' => 2, 'type' => 'comment', 'content' => '<t><p>something</p></t>'],
            ],
        ]);
    }

    protected function react(?string $reactionId, ?int $authenticatedAs = 3, int $postId = 1): ResponseInterface
    {
        if ($authenticatedAs === null) {
            $initial = $this->send($this->request('GET', '/'));
        }

        $request = $this->request('PATCH', "/api/posts/$postId", [
            'authenticatedAs' => $authenticatedAs,
            'cookiesFrom'     => $initial ?? null,
            'json'            => ['data' => ['type' => 'posts', 'id' => (string) $postId, 'attributes' => ['reaction' => $reactionId]]],
        ]);

        if (isset($initial)) {
            $request = $request->withHeader('X-CSRF-Token', $initial->getHeaderLine('X-CSRF-Token'));
        }

        return $this->send($request);
    }

    protected function reactions(string $table = 'post_reactions', int $postId = 1): array
    {
        return $this->database()->table($table)->where('post_id', $postId)->whereNotNull('reaction_id')->pluck('reaction_id')->map(fn ($id) => (int) $id)->all();
    }
}
