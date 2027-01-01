<?php

namespace Modules\Vip\Services;

use App\Models\User;
use Modules\Vip\Support\Privileges\PrivilegeSwitches;
use Modules\Vip\Support\Privileges\PrivilegeKinds;
use Illuminate\Support\Facades\DB;

/**
 * THE one question "does this user hold this behaviour privilege right now" (#735).
 *
 * A behaviour (a registered switch kind, PrivilegeKinds::isSwitch) is a flag on a VIP level: vip_prev links the level to a
 * vip_privileges row of that type. The user holds it while he has an active users_vips row (in use, not
 * expired, not deleted) whose level carries the flag, and ONLY then (#1309 phase 3, the owner's rule: no VIP, no privilege). The
 * behaviour packs written before behaviours stopped having packs are no longer read.
 *
 * Every visit / last-seen / country / coloured-name / GIF path asks here and nowhere else.
 * Answers are remembered per user for the request only (scoped binding), so a list of users costs
 * two small queries per user at most, never one per question.
 */
class PrivilegeGate
{
    /** @var array<int,array{types:array<int,true>,colors:array<int,string>,off:array<int,true>}> */
    private array $levelCache = [];

    public static function make(): self
    {
        return app(self::class);
    }

    /**
     * Does the user hold the privilege AND has he not switched it off (phase 2, #1309). The answer every behaviour path and the app's
     * is_active asks. For the types his own switch governs (PrivilegeKinds::enforced()) a switch that is OFF answers false; holds() is
     * the answer without his choice (is_allow: the screen still shows him the button to turn it back on).
     */
    public function has(?User $user, \BackedEnum|int $type): bool
    {
        $type = $type instanceof \BackedEnum ? $type->value : $type;

        return $this->holds($user, $type) && ! $this->switchedOff((int) $user?->id, $type);
    }

    /** the user holds it (an active VIP whose level carries it), whatever his own switch says */
    public function holds(?User $user, \BackedEnum|int $type): bool
    {
        $type = $type instanceof \BackedEnum ? $type->value : $type;

        return $this->holdsForId($user?->id, $type);
    }

    public function hasForId(int|string|null $userId, \BackedEnum|int $type): bool
    {
        $type = $type instanceof \BackedEnum ? $type->value : $type;

        return $this->holdsForId($userId, $type) && ! $this->switchedOff((int) $userId, $type);
    }

    private function switchedOff(int $userId, int $type): bool
    {
        return $userId > 0 && in_array($type, PrivilegeKinds::enforced(), true) && isset($this->level($userId)['off'][$type]);
    }

    public function holdsForId(int|string|null $userId, \BackedEnum|int $type): bool
    {
        $type = $type instanceof \BackedEnum ? $type->value : $type;
        $userId = (int) $userId;
        if ($userId <= 0) {
            return false;
        }

        return isset($this->level($userId)['types'][$type]);
    }

    /** the fixed colour the owner gave this behaviour (the coloured name), '' when none */
    public function color(?User $user, \BackedEnum|int $type): string
    {
        $type = $type instanceof \BackedEnum ? $type->value : $type;
        if (! $user || ! $this->has($user, $type)) {
            return '';
        }

        return (string) ($this->level((int) $user->id)['colors'][$type] ?? '');
    }

    /**
     * The product a privilege of an ITEM kind gives the user: the one on the highest running level that carries the kind and has an
     * enabled product of it, as the picture the app draws. null when he holds none (no VIP, the kind unregistered, he switched it off, no product).
     *
     * @return array{img:string,type:string}|null
     */
    public function item(int|string|null $userId, \BackedEnum|int $type): ?array
    {
        $type = $type instanceof \BackedEnum ? $type->value : $type;
        $userId = (int) $userId;
        if ($userId <= 0 || ! PrivilegeKinds::has($type) || PrivilegeKinds::isSwitch($type) || ! $this->hasForId($userId, $type)) {
            return null;
        }

        $levels = DB::table('users_vips as uv')
            ->join('o_vips as o', 'o.id', '=', 'uv.vip_id')
            ->join('vip_prev as vp', 'vp.o_vip_id', '=', 'o.id')
            ->join('vip_privileges as p', 'p.id', '=', 'vp.o_vip_privilege_id')
            ->where('uv.user_id', $userId)
            ->where('uv.is_used', 1)
            ->whereNull('uv.deleted_at')
            ->where(fn ($q) => $q->where('uv.expire', 0)->orWhere('uv.expire', '>=', now()->timestamp))
            ->where('p.type', $type)
            ->distinct()
            ->orderByDesc('o.level')
            ->pluck('o.level');

        $wares = app(\Modules\Vip\Contracts\VipWares::class);
        foreach ($levels as $level) {
            $ware = $wares->levelItems((int) $level, $type)->where('enable', 1)->first();
            if (! $ware) {
                continue;
            }
            $animation = trim((string) ($ware->img2 ?? ''));
            if ($animation !== '') {
                return ['img' => $animation, 'type' => (string) ($ware->image_type ?? '')];
            }
            $picture = trim((string) ($ware->show_img ?? ''));
            if ($picture !== '') {
                return ['img' => $picture, 'type' => 'png'];
            }
        }

        return null;
    }

    /**
     * Load the answers of a whole list of users in two queries (the level flags and the users' own switches), instead of
     * small queries per user. Call it once with the ids of the users a list is about to render; every later question about
     * them is then answered from memory.
     *
     * @param iterable<int|string|null> $userIds
     */
    public function preload(iterable $userIds): void
    {
        $ids = [];
        foreach ($userIds as $id) {
            $id = (int) $id;
            if ($id > 0 && ! isset($this->levelCache[$id])) {
                $ids[$id] = $id;
            }
        }
        foreach (array_chunk(array_values($ids), 500) as $chunk) {
            $this->loadLevels($chunk);
        }
    }

    /** @return array{types:array<int,true>,colors:array<int,string>,off:array<int,true>} */
    private function level(int $userId): array
    {
        if (! isset($this->levelCache[$userId])) {
            $this->loadLevels([$userId]);
        }

        return $this->levelCache[$userId];
    }

    /** @param int[] $userIds */
    private function loadLevels(array $userIds): void
    {
        $rows = DB::table('users_vips as uv')
            ->join('vip_prev as vp', 'vp.o_vip_id', '=', 'uv.vip_id')
            ->join('vip_privileges as p', 'p.id', '=', 'vp.o_vip_privilege_id')
            ->whereIn('uv.user_id', $userIds)
            ->where('uv.is_used', 1)
            ->whereNull('uv.deleted_at')
            ->where(fn ($q) => $q->where('uv.expire', 0)->orWhere('uv.expire', '>=', now()->timestamp))
            ->get(['uv.user_id', 'p.type', 'p.color']);

        $registered = array_flip(PrivilegeKinds::types());
        $rows = $rows->filter(fn ($row) => isset($registered[(int) $row->type]));

        $out = array_fill_keys($userIds, ['types' => [], 'colors' => [], 'off' => []]);
        // the kinds every level has (the VIP icon) come with any active VIP, picked on the level or not
        $defaults = PrivilegeKinds::defaults();
        if ($defaults !== []) {
            $active = DB::table('users_vips as uv')->whereIn('uv.user_id', $userIds)->where('uv.is_used', 1)->whereNull('uv.deleted_at')
                ->where(fn ($q) => $q->where('uv.expire', 0)->orWhere('uv.expire', '>=', now()->timestamp))
                ->distinct()->pluck('uv.user_id');
            foreach ($active as $uid) {
                foreach ($defaults as $kind) {
                    $out[(int) $uid]['types'][$kind] = true;
                }
            }
        }
        foreach ($rows as $row) {
            $uid = (int) $row->user_id;
            $out[$uid]['types'][(int) $row->type] = true;
            if ((string) ($row->color ?? '') !== '' && ! isset($out[$uid]['colors'][(int) $row->type])) {
                $out[$uid]['colors'][(int) $row->type] = (string) $row->color;
            }
        }
        // phase 2: the user's own switches, one query for every user who holds an enforced type through his level
        $holders = [];
        foreach ($out as $uid => $answer) {
            if (array_intersect_key($answer['types'], array_flip(PrivilegeKinds::enforced())) !== []) {
                $holders[] = $uid;
            }
        }
        foreach ($holders ? app(PrivilegeSwitches::class)->offTypes($holders) : [] as $uid => $off) {
            $out[$uid]['off'] = $off;
        }
        foreach ($out as $uid => $answer) {
            $this->levelCache[$uid] = $answer;
        }
    }

    public function forget(): void
    {
        $this->levelCache = [];
    }
}
