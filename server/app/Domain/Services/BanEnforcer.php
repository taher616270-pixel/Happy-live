<?php

namespace App\Domain\Services;

use App\Events\UserBanChanged;
use App\Helpers\Common;
use App\Jobs\SweepBanEnforcementJob;
use App\Models\Ban;
use App\Models\User;
use App\Services\BanGuard;
use App\Services\RealtimeGate;
use App\Support\AfterCommit;
use App\Support\DeviceIds;
use App\Support\FailureForLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Makes a ban bite the same second. The API refusal (BanGuard) is
 * the hard guarantee; this is the push: tokens, engine ban and a
 * realtime event.
 *
 * Each step is independent (one failing never skips the next) and counted. A
 * failed step is not swallowed: it is logged with the user id and the whole
 * sweep is queued again (SweepBanEnforcementJob), which also catches anybody
 * who slipped in between the first lookup and the kick.
 */
class BanEnforcer
{
    /** Steps that failed during the current call; the sweep job retries while it is above zero. */
    private int $failures = 0;

    /**
     * The one entry the panel calls after a ban is committed: $fullTypes are the
     * account / device bans just applied (empty when none was new). Runs after the
     * surrounding transaction commits, so nobody is kicked for a ban that rolled back.
     *
     * @param  list<string>  $fullTypes
     * @param  list<string>  $restrictions
     */
    public function afterBan(User $user, array $fullTypes, array $restrictions): void
    {
        $userId = $user->id;
        $values = array_values($restrictions);

        AfterCommit::guarded(function () use ($userId, $fullTypes, $values) {
            $user = User::find($userId);
            if (! $user) {
                return;
            }
            if ($fullTypes !== []) {
                $this->fullBan($user, $fullTypes);
            }
            foreach ($values as $value) {
                $this->restriction($user, \App\Support\BanRestrictions::require($value));
            }
            // A second pass shortly after, and the retry for anything that failed above.
            SweepBanEnforcementJob::dispatch($userId, $fullTypes, $values)->delay(now()->addSeconds(5));
        }, 'ban enforcement', ['user_id' => $userId]);
    }

    /**
     * Account or device ban: out of everything, signed out, told.
     *
     * @param  list<string>  $types  'normal' and/or 'device'
     */
    public function fullBan(User $user, array $types): void
    {
        $ban = $this->activeBan($user, in_array('normal', $types, true) ? 'normal' : 'device');

        $this->revokeTokens($user, $types);

        // out of everything the features hold him in (each registers its own hook)
        \App\Support\BanHooks::run('full_ban', $this, $user, $ban);

        if ($ban) {
            $this->publish($user, 'account_banned', ['ban' => BanGuard::payload($ban, $user->lan)]);
        }
    }

    /** A custom ban: take the user out of the one thing it forbids, and say so. */
    public function restriction(User $user, string $restriction): void
    {
        $ban = $this->activeBan($user, 'restriction', $restriction);

        $this->sweepRestriction($user, $restriction, $ban);

        if ($ban) {
            $this->publish($user, 'restriction_applied', ['ban' => BanGuard::payload($ban, $user->lan)]);
        }
    }

    /**
     * Idempotent re-run of the physical steps (no tokens, no event): used by the sweep job.
     * Returns how many steps failed, so the job can ask to be retried.
     *
     * @param  list<string>  $fullTypes
     * @param  list<string>  $restrictionValues
     */
    public function sweep(User $user, array $fullTypes, array $restrictionValues): int
    {
        $this->failures = 0;

        if ($fullTypes !== [] && ($ban = $this->activeBan($user, in_array('normal', $fullTypes, true) ? 'normal' : 'device'))) {
            // Every step of a full ban is idempotent, so whatever failed the first time is sent again.
            $this->revokeTokens($user, $fullTypes);
            \App\Support\BanHooks::run('full_ban_sweep', $this, $user, $ban);
        }
        foreach ($restrictionValues as $value) {
            $ban = $this->activeBan($user, 'restriction', $value);
            if ($ban) {
                $this->sweepRestriction($user, \App\Support\BanRestrictions::require($value), $ban);
            }
        }

        return $this->failures;
    }

    /** A ban was lifted: undo what only a ban put there, and tell the app. */
    public function lifted(User $user, string $scope, ?string $restriction = null): void
    {
        if ($scope === 'account') {
            // What a feature had put on top (a feature's own unban step first, then its own rows) is put back.
            \App\Support\BanHooks::run('account_lifted', $this, $user);
        }

        // what a restriction undoes when it is lifted is the registering feature's (each feature's own handler)
        if ($restriction !== null && ($undo = \App\Support\BanRestrictions::liftedHandler($restriction)) !== null) {
            $undo($this, $user);
        }

        $this->publish($user, 'ban_lifted', ['scope' => $scope, 'restriction' => $restriction]);
    }

    /** @param  array<string, mixed>|null  $ban */
    private function sweepRestriction(User $user, string $restriction, ?array $ban): void
    {
        if (($enforce = \App\Support\BanRestrictions::sweepHandler($restriction)) !== null) {
            $enforce($this, $user, $ban);
        }
    }

    /** @param  list<string>  $types */
    private function revokeTokens(User $user, array $types): void
    {
        $this->step('revoke tokens', $user, function () use ($user, $types) {
            $user->tokens()->delete();
            $cut = [(int) $user->id];

            if (in_array('device', $types, true)) {
                $cut = array_merge($cut, $this->deviceMates($user));
            }

            // the sockets he opened before the ban go too (the tokens are gone, so no reconnect passes); a failure re-sends the sweep
            foreach ($cut as $id) {
                if (! RealtimeGate::terminate($id)) {
                    throw new \RuntimeException('realtime connections not terminated for user ' . $id);
                }
            }
        });
    }

    /** the other accounts on the banned device: their sessions are revoked here, their ids returned for the sockets
     *
     * @return list<int>
     */
    private function deviceMates(User $user): array
    {
        $ids = [];
        $device = Ban::ofAccountOf($user)->where('type', 'device')->active()->latest('id')->value('device_number');

        // A placeholder ("failed_to_get_deviceId", blank) is shared by everybody whose phone
        // could not be read: revoking by it would sign out strangers.
        if (DeviceIds::isReal($device)) {
            User::query()->where('device_token', $device)->get()->each(function (User $other) use (&$ids) {
                $other->tokens()->delete();
                $ids[] = (int) $other->id;
            });
        }

        return $ids;
    }

    /** A 404 means the engine has no such participant, which is the state we wanted. */
    public function assertDelivered(?array $outcome, string $what): void
    {
        // a server without the engine (the null port answers no_engine) has nothing to tell: the ban itself still holds, so this is not a failure to retry
        if (($outcome['reason'] ?? null) === 'no_engine') {
            return;
        }
        if (($outcome['delivered'] ?? false) !== true && ($outcome['status'] ?? null) !== 404) {
            throw new \RuntimeException($what . ' not delivered: ' . ($outcome['reason'] ?? 'unknown') . ' ' . ($outcome['status'] ?? ''));
        }
    }

    /** @return array<string, mixed>|null */
    public function activeBan(User $user, string $type, ?string $restriction = null): ?array
    {
        $ban = Ban::ofAccountOf($user)->where('type', $type)
            ->when($restriction, fn ($q) => $q->where('restriction', $restriction))
            ->active()->latest('id')->first();

        return $ban ? BanGuard::snapshotOf($ban) : null;
    }

    /** @param  array<string, mixed>  $body */
    public function publish(User $user, string $type, array $body): void
    {
        $this->step('realtime event', $user, fn () => event(new UserBanChanged($user->id, ['type' => $type, 'seq' => $this->nextSeq($user)] + $body)));
    }

    /**
     * A number that only grows, per user: the app keeps the highest it has handled and ignores an event
     * with a lower or equal one, so a late `account_banned` can never undo a `ban_lifted` that came after it
     * (realtime delivery is not ordered across a reconnect), and a collision would DROP an event.
     *
     * The key is seeded once with the clock in milliseconds and every number after that is ONE atomic
     * increment (INCR on redis), so two callers can never be handed the same value even if the lock below
     * is lost (a holder that stalls past its TTL). The lock only matters for stores whose increment is a
     * get-then-put (the file store); a bare get/put handed the same number to several of 6 workers (212
     * duplicates in 360). After an expiry the key is reseeded from the clock, which is far past any
     * counter value of the day before.
     */
    public function nextSeq(User $user): int
    {
        $key = 'ban_event_seq_' . $user->id;
        $take = function () use ($key): int {
            Cache::add($key, now()->getTimestampMs(), now()->addDay());

            return (int) Cache::increment($key);
        };

        $store = Cache::getStore();
        if ($store instanceof \Illuminate\Cache\FileStore) {
            return $this->underFlock($store->getDirectory() . '/' . md5($key) . '.seqlock', $take);
        }

        try {
            return Cache::lock($key . '_lock', 5)->block(3, $take);
        } catch (\Illuminate\Contracts\Cache\LockTimeoutException $e) {
            // Without the lock only a store whose increment is one atomic command still hands out a unique
            // number. Redis does; any other store that gets here (array, unknown) does not, so fail loudly
            // rather than give two callers the same number (the app would drop one event).
            if ($store instanceof \Illuminate\Cache\RedisStore) {
                return $take();
            }

            throw new \RuntimeException('ban event seq: lock not acquired and the cache store has no atomic increment; refusing to hand out a possibly duplicate number', 0, $e);
        }
    }

    /**
     * The file store increments with get-then-put, and polling Cache::lock timed out under six busy processes.
     * A blocking flock in the cache directory (shared by every process that shares the counter) serialises them
     * with no polling; if it cannot be taken the call throws instead of returning a possible duplicate.
     */
    private function underFlock(string $path, callable $take): int
    {
        $dir = dirname($path);
        if (! is_dir($dir) && ! @mkdir($dir, 0777, true) && ! is_dir($dir)) {
            throw new \RuntimeException('ban event seq: cannot create the lock directory');
        }
        $handle = @fopen($path, 'c');
        if ($handle === false || ! flock($handle, LOCK_EX)) {
            throw new \RuntimeException('ban event seq: cannot take the file lock; refusing to hand out a possibly duplicate number');
        }

        try {
            return $take();
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    public function step(string $step, User $user, callable $work): void
    {
        try {
            $work();
        } catch (\Throwable $e) {
            $this->failures++;
            Log::error('ban enforcement step failed', ['step' => $step, 'user_id' => $user->id] + FailureForLog::of($e));
        }
    }
}
