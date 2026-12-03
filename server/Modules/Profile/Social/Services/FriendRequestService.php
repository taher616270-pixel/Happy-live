<?php

namespace Modules\Profile\Social\Services;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use App\Support\AfterCommit;
use Modules\Profile\Social\Entities\Friendship;
use Modules\Profile\Social\Entities\FriendRequest;
use Modules\Profile\Social\Support\UserFollowHelper;

/**
 * Friend requests. A friendship is a relation of its own (f_profile__friendships), made when a request is accepted and removed by
 * unfriending (or a block); it never reads or writes the follows. Declining and cancelling touch nothing but the request row.
 *
 * Every action answers with a status word the controller maps to a code: ok, not_found, blocked, self, friends.
 * A request that is not the caller's to act on is `not_found` (no hint that it exists).
 */
class FriendRequestService
{
    public function __construct(private readonly SocialBlockService $blocks, private readonly SocialNotifier $notifier, private readonly FriendRequestNotices $notices)
    {
    }

    public function areFriends(int $a, int $b): bool
    {
        return $a !== $b && Friendship::between($a, $b)->exists();
    }

    /** the state between $me and $other: self | friends | sent | received | none (and the id of the waiting request) */
    public function relation(int $me, int $other): array
    {
        if ($me === $other) {
            return ['state' => 'self', 'request_id' => null];
        }
        if ($this->areFriends($me, $other)) {
            return ['state' => 'friends', 'request_id' => null];
        }
        $out = FriendRequest::where('sender_id', $me)->where('receiver_id', $other)->where('status', FriendRequest::PENDING)->first();
        if ($out) {
            return ['state' => 'sent', 'request_id' => (int) $out->id];
        }
        $in = FriendRequest::where('sender_id', $other)->where('receiver_id', $me)->where('status', FriendRequest::PENDING)->first();
        if ($in) {
            return ['state' => 'received', 'request_id' => (int) $in->id];
        }

        return ['state' => 'none', 'request_id' => null];
    }

    /** @return array{status:string, state?:string} */
    public function send(User $me, int $otherId): array
    {
        $meId = (int) $me->id;
        if ($meId === $otherId) {
            return ['status' => 'self'];
        }
        $other = User::query()->find($otherId);
        if (! $other) {
            return ['status' => 'not_found'];
        }
        if ($this->blocks->exists($meId, $otherId)) {
            return ['status' => 'blocked'];
        }
        if ($this->areFriends($meId, $otherId)) {
            return ['status' => 'friends', 'state' => 'friends'];
        }

        // he already asked me: asking back is accepting, both are friends
        $theirs = FriendRequest::where('sender_id', $otherId)->where('receiver_id', $meId)->where('status', FriendRequest::PENDING)->first();
        if ($theirs) {
            $this->makeFriends($theirs);

            return ['status' => 'ok', 'state' => 'friends'];
        }

        $mine = FriendRequest::where('sender_id', $meId)->where('receiver_id', $otherId)->first();
        if ($mine && (int) $mine->status === FriendRequest::PENDING) {
            return ['status' => 'ok', 'state' => 'sent'];
        }

        try {
            [$request, $changed] = DB::transaction(function () use ($meId, $otherId) {
                $row = FriendRequest::where('sender_id', $meId)->where('receiver_id', $otherId)->lockForUpdate()->first();
                if ($row) {
                    if ((int) $row->status === FriendRequest::PENDING) {
                        return [$row, false];
                    }
                    $row->update(['status' => FriendRequest::PENDING, 'seen_at' => null]);

                    return [$row, true];
                }

                return [FriendRequest::create(['sender_id' => $meId, 'receiver_id' => $otherId, 'status' => FriendRequest::PENDING]), true];
            });
        } catch (UniqueConstraintViolationException) {
            // the same pair asked at the same moment and the other call won: the request is there, it is only not told twice
            $request = null;
            $changed = false;
        }

        if ($changed) {
            $this->notifier->friendRequest($other, $me, (int) $request->id);
        }

        return ['status' => 'ok', 'state' => 'sent'];
    }

    public function accept(User $me, int $requestId): array
    {
        $request = FriendRequest::where('id', $requestId)->where('receiver_id', $me->id)->where('status', FriendRequest::PENDING)->first();
        if (! $request) {
            return ['status' => 'not_found'];
        }
        if ($this->blocks->exists((int) $me->id, (int) $request->sender_id)) {
            return ['status' => 'blocked'];
        }
        $this->makeFriends($request);

        return ['status' => 'ok', 'state' => 'friends'];
    }

    /**
     * Ends a friendship and only that: the follows between the two stay as they are. The friend counts and the caches follow.
     * Anything else than friends is `not_friends`; nobody is told (the features are: social.unfriended).
     */
    public function unfriend(User $me, int $otherId): array
    {
        $meId = (int) $me->id;
        if ($meId === $otherId || ! User::query()->whereKey($otherId)->exists() || ! $this->areFriends($meId, $otherId)) {
            return ['status' => 'not_friends'];
        }
        Friendship::between($meId, $otherId)->delete();
        self::afterEnded($meId, $otherId);

        return ['status' => 'ok', 'state' => 'none'];
    }

    public function decline(User $me, int $requestId): array
    {
        return $this->close($requestId, 'receiver_id', (int) $me->id, FriendRequest::DECLINED);
    }

    public function cancel(User $me, int $requestId): array
    {
        return $this->close($requestId, 'sender_id', (int) $me->id, FriendRequest::CANCELLED);
    }

    private function close(int $requestId, string $ownerColumn, int $ownerId, int $status): array
    {
        $request = FriendRequest::where('id', $requestId)->where($ownerColumn, $ownerId)->where('status', FriendRequest::PENDING)->first();
        if (! $request) {
            return ['status' => 'not_found'];
        }
        $changed = FriendRequest::where('id', $requestId)->where('status', FriendRequest::PENDING)->update(['status' => $status, 'updated_at' => now()]);
        if (! $changed) {
            return ['status' => 'not_found'];
        }
        // its row in the receiver's bell has nothing left to answer
        $this->settleNotice(fn () => $this->notices->gone($request), $request);

        return ['status' => 'ok', 'state' => 'none'];
    }

    /** the bell row follows the request, after the answer is saved: a failure here is logged, never a 500 for a request that is already closed */
    private function settleNotice(\Closure $settle, FriendRequest $request): void
    {
        AfterCommit::guarded($settle, 'Friend request notice not settled after the request was closed', ['request_id' => $request->id]);
    }

    /** the unseen requests that came to $userId (the number on the page and the red dot) */
    public function unseenCount(int $userId): int
    {
        return FriendRequest::where('receiver_id', $userId)->where('status', FriendRequest::PENDING)->whereNull('seen_at')->count();
    }

    public function markSeen(int $userId): void
    {
        FriendRequest::where('receiver_id', $userId)->where('status', FriendRequest::PENDING)->whereNull('seen_at')->update(['seen_at' => now()]);
    }

    /** a block ends the waiting requests between the two */
    public function cancelBetween(int $a, int $b): void
    {
        $waiting = FriendRequest::where('status', FriendRequest::PENDING)
            ->where(fn ($q) => $q->where(fn ($p) => $p->where('sender_id', $a)->where('receiver_id', $b))
                ->orWhere(fn ($p) => $p->where('sender_id', $b)->where('receiver_id', $a)));
        $rows = (clone $waiting)->get();
        $waiting->update(['status' => FriendRequest::CANCELLED, 'updated_at' => now()]);
        foreach ($rows as $row) {
            $this->settleNotice(fn () => $this->notices->gone($row), $row);
        }
    }

    /** after a friendship ended (unfriend, block): the counts and caches of both are redone and the features are told, once */
    public static function afterEnded(int $a, int $b): void
    {
        UserFollowHelper::recalcIds([$a, $b]);
        foreach ([$a, $b] as $id) {
            Cache::forget("data_user_{$id}");
        }
        event('social.unfriended', [$a, $b]);
    }

    /** the request is accepted and the friendship exists, saved together; the counts, the caches, the events and the notice follow the commit, once */
    private function makeFriends(FriendRequest $request): void
    {
        $sender = (int) $request->sender_id;
        $receiver = (int) $request->receiver_id;

        $crossed = null;
        $won = DB::transaction(function () use ($request, $sender, $receiver, &$crossed) {
            // the row is locked and read again: two acceptances at once, the second finds it already answered and does nothing
            $locked = FriendRequest::where('id', $request->id)->lockForUpdate()->first();
            if (! $locked || (int) $locked->status !== FriendRequest::PENDING) {
                return false;
            }
            Friendship::query()->insertOrIgnore([
                'user_a_id' => min($sender, $receiver), 'user_b_id' => max($sender, $receiver), 'created_at' => now(), 'updated_at' => now(),
            ]);
            $locked->update(['status' => FriendRequest::ACCEPTED]);
            // the opposite request, if one is waiting too, is answered by the same acceptance
            $crossed = FriendRequest::where('sender_id', $receiver)->where('receiver_id', $sender)->where('status', FriendRequest::PENDING)->first();
            $crossed?->update(['status' => FriendRequest::ACCEPTED]);

            return true;
        });
        if (! $won) {
            return;
        }

        UserFollowHelper::recalcIds([$sender, $receiver]);
        foreach ([$sender, $receiver] as $id) {
            Cache::forget("data_user_{$id}");
        }
        // what the other features hear: these two are friends now (a follow is a different event, social.followed)
        event('social.friended', [$sender, $receiver]);
        // the bell's rows of both requests say they are friends now
        $this->settleNotice(fn () => $this->notices->accepted($request), $request);
        if ($crossed) {
            $this->settleNotice(fn () => $this->notices->accepted($crossed), $crossed);
        }

        $accepter = User::query()->find($receiver);
        $asker = User::query()->find($sender);
        if ($accepter && $asker) {
            $this->notifier->friendRequestAccepted($asker, $accepter);
            // the one told (the asker) has his dot from this friendship on though he never opened the list: with no mark there is no dot
            UnreadSince::startMark($asker, 'friend', fn () => Friendship::between($sender, $receiver)->value('created_at'));
            (new \App\Services\UserCounterServices())->eventUser($asker, 'friend', 1);
        }
    }
}
