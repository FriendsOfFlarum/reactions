<?php

/*
 * This file is part of fof/reactions.
 *
 * Copyright (c) FriendsOfFlarum.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace FoF\Reactions;

use Flarum\Api\Context;
use Flarum\Api\Schema;
use Flarum\Extension\ExtensionManager;
use Flarum\Foundation\ValidationException;
use Flarum\Likes\Event\PostWasLiked;
use Flarum\Likes\Event\PostWasUnliked;
use Flarum\Locale\TranslatorInterface;
use Flarum\Post\Post;
use Flarum\Settings\SettingsRepositoryInterface;
use Flarum\User\User;
use FoF\Gamification\Api\PostResourceFields as GamificationPostFields;
use FoF\Gamification\Vote;
use FoF\Reactions\Event\PostWasReacted;
use FoF\Reactions\Event\PostWasUnreacted;
use FoF\Reactions\Event\WillReactToPost;
use Illuminate\Contracts\Events\Dispatcher;

class PostResourceFields
{
    public function __construct(
        protected SettingsRepositoryInterface $settings,
        protected Dispatcher $events,
        protected ExtensionManager $extensions,
        protected TranslatorInterface $translator,
        protected ReactionCountResolver $resolver
    ) {
    }

    public function __invoke(): array
    {
        return [
            Schema\Boolean::make('canReact')
                ->get(fn (Post $post, Context $context) => $context->getActor()->can('react', $post)),
            Schema\Boolean::make('canDeletePostReactions')
                ->get(fn (Post $post, Context $context) => $context->getActor()->can('deleteReactions', $post)),
            Schema\Arr::make('reactionCounts')
                ->get(fn (Post $post, Context $context) => $this->resolver->deferCounts($post->id, $context->request)),
            Schema\Number::make('userReaction')
                ->get(fn (Post $post, Context $context) => $this->resolver->deferUserReaction($post->id, $context->getActor(), $context->request)),

            Schema\Str::make('reaction')
                ->hidden()
                ->nullable()
                ->writableOnUpdate()
                ->save($this->setReaction(...)),
        ];
    }

    protected function setReaction(Post $post, ?string $reactionId, Context $context): void
    {
        if ($post->exists) {
            $actor = $context->getActor();

            $actor->assertCan('react', $post);

            $reaction = !is_null($reactionId) ? Reaction::where('id', $reactionId)->first() : null;

            if ($reaction) {
                $this->events->dispatch(new WillReactToPost($post, $actor, $reaction));
            }

            $likes = $this->extensions->isEnabled('flarum-likes');

            // The actor's one row for this post, backed by a unique index on these columns.
            $key = $actor->isGuest()
                ? ['post_id' => $post->id, 'guest_id' => $context->request->getAttribute('session')?->getId()]
                : ['post_id' => $post->id, 'user_id' => $actor->id];

            $query = $actor->isGuest() ? PostAnonymousReaction::query() : PostReaction::query();

            /** @var PostReaction|PostAnonymousReaction|null $postReaction */
            $postReaction = (clone $query)->where($key)->first();

            // Choosing the plain reaction they already have removes it, even where it is mapped to a vote.
            $vote = $reaction && $postReaction?->reaction_id != $reaction->id ? $this->voteFor($reaction, $post, $actor) : null;

            if ($vote) {
                if ($this->castVote($vote, $reaction, $post, $actor)) {
                    $this->removeReaction($postReaction, $post, $actor);
                }
            } elseif ($likes && $reaction && $reaction->identifier == $this->settings->get('fof-reactions.convertToLike') && !$actor->isGuest() && $actor->can('like', $post)) {
                // Only a registered user who may like the post gets a like; anyone else gets the plain
                // reaction below. Guests are checked separately because they can be granted the like
                // permission, but a like needs a user id. Choosing the mapped reaction again unlikes, as it would unreact.
                /** @phpstan-ignore-next-line */
                $liked = $post->likes()->where('user_id', $actor->id)->exists();

                if ($liked) {
                    /** @phpstan-ignore-next-line */
                    $post->likes()->detach($actor->id);

                    $this->events->dispatch(new PostWasUnliked($post, $actor));
                } else {
                    $this->validateReaction($reaction, $reactionId);

                    /** @phpstan-ignore-next-line */
                    $post->likes()->attach($actor->id);

                    $this->events->dispatch(new PostWasLiked($post, $actor));
                }
            } else {
                $removeReaction = is_null($reactionId) || ($postReaction && $postReaction->reaction_id == $reactionId);

                if ($removeReaction) {
                    $this->removeReaction($postReaction, $post, $actor);
                } else {
                    $this->validateReaction($reaction, $reactionId);

                    // A concurrent request (double click, retry) can insert the row between the lookup above and
                    // this insert. createOrFirst() then catches the unique violation and returns that row instead.
                    /** @var PostReaction|PostAnonymousReaction $postReaction */
                    $postReaction ??= $query->createOrFirst($key, ['reaction_id' => $reaction->id]);

                    $postReaction->reaction_id = $reaction->id;
                    $changed = $postReaction->wasRecentlyCreated || $postReaction->isDirty('reaction_id');
                    $postReaction->save();

                    // A lost race that found this same reaction already saved changes nothing, so it isn't
                    // dispatched a second time.
                    if ($changed) {
                        $this->events->dispatch(new PostWasReacted($post, $postReaction, $actor, $reaction));
                    }
                }
            }

            // Reactions for this post changed in this request; drop any memoized
            // counts/userReaction so the response reflects the new state.
            $this->resolver->forget($post->id, $context->request);
        }
    }

    /**
     * The vote this reaction is mapped to, or null where the actor couldn't cast it with
     * fof/gamification's own buttons, which are hidden from those who can't see votes:
     * they get the plain reaction.
     *
     * @return 'up'|'down'|null
     */
    protected function voteFor(Reaction $reaction, Post $post, User $actor): ?string
    {
        // Guests can be granted the vote permission, but a vote needs a user id.
        if (!$this->extensions->isEnabled('fof-gamification') || $actor->isGuest()) {
            return null;
        }

        $vote = match ($reaction->identifier) {
            $this->settings->get('fof-reactions.convertToUpvote')   => 'up',
            $this->settings->get('fof-reactions.convertToDownvote') => 'down',
            default                                                 => null,
        };

        if ($vote === 'down' && $this->settings->get('fof-gamification.upVotesOnly')) {
            return null;
        }

        return $vote && $actor->can('canSeeVotes', $post) && $actor->can('vote', $post) ? $vote : null;
    }

    /**
     * Choosing the mapped reaction again takes the vote back, as it would unreact.
     *
     * @param 'up'|'down' $vote
     *
     * @return bool false when the vote was taken back
     */
    protected function castVote(string $vote, Reaction $reaction, Post $post, User $actor): bool
    {
        $gamification = resolve(GamificationPostFields::class);

        $current = Vote::build($post, $actor);
        $takeBack = $vote === 'up' ? $current->isUpvote() : $current->isDownvote();

        if (!$takeBack) {
            $this->validateReaction($reaction, (string) $reaction->id);
        }

        // vote() leaves the rate limit to its caller.
        if ($this->settings->get('fof-gamification.rateLimit')) {
            $gamification->assertNotFlooding($actor);
        }

        $gamification->vote($post, $takeBack ? null : $vote, $actor);

        return !$takeBack;
    }

    /**
     * Keeps the row with a null reaction_id, so a repeated unreact finds it again. Only a reaction
     * that was actually there is removed and dispatched.
     */
    protected function removeReaction(PostReaction|PostAnonymousReaction|null $postReaction, Post $post, User $actor): void
    {
        if ($postReaction && $postReaction->reaction_id !== null) {
            $postReaction->reaction_id = null;
            $postReaction->save();

            $this->events->dispatch(new PostWasUnreacted($post, $postReaction, $actor));
        }
    }

    protected function validateReaction(?Reaction $reaction, ?string $reactionId): void
    {
        if (is_null($reactionId)) {
            return;
        }

        if (!$reaction || !$reaction->enabled) {
            throw new ValidationException([
                'reaction' => $this->translator->trans('fof-reactions.forum.disabled-reaction'),
            ]);
        }
    }
}
