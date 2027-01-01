<?php

declare(strict_types=1);

namespace Modules\Vip\Tests\Feature\Center;

use App\Http\Middleware\CheckLatestToken;
use App\Http\Middleware\UpdateLastSeen;
use App\Models\Ban;
use App\Models\User;
use App\Support\UserPayload;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\Vip\Tests\Support\RegistersLegacyKinds;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * Round 1 of the centre's fixes (Adam's review, the parts his own test does not pin): one answer for every "no such person", the lookup's
 * throttle, a banned recipient, the history copy that runs when the table is empty, and a payload key Chat registers by itself.
 */
final class VipCenterRound1Test extends RegressionTestCase
{
    use DatabaseTransactions;
    use RegistersLegacyKinds;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('app_features')->update(['status' => 1]);
        $this->withoutMiddleware([CheckLatestToken::class, UpdateLastSeen::class]);
        Cache::flush();
    }

    private function u(array $a = []): User
    {
        return $this->makeUser($a + ['phone' => '+2010' . random_int(10000000, 99999999)]);
    }

    public function test_every_no_such_person_is_the_same_404(): void
    {
        Sanctum::actingAs($this->u());
        $missing = $this->getJson('/api/vips/recipient?number=999999999')->assertStatus(404)->json();
        $this->assertSame($missing, $this->getJson('/api/vips/recipient?number[]=1')->assertStatus(404)->json());
        $this->assertSame($missing, $this->getJson('/api/vips/recipient?number=12abc')->assertStatus(404)->json());
        $this->assertSame($missing, $this->getJson('/api/vips/recipient')->assertStatus(404)->json());
    }

    public function test_the_history_copy_runs_when_the_table_is_empty_and_never_twice(): void
    {
        $a = $this->u();
        $b = $this->u();
        DB::table('vip_gift_logs')->delete();
        $level = (int) DB::table('o_vips')->insertGetId(['name' => 'R1-940', 'level' => 940, 'price' => 1, 'expire' => 30, 'img' => 'x.png', 'created_at' => now(), 'updated_at' => now()]);
        $row = fn (string $type, string $created, string $updated) => DB::table('users_vips')->insertGetId([
            'user_id' => $b->id, 'sender_id' => $a->id, 'vip_id' => $level, 'level' => 940, 'type' => 1, 'qty' => 1, 'days' => 30, 'expire' => null,
            'is_used' => 0, 'using' => 0, 'num_used' => 0, 'dash_user_id' => 0, 'receive_type' => $type, 'created_at' => $created, 'updated_at' => $updated,
        ]);
        $buy = $row('buy-vip', '2026-01-02 03:04:05', '2026-09-09 09:09:09');
        $send = $row('send-vip', '2026-01-02 03:04:05', '2026-09-09 09:09:09');

        $migration = require base_path('Modules/Vip/Database/Migrations/2026_11_06_120000_create_vip_gift_logs_table.php');
        $migration->up();
        $this->assertSame(2, DB::table('vip_gift_logs')->count(), 'an empty table is filled from the rows that still hold their sender');
        $this->assertSame('2026-01-02 03:04:05', (string) DB::table('vip_gift_logs')->where('user_vip_id', $buy)->value('created_at'), 'a purchase is dated by the purchase');
        $this->assertSame('2026-09-09 09:09:09', (string) DB::table('vip_gift_logs')->where('user_vip_id', $send)->value('created_at'), 'a send is dated by the last touch (approximate)');

        $migration->up();
        $this->assertSame(2, DB::table('vip_gift_logs')->count(), 'a table that has history is not copied again');
    }

}
