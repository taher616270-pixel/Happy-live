<?php

declare(strict_types=1);

namespace Modules\Vip\Tests\Support;

use Illuminate\Support\Facades\DB;

/**
 * Phase 3: a behaviour privilege (hide visits, coloured name ...) is held ONLY through an active VIP whose level
 * carries the flag; an old behaviour pack grants nothing. A test that needs a user who holds one gives him a running VIP like this.
 */
trait GrantsBehaviourByVip
{
    /**
     * @param int[] $types
     * @param array<int,string> $colors type => the colour the privilege carries (the coloured name)
     * @param int|null $expire the subscription's end (a unix time; null = 20 days from now, 0 = no end, in the past = an ended subscription)
     */
    protected function grantBehaviourByVip(int $userId, array $types, array $colors = [], ?int $expire = null): int
    {
        $taken = array_merge(DB::table('wares')->pluck('level')->all(), DB::table('o_vips')->pluck('level')->all());
        $level = array_values(array_diff(range(130, 400), array_map('intval', $taken)))[0];
        $vipId = DB::table('o_vips')->insertGetId(['level' => $level, 'name' => 'gb-vip', 'price' => 1, 'expire' => 30, 'img' => 'x.png', 'created_at' => now(), 'updated_at' => now()]);
        foreach ($types as $type) {
            $pid = DB::table('vip_privileges')->insertGetId(['name' => "gb-{$type}", 'type' => $type, 'color' => $colors[$type] ?? null, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('vip_prev')->insert(['o_vip_id' => $vipId, 'o_vip_privilege_id' => $pid]);
        }

        return (int) DB::table('users_vips')->insertGetId([
            'user_id' => $userId, 'vip_id' => $vipId, 'level' => $level, 'type' => 1, 'qty' => 1, 'days' => 30, 'is_used' => 1, 'using' => 1, 'num_used' => 1,
            'expire' => $expire ?? time() + 86400 * 20, 'receive_type' => 'gb-test', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
