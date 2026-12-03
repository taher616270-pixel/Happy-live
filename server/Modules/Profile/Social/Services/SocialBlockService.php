<?php

namespace Modules\Profile\Social\Services;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Profile\Social\Entities\SocialBlock;
use Modules\Profile\Social\Events\UserBlocked;

/** The social block list. A block between two people, in either direction, hides their profiles from each other and ends their follows. */
class SocialBlockService
{
    public function exists(int $authId, int $userId): bool
    {
        return Cache::remember(
            "social_block_check_{$authId}_{$userId}",
            now()->addMinutes(5),
            fn () => SocialBlock::where('status', 1)
                ->where(fn ($q) => $q->where(fn ($p) => $p->where('user_id', $authId)->where('from_uid', $userId))
                    ->orWhere(fn ($p) => $p->where('user_id', $userId)->where('from_uid', $authId)))
                ->exists()
        );
    }

    /** the people $userId blocked (status on) */
    public function blockedBy(int $userId)
    {
        $ids = SocialBlock::where('user_id', $userId)->where('status', 1)->pluck('from_uid');

        return User::query()->whereIn('id', $ids)->get();
    }

    /** everybody who is blocked by $userId or has blocked him */
    public function idsAround(int $userId): array
    {
        $ids = [];
        foreach (SocialBlock::where('status', 1)->where(fn ($q) => $q->where('user_id', $userId)->orWhere('from_uid', $userId))->get(['user_id', 'from_uid']) as $row) {
            $ids[] = (int) ($row->user_id === $userId ? $row->from_uid : $row->user_id);
        }

        return array_values(array_unique($ids));
    }

    /** the block and what the follows between the two lose are saved together or not at all */
    public function add(int $userId, int $blockedId): SocialBlock
    {
        // nobody blocks himself or somebody who does not exist (a row like that would hide a profile from its owner)
        if ($userId === $blockedId || ! \App\Models\User::query()->whereKey($blockedId)->exists()) {
            throw new \DomainException('not a person that can be blocked');
        }

        return DB::transaction(function () use ($userId, $blockedId) {
            $block = SocialBlock::updateOrCreate(['user_id' => $userId, 'from_uid' => $blockedId], ['status' => 1]);
            event(new UserBlocked($userId, $blockedId));
            // after the commit: a read in between would cache the old answer for five minutes
            DB::afterCommit(fn () => $this->forget($userId, $blockedId));

            return $block;
        });
    }

    public function remove(int $userId, int $blockedId): void
    {
        $lifted = SocialBlock::where('user_id', $userId)->where('from_uid', $blockedId)->delete() > 0;
        DB::afterCommit(function () use ($userId, $blockedId, $lifted): void {
            $this->forget($userId, $blockedId);
            // the other features hear it (the chat opens the conversation again); only when a block was really lifted
            if ($lifted && ! $this->exists($userId, $blockedId)) {
                event('social.unblocked', [$userId, $blockedId]);
            }
        });
    }

    public function forget(int $a, int $b): void
    {
        Cache::forget("social_block_check_{$a}_{$b}");
        Cache::forget("social_block_check_{$b}_{$a}");
    }
}
