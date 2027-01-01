<?php

declare(strict_types=1);

namespace Modules\Vip\Tests\Feature\Privileges;

use App\Models\User;
use Modules\Vip\Services\PrivilegeGate;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * #1309 phase 3, the differential: does PrivilegeGate answer for every kind of row a client can hold exactly what the VIP level flag
 * (vip_prev) alone answers? The owner's rule: "how does he get a privilege without a VIP?" - a privilege is a flag on an active VIP's
 * level and nothing else. The Gate used to fall back to behaviour packs written before behaviours stopped having packs.
 *
 * Each scenario is a state a real row can be in; the oracle is written independently of the Gate (one SQL on users_vips + vip_prev).
 * Rows written by the activation (the VIP's own packs) must never differ. The two states that CAN differ (an old pack with no VIP, and a
 * pack of an active VIP whose level no longer carries the flag) are the ones the removal turns off: they are listed, and the read-only
 * probe Modules/Vip/deploy/oneoff/probe-legacy-behaviour-packs.php counts them on a real database before the fallback is removed.
 */
final class PrivilegeGateLevelOnlyDifferentialTest extends TestCase
{
    use \Modules\Vip\Tests\Support\RegistersLegacyKinds;

    use DatabaseTransactions;

    /** scenarios whose Gate answer may differ from the level-only answer (empty once the fallback is gone) */
    private const MAY_DIFFER = [];

    private const TYPES = [13, 18, 22];

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        PrivilegeGate::make()->forget();
    }

    private function vip(array $carries): array
    {
        $taken = array_merge(DB::table('wares')->pluck('level')->all(), DB::table('o_vips')->pluck('level')->all());
        $level = array_values(array_diff(range(40, 120), array_map('intval', $taken)))[0];
        $id = DB::table('o_vips')->insertGetId(['level' => $level, 'name' => 'dl-vip', 'price' => 1, 'expire' => 30, 'img' => 'x.png', 'created_at' => now(), 'updated_at' => now()]);
        foreach ($carries as $type) {
            $pid = DB::table('vip_privileges')->insertGetId(['name' => "dl-{$type}", 'type' => $type, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('vip_prev')->insert(['o_vip_id' => $id, 'o_vip_privilege_id' => $pid]);
        }

        return [$id, $level];
    }

    private function subscription(int $userId, int $vipId, int $level, array $over = []): int
    {
        return DB::table('users_vips')->insertGetId($over + [
            'user_id' => $userId, 'vip_id' => $vipId, 'level' => $level, 'type' => 1, 'qty' => 1, 'days' => 7, 'is_used' => 1, 'using' => 1, 'num_used' => 1,
            'expire' => time() + 86400 * 5, 'receive_type' => 'dl', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function pack(int $userId, int $type, array $over = []): void
    {
        DB::table('packs')->insert($over + [
            'user_id' => $userId, 'get_type' => 1, 'type' => $type, 'target_id' => 1, 'num' => 1, 'expire' => 0, 'days' => 7, 'use_num' => 0, 'using' => 0,
            'is_used' => 1, 'vip_user_id' => null, 'receive_type' => 'dl', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** the level-only answer, written without the Gate */
    private function levelOnly(int $userId, int $type): bool
    {
        return DB::table('users_vips as uv')
            ->join('vip_prev as vp', 'vp.o_vip_id', '=', 'uv.vip_id')
            ->join('vip_privileges as p', 'p.id', '=', 'vp.o_vip_privilege_id')
            ->where('uv.user_id', $userId)->where('uv.is_used', 1)->whereNull('uv.deleted_at')
            ->where(fn ($q) => $q->where('uv.expire', 0)->orWhere('uv.expire', '>=', time()))
            ->where('p.type', $type)->exists();
    }

    /** @return array<string, callable(int):void> scenario name => builds the rows for a fresh user, for every type in TYPES */
    private function scenarios(): array
    {
        return [
            'activation: active VIP with the flag + its pack in use' => function (int $u) {
                [$vip, $lvl] = $this->vip(self::TYPES);
                $uv = $this->subscription($u, $vip, $lvl);
                foreach (self::TYPES as $t) { $this->pack($u, $t, ['vip_user_id' => $uv]); }
            },
            'activation: same, the user switched the pack off' => function (int $u) {
                [$vip, $lvl] = $this->vip(self::TYPES);
                $uv = $this->subscription($u, $vip, $lvl);
                foreach (self::TYPES as $t) { $this->pack($u, $t, ['vip_user_id' => $uv, 'is_used' => 0]); }
            },
            'active VIP with the flag, no pack at all' => function (int $u) {
                [$vip, $lvl] = $this->vip(self::TYPES);
                $this->subscription($u, $vip, $lvl);
            },
            'VIP with no end (expire 0)' => function (int $u) {
                [$vip, $lvl] = $this->vip(self::TYPES);
                $uv = $this->subscription($u, $vip, $lvl, ['expire' => 0]);
                foreach (self::TYPES as $t) { $this->pack($u, $t, ['vip_user_id' => $uv]); }
            },
            'expired VIP + its pack' => function (int $u) {
                [$vip, $lvl] = $this->vip(self::TYPES);
                $uv = $this->subscription($u, $vip, $lvl, ['expire' => time() - 100]);
                foreach (self::TYPES as $t) { $this->pack($u, $t, ['vip_user_id' => $uv]); }
            },
            'deleted VIP + its pack' => function (int $u) {
                [$vip, $lvl] = $this->vip(self::TYPES);
                $uv = $this->subscription($u, $vip, $lvl, ['deleted_at' => now()]);
                foreach (self::TYPES as $t) { $this->pack($u, $t, ['vip_user_id' => $uv]); }
            },
            'VIP main button off + its pack' => function (int $u) {
                [$vip, $lvl] = $this->vip(self::TYPES);
                $uv = $this->subscription($u, $vip, $lvl, ['is_used' => 0, 'using' => 0]);
                foreach (self::TYPES as $t) { $this->pack($u, $t, ['vip_user_id' => $uv]); }
            },
            'unopened (staged) VIP + its unopened pack' => function (int $u) {
                [$vip, $lvl] = $this->vip(self::TYPES);
                $uv = $this->subscription($u, $vip, $lvl, ['is_used' => 0, 'using' => 0, 'num_used' => 0, 'expire' => null]);
                foreach (self::TYPES as $t) { $this->pack($u, $t, ['vip_user_id' => $uv, 'expire' => null, 'is_used' => 0]); }
            },
            'expired pack, no VIP' => function (int $u) {
                foreach (self::TYPES as $t) { $this->pack($u, $t, ['expire' => time() - 100]); }
            },
            'deleted pack, no VIP' => function (int $u) {
                foreach (self::TYPES as $t) { $this->pack($u, $t, ['deleted_at' => now()]); }
            },
            'old pack in use, NO VIP' => function (int $u) {
                foreach (self::TYPES as $t) { $this->pack($u, $t); }
            },
            'old pack in use, a VIP that is active but whose level lacks the flag' => function (int $u) {
                [$vip, $lvl] = $this->vip([]);
                $uv = $this->subscription($u, $vip, $lvl);
                foreach (self::TYPES as $t) { $this->pack($u, $t, ['vip_user_id' => $uv]); }
            },
        ];
    }

    public function test_the_gate_answers_exactly_what_the_level_flag_answers_for_every_kind_of_row(): void
    {
        $differ = [];
        foreach ($this->scenarios() as $name => $build) {
            $user = User::factory()->create();
            $build($user->id);
            PrivilegeGate::make()->forget();
            foreach (self::TYPES as $type) {
                if (PrivilegeGate::make()->holdsForId($user->id, $type) !== $this->levelOnly($user->id, $type)) {
                    $differ[$name] = true;
                }
            }
        }

        $this->assertSame(self::MAY_DIFFER, array_keys($differ), 'the scenarios where the Gate and the level flag disagree');
    }

    public function test_a_user_with_no_active_vip_holds_no_privilege_whatever_packs_he_has(): void
    {
        $user = User::factory()->create();
        foreach (self::TYPES as $t) {
            $this->pack($user->id, $t);
        }
        PrivilegeGate::make()->forget();

        foreach (self::TYPES as $t) {
            $this->assertFalse(PrivilegeGate::make()->has($user, $t), "type {$t}: the owner's rule, no VIP no privilege");
        }
    }
}
