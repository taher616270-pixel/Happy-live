<?php

namespace Modules\Mall\Services\Wear;

use Modules\Mall\Models\Pack;
use Modules\Mall\Support\IdentityLook;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * The one writer of what a user wears (voice-room/meow-live-backend#607).
 *
 *
 * `packs` is the truth: a worn item is the pack with is_used = 1 whose clock is running, and when
 * two claim it the one worn last (worn_at, else updated_at, then id) wins. `users.dress_1..4` is a
 * copy of that, written here and nowhere else, because the older readers still take it from the
 * column. Before this class four writers touched one of the two and none touched both.
 *
 * Rule (owner): the last thing the user put on is what stays on, whatever it came from (bag, gift,
 * VIP center). Nothing comes back by itself when it is taken off or ends.
 *
 * Every method runs in a transaction that can nest inside the caller's (a grant already holds one).
 * Lock order is the money order: the user's row first, then that user's packs of the type by primary
 * key (ids read plainly, then locked by id, never a locked search: with nothing to find that takes a
 * gap lock and two users deadlock on their inserts). Every read a decision rests on is made under
 * those locks. A refusal is thrown, never returned: a `return` inside DB::transaction() commits.
 */
final class WearService
{
    /** Wearable pack type => the users column that mirrors it (28, the profile frame, has none). */
    public const DRESS = [4 => 'dress_1', 5 => 'dress_2', 6 => 'dress_3'];

    /** A deadlock kills one transaction of two that lock each other's users rows: the outermost wear takes it again instead of failing. A wear nested in a caller's transaction is not retried here (the caller's own retry sees the error). */
    public const DEADLOCK_ATTEMPTS = 3;

    public const WEARABLE = [4, 5, 6, 12, 28];

    /**
     * Wearable types with no users.dress_N column: 12 (the wabble: its OWN slot, not the entrance's. The entry effect is the
     * intro, type 6 / dress_3; the wabble is a profile effect my-data reads) and 28.
     */
    public const NO_DRESS_COLUMN = [12, 28];

    /**
     * Owner decision (10-07, #696): the wabble (12) is worn for a DURATION like the frame, not spent by a count. Its pack never
     * carries a use count: a purchase or a grant starts it at 0 whatever wares.num says (the column is "times worn" for the rest).
     */
    public static function initialUseNum(int $type, $wareNum): int
    {
        return $type === 12 ? 0 : (int) $wareNum;
    }

    /** Privilege types whose pack is switched ON the moment an admin grants it (hide-online, anti-ban ...): a plain on/off, no slot to share. Not 12: the wabble is a worn item since #696 (it waits in the bag, its clock starts at the first wear). */
    public const SWITCHED_ON_AT_GRANT = [8, 9, 14, 17];

    /**
     * What a NEW pack looks like when an admin grants it from the panel: the one place that decides its is_used.
     * A privilege (SWITCHED_ON_AT_GRANT) starts on with its clock running for $days; everything else, dress items
     * included, starts off and unopened - WearService::wear() is what puts those on.
     *
     * @return array{is_used:int, using:int, expire?:int}
     */
    public static function grantAttributes(int $type, int $days): array
    {
        if (in_array($type, self::SWITCHED_ON_AT_GRANT, true)) {
            // clamped to the horizon exactly like the extended pack's branch of UserCommon::addWareToUser
            return ['expire' => min(time() + ($days * 86400), \App\Support\DayCount::horizon()), 'is_used' => 1, 'using' => 1];
        }

        return ['is_used' => 0, 'using' => 0];
    }

    /**
     * What a grant from the old DedicateAction starts a pack with: the clock for $days, and is_used by the product's
     * enable_vip_auto setting (on: the item is put on at once, by the grant's wear; off: it waits in the bag).
     *
     * @return array{expire:int, is_used:int}
     */
    public static function startingAttributes(int $days, bool $putOn, ?int $type = null): array
    {
        // owner decision 10-07: a WORN item's duration starts at its first wear, not at the grant. No expire here: the pack is written
        // unopened (expire NULL, days = the duration) and wear() starts the clock, now, when it is put on (at once if $putOn).
        if ($type !== null && self::isWearable($type)) {
            return ['is_used' => $putOn ? 1 : 0];
        }

        // #732: clamped to the last second the column holds (the duration limit is fixed, the clock is not: a long grant made late
        // would otherwise write an end the INT cannot take)
        return ['expire' => min(now()->getTimestamp() + ($days * 86400), \App\Support\DayCount::horizon()), 'is_used' => $putOn ? 1 : 0];
    }

    /** The API's slot number (takeOff sends 1..3) => the pack type it stands for. 28 is not a slot. */
    public const SLOT_TO_TYPE = [1 => 4, 2 => 5, 3 => 6];

    public static function isWearable(int $type): bool
    {
        return in_array($type, self::wearableTypes(), true);
    }

    /** @return list<int> */
    public static function wearableTypes(): array
    {
        return self::WEARABLE;
    }

    /** @return list<int> */
    public static function noDressColumnTypes(): array
    {
        return self::NO_DRESS_COLUMN;
    }

    /**
     * Put the pack on; everything else of its type comes off (the VIP's too). A bought pack not yet
     * opened is accepted and its clock starts now, as it always has. Wearing what is already worn
     * changes nothing.
     *
     * $countsAsUse false is for a grant (a VIP starting, an admin giving a pack the user already holds): putting the item on
     * is not a use the user made, so use_num stays as it was.
     */
    public function wear(User $user, Pack $pack, WearSource $source, bool $countsAsUse = true): Pack
    {
        $type = (int) $pack->type;
        if (! self::isWearable($type)) {
            throw new WearException("type {$type} is not wearable");
        }

        return DB::transaction(function () use ($user, $pack, $type, $source, $countsAsUse) {
            $row = $this->lockUser((int) $user->id);
            if ($pack->vip_user_id !== null) {
                // #700: an item of a VIP nobody switched on yet starts the whole subscription (the packs are read after, so they are the opened ones)
                \App\Support\FeatureCalls::call('vip.activate_on_first_wear', null, $user, (int) $pack->vip_user_id);
            }
            $packs = $this->lockPacks((int) $user->id, $type);

            /** @var Pack|null $target */
            $target = $packs->firstWhere('id', $pack->id);
            if ($target === null) {
                throw new WearException("pack {$pack->id} is not this user's pack of type {$type}");
            }
            if (! PackEligibility::holdsItem($target, true)) {
                throw new WearException("pack {$target->id} no longer holds its item");
            }

            $others = $packs->where('id', '!=', $target->id)->where('is_used', 1)->pluck('id')->all();
            if ($others) {
                Pack::query()->whereIn('id', $others)->update(['is_used' => 0]);
            }

            $now = now();
            if ((int) $target->using === 0 || $target->expire === null) {
                // first wear: the clock starts now, exactly as the bag's first use always did. A pack with using = 1 but no expire
                // (a grant that set the flag and no clock) is opened here too (#650): it used to be worn with no expire at all, which
                // the reader reads as "not held" while users.dress_N says it is on.
                $target->update(['is_used' => 1, 'using' => 1, 'expire' => $this->firstWearExpire($target), 'worn_at' => $now, 'use_num' => 1]);
            } elseif ((int) $target->is_used !== 1) {
                $target->update(['is_used' => 1, 'worn_at' => $now]
                    + (! $countsAsUse ? [] : ['use_num' => (int) $target->use_num + 1]));
            } elseif ($others || $target->worn_at === null) {
                $target->update(['worn_at' => $now]);   // on already, but something else was on over it (or the column is new): newest again
            }

            $this->writeDress($user, $row, $type, (int) $target->target_id);
            $this->tellIdentity((int) $user->id, $type);

            Log::info('wear', ['user_id' => $user->id, 'pack_id' => $target->id, 'type' => $type, 'source' => $source->value]);

            return $target->refresh();
        }, self::DEADLOCK_ATTEMPTS);
    }

    /**
     * The same, for the paths the user did not ask for (a grant, a prize, a VIP starting): a wear that
     * cannot happen is logged and the grant it rides on stays. The savepoint keeps the outer
     * transaction usable after a failure.
     */
    public function wearQuietly(User $user, Pack $pack, WearSource $source, bool $countsAsUse = true): ?Pack
    {
        try {
            return $this->wear($user, $pack, $source, $countsAsUse);
        } catch (\Illuminate\Database\QueryException $e) {
            // a deadlock or a lock wait rolled the WHOLE transaction back: the grant did not stand either, so the
            // caller's own retry has to see it (swallowing it here would let the grant go on over a rolled-back transaction)
            if (in_array((int) ($e->errorInfo[1] ?? 0), [1213, 1205], true)) {
                throw $e;
            }
            $this->quietFailure($user, $pack, $source, $e);

            return null;
        } catch (\Illuminate\Database\DeadlockException $e) {
            // #1306: inside a caller's transaction Laravel does not retry a deadlock, it throws DeadlockException (a PDOException, not a QueryException):
            // same as above - the caller's transaction is gone and its own retry must see it, so it is not swallowed as a quiet failure
            throw $e;
        } catch (\Throwable $e) {
            $this->quietFailure($user, $pack, $source, $e);

            return null;
        }
    }

    /** Cache key of the running count of wears that failed under a grant (the grant stood, the item was not put on). */
    public const QUIET_FAILURES_KEY = 'wear_quiet_failures';

    /**
     * A wear that could not happen under a grant must not vanish into a log line: it is counted (total and per day, so a
     * dashboard or the sweep can read it), logged with the ids, and handed to report() so the error tracker alerts on it.
     * The grant itself stands; the next wear:reconcile --only-expired pass brings the column in line.
     */
    private function quietFailure(User $user, Pack $pack, WearSource $source, \Throwable $e): void
    {
        try {
            Cache::add(self::QUIET_FAILURES_KEY, 0, now()->addDays(30));
            Cache::increment(self::QUIET_FAILURES_KEY);
            $day = self::QUIET_FAILURES_KEY . ':' . now()->format('Ymd');
            Cache::add($day, 0, now()->addDays(3));
            Cache::increment($day);
        } catch (\Throwable) {
            // a cache outage must not turn a swallowed failure into a thrown one
        }

        Log::error('wear failed, the grant stands', [
            'user_id' => $user->id, 'pack_id' => $pack->id, 'source' => $source->value, 'error' => $e->getMessage(),
        ]);
        report($e);
    }


    /**
     * The plain on/off of a privilege that has no slot to share (icon, colour, anonymous ...): the VIP's main button flips them
     * with the VIP. Under the user's row lock like every other writer of is_used, so it cannot interleave with a wear or a VIP
     * switch of the same user; a wearable type is refused here (it goes through wear / unwear).
     */
    public function switchPrivilege(User $user, Pack $pack, bool $on, bool $markUsing = false): void
    {
        if (self::isWearable((int) $pack->type)) {
            throw new WearException("type {$pack->type} is worn, not switched");
        }

        DB::transaction(function () use ($user, $pack, $on, $markUsing) {
            $this->lockUser((int) $user->id);
            Pack::query()->whereKey($pack->id)->where('user_id', $user->id)
                ->update(['is_used' => $on ? 1 : 0] + ($markUsing ? ['using' => 1] : []));
            $this->tellIdentity((int) $user->id, (int) $pack->type);
        });
    }

    /**
     * Take this pack off. Nothing happens unless it is the one worn (a stale tap, a pack that is not
     * the user's, another worn pack are all no-ops), and an ended pack can still be taken off.
     * Nothing is put on in its place.
     */
    public function unwear(User $user, Pack $pack, WearSource $source): void
    {
        $type = (int) $pack->type;
        if (! self::isWearable($type)) {
            return;
        }

        DB::transaction(function () use ($user, $pack, $type, $source) {
            $row = $this->lockUser((int) $user->id);
            $packs = $this->lockPacks((int) $user->id, $type);

            $target = $packs->firstWhere('id', $pack->id);
            if ($target === null || (int) $target->is_used !== 1) {
                return;   // not this user's, or not on: nothing to take off (a plain return here writes nothing)
            }

            Pack::query()->where('id', $target->id)->update(['is_used' => 0]);
            $target->is_used = 0;

            $this->writeDress($user, $row, $type, $this->wornAmong($packs, (int) $user->id)?->target_id);
            $this->tellIdentity((int) $user->id, $type);

            Log::info('unwear', ['user_id' => $user->id, 'pack_id' => $target->id, 'type' => $type, 'source' => $source->value]);
        }, self::DEADLOCK_ATTEMPTS);
    }

    /**
     * Make the column say what the packs say: one worn pack of the type (the newest whose clock is
     * running and that still holds its item), the others off, the column its ware or NULL. What an ended
     * VIP, an expired pack and the one-off clean-up all need. Never opens a clock and never touches a pack
     * that was never started.
     */
    public function refresh(User $user, int $type): void
    {
        if (! isset(self::DRESS[$type]) && ! in_array($type, self::noDressColumnTypes(), true)) {
            return;
        }

        DB::transaction(function () use ($user, $type) {
            $row = $this->lockUser((int) $user->id);
            $packs = $this->lockPacks((int) $user->id, $type);

            $keep = $this->wornAmong($packs, (int) $user->id);
            $off = $packs->where('is_used', 1)->where('id', '!=', $keep?->id)
                ->filter(fn (Pack $p) => $p->expire !== null)   // an unopened pack is not ours to change
                ->pluck('id')->all();
            if ($off) {
                Pack::query()->whereIn('id', $off)->update(['is_used' => 0]);
            }

            if ($keep !== null && $keep->worn_at === null) {
                // the packs from before the column: say when it was worn (the time it was last changed), without moving updated_at
                DB::table('packs')->where('id', $keep->id)->whereNull('worn_at')->update(['worn_at' => DB::raw('updated_at')]);
            }

            $this->writeDress($user, $row, $type, $keep ? (int) $keep->target_id : null);
            $this->tellIdentity((int) $user->id, $type);
        }, self::DEADLOCK_ATTEMPTS);
    }

    /** The pack worn for the type right now by the packs' own rule (the one the readers must agree with). */
    public function worn(User $user, int $type): ?Pack
    {
        $packs = Pack::query()->where('user_id', $user->id)->where('type', $type)->where('is_used', 1)->get();

        return $this->wornAmong($packs, (int) $user->id);
    }

    /** @param Collection<int, Pack> $packs */
    private function wornAmong(Collection $packs, int $userId): ?Pack
    {
        $vips = PackEligibility::validVips($userId);
        $worn = $packs->filter(fn (Pack $p) => (int) $p->is_used === 1 && PackEligibility::holdsItem($p, false, $vips));

        // worn last first: worn_at (updated_at for the packs from before the column), then the newest id
        $stamp = fn (Pack $p): int => ($at = $p->worn_at ?? $p->updated_at) ? Carbon::parse($at)->getPreciseTimestamp(3) : 0;

        return $worn->sortBy([
            fn (Pack $a, Pack $b) => $stamp($b) <=> $stamp($a),
            fn (Pack $a, Pack $b) => $b->id <=> $a->id,
        ])->first();
    }

    private function firstWearExpire(Pack $pack): int
    {
        if ($pack->expire) {
            return (int) $pack->expire;
        }
        // #732: no item is "for ever". A never-opened pack with no days (legacy rows, direct inserts) used to come out of its first
        // wear as expire = 0, i.e. permanent; it is refused instead.
        if ((int) $pack->days < 1) {
            throw new WearException("pack {$pack->id} has no duration, it cannot be opened");
        }

        // #420: a legacy pack may carry an absurd day count; the clamp is what PackService::usedPack always applied
        return (int) min(now()->addDays(min((int) $pack->days, \App\Support\DayCount::maxDays()))->timestamp, \App\Support\DayCount::horizon());
    }

    /** What is shown next to the name (the frame, the colour of the name) hangs on these two types: tell the identity push, after the commit */
    private function tellIdentity(int $userId, int $type): void
    {
        if ($type === IdentityLook::FRAME || $type === IdentityLook::NAME_COLOR) {
            IdentityLook::changed($userId);
        }
    }

    /** The user's row, locked by primary key (it exists: no gap lock). */
    private function lockUser(int $userId, bool $withTrashed = false): User
    {
        $row = ($withTrashed ? User::withTrashed() : User::query())->lockForUpdate()->find($userId);
        if ($row === null) {
            throw new WearException("user {$userId} not found");
        }

        return $row;
    }

    /**
     * A plain read of the ids, then the lock by primary key.
     *
     * @return Collection<int, Pack>
     */
    private function lockPacks(int $userId, int $type): Collection
    {
        $ids = Pack::query()->where('user_id', $userId)->where('type', $type)->orderBy('id')->pluck('id');
        if ($ids->isEmpty()) {
            return collect();
        }

        return Pack::query()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
    }

    private function writeDress(User $caller, User $row, int $type, ?int $wareId): void
    {
        $column = self::DRESS[$type] ?? null;
        if ($column === null) {
            return;
        }

        $current = $row->{$column} === null ? null : (int) $row->{$column};
        if ($current !== $wareId) {
            $row->forceFill([$column => $wareId])->save();
        }

        // the caller's instance may be the one the rest of the request keeps reading
        $caller->setAttribute($column, $wareId);
        $caller->syncOriginalAttribute($column);
    }
}
