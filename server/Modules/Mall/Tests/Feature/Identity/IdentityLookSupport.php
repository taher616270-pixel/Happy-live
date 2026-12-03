<?php

declare(strict_types=1);

namespace Modules\Mall\Tests\Feature\Identity;

use App\Models\Setting;
use App\Models\User;
use App\Support\IdentityAttributes;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Rows for the tests of the identity look: a frame product, a pack on a user (written straight to the table: no model event), a VIP level with a coloured name. */
trait IdentityLookSupport
{
    protected function sendingIsOn(): void
    {
        Setting::query()->where('key', IdentityAttributes::SWITCH_KEY)->delete();
        Setting::query()->create(['key' => IdentityAttributes::SWITCH_KEY, 'value' => '1']);
        \App\Helpers\Common::forgetSettingCaches(IdentityAttributes::SWITCH_KEY);
    }

    protected function user(): User
    {
        // a row, not the factory: creating a user through the model also writes the store's column of user_settings, which a database that did not install the store lacks
        $id = (int) DB::table('users')->insertGetId(['name' => 'IdLook', 'uid' => random_int(10000000, 99999999), 'coin_balance' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $user = User::query()->findOrFail($id);
        Cache::forget(IdentityAttributes::pendingKey($user->id));

        return $user;
    }

    protected function frameWare(string $img2 = 'qa/frame2.svga', string $type = 'svga', ?string $img1 = 'qa/frame1.png', int $wareType = 4): int
    {
        return (int) DB::table('wares')->insertGetId([
            'name' => 'idlook ' . uniqid(), 'type' => $wareType, 'get_type' => 4, 'price' => 1, 'expire' => 30,
            'img1' => $img1, 'img2' => $img2, 'image_type' => $type, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    protected function packOf(User $user, int $ware, int $type = 4, int $used = 1, ?int $expire = null): int
    {
        return (int) DB::table('packs')->insertGetId([
            'user_id' => $user->id, 'type' => $type, 'get_type' => 4, 'target_id' => $ware, 'num' => 1, 'days' => 5,
            'is_read' => 1, 'is_used' => $used, 'using' => 1, 'expire' => $expire ?? time() + 86400 * 5,
            'receive_type' => 'wares-dash-dedicate', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** a user who holds a VIP level whose coloured name is $color */
    protected function userWithColoredName(string $color): User
    {
        $level = random_int(100, 900);
        $vipId = (int) DB::table('o_vips')->insertGetId([
            'level' => $level, 'name' => 'L' . $level, 'img' => 'q.png', 'price' => 1, 'expire' => 30, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $privilege = (int) DB::table('vip_privileges')->insertGetId([
            'name' => 'P18-' . $level, 'title' => 't', 'img1' => 'a.png', 'img2' => 'b.png', 'type' => 18, 'color' => $color, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('vip_prev')->insert(['o_vip_id' => $vipId, 'o_vip_privilege_id' => $privilege]);
        $user = $this->user();
        DB::table('users_vips')->insert([
            'user_id' => $user->id, 'vip_id' => $vipId, 'level' => $level, 'is_used' => 1, 'expire' => time() + 86400 * 30, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $user;
    }
}
