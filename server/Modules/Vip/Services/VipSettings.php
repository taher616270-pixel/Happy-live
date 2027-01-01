<?php

declare(strict_types=1);

namespace Modules\Vip\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Vip\Contracts\VipWares;
use Modules\Vip\Entities\OVip;
use Modules\Vip\Support\Privileges\PrivilegeKinds;
use Modules\Vip\Support\Privileges\PrivilegeSwitches;

/**
 * The "VIP Settings" screen: EVERY privilege the installed features registered, each with its on/off button (when the kind has one), whether
 * the user's level unlocks it, and the lowest level that does ("Available in VIP 2"). One list, one vocabulary: a feature only registers its kind
 * (PrivilegeKinds) and asks `vip.privilege_has` before acting; it never owns a settings page.
 */
final class VipSettings
{
    /**
     * @return array{level:?int, unlocked:int, total:int, privileges:list<array<string,mixed>>}
     */
    public function for(User $user): array
    {
        $gate = PrivilegeGate::make();
        $kinds = PrivilegeKinds::all();
        $rows = PrivilegeKinds::query()->get()->keyBy(fn ($p) => (int) $p->type);
        $levels = $this->lowestLevels(array_keys($kinds));
        $names = OVip::query()->pluck('name', 'level');
        $wares = app(VipWares::class);
        $enforced = array_flip(PrivilegeKinds::enforced());
        $out = [];
        $unlocked = 0;

        foreach ($kinds as $type => $data) {
            $row = $rows->get($type);
            $holds = $gate->holds($user, $type);
            $switchable = isset($enforced[$type]);
            $unlocked += $holds ? 1 : 0;
            $min = $levels[$type] ?? null;
            $out[] = [
                'type' => $type,
                'name' => $wares->typeLabel($type, $row ? \App\Support\I18n\Translated::of($row, 'name') : PrivilegeKinds::nameOf($type)),
                'title' => $row ? \App\Support\I18n\Translated::of($row, 'title') : (string) ($data['title'] ?? ''),
                'img1' => $row?->img1,
                'img2' => $row?->img2,
                'unlocked' => $holds,
                'switchable' => $switchable,
                // the button reads ON for what he never switched, and OFF for a locked privilege (nothing runs)
                'is_on' => $holds && (! $switchable || $gate->has($user, $type)),
                'min_level' => $min,
                'min_level_name' => $min === null ? null : (string) ($names[$min] ?? ''),
            ];
        }

        return ['level' => $this->activeLevel($user), 'unlocked' => $unlocked, 'total' => count($out), 'privileges' => $out];
    }

    /** the level of his running VIP, null when none runs */
    public function activeLevel(User $user): ?int
    {
        $level = DB::table('users_vips')->where('user_id', $user->id)->where('is_used', 1)->whereNull('deleted_at')
            ->where(fn ($q) => $q->where('expire', 0)->orWhere('expire', '>=', now()->timestamp))->max('level');

        return $level === null ? null : (int) $level;
    }

    /**
     * Turn one privilege on or off for the user. Only a kind with a button, and only one his level unlocks (a locked one has nothing to switch).
     *
     * @return 'ok'|'unknown'|'no_switch'|'locked'
     */
    public function switch(User $user, int $type, bool $on): string
    {
        if (! PrivilegeKinds::has($type)) {
            return 'unknown';
        }
        if (! in_array($type, PrivilegeKinds::enforced(), true)) {
            return 'no_switch';
        }
        $gate = PrivilegeGate::make();
        if (! $gate->holds($user, $type)) {
            return 'locked';
        }
        app(PrivilegeSwitches::class)->set((int) $user->id, $type, $on);
        $gate->forget();

        return 'ok';
    }

    /** @param list<int> $types @return array<int,int> type => the lowest level whose privileges carry it (a kind every level has: the lowest level there is) */
    private function lowestLevels(array $types): array
    {
        $out = [];
        $rows = DB::table('vip_prev as vp')
            ->join('vip_privileges as p', 'p.id', '=', 'vp.o_vip_privilege_id')
            ->join('o_vips as o', 'o.id', '=', 'vp.o_vip_id')
            ->whereIn('p.type', $types)->whereNotNull('o.level')
            ->groupBy('p.type')
            ->get(['p.type', DB::raw('MIN(o.level) as min_level')]);
        foreach ($rows as $row) {
            $out[(int) $row->type] = (int) $row->min_level;
        }
        $lowest = OVip::query()->min('level');
        foreach (PrivilegeKinds::defaults() as $kind) {
            $out[$kind] = $lowest === null ? null : (int) $lowest;
        }

        return array_filter($out, fn ($v) => $v !== null);
    }
}
