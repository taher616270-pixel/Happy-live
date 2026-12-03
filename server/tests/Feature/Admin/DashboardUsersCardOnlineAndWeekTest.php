<?php

namespace Tests\Feature\Admin;

use App\Helpers\Common;
use App\Models\Admin;
use App\Models\Setting;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * statistics/stats-data, the Users card: "online now" is the OnlineNow rule (users.online = 1 AND a request in the last window), not the bare
 * users.online flag the old dashboard counted (a phone that died keeps the flag at 1 for ever); "this week" is Sunday to Saturday, not Carbon's Monday to Sunday.
 */
class DashboardUsersCardOnlineAndWeekTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('The panel needs the MySQL schema.');
        }

        Cache::flush();
        Carbon::setTestNow('2026-10-14 14:30:00'); // a Wednesday

        $id = (int) DB::table('admin_users')->insertGetId(['email' => 'ow_' . uniqid() . '@x.com', 'password' => bcrypt('x'), 'name' => 'OW', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now()]);
        $roleId = $this->adminRoleId('administrator', ['name' => 'Administrator']);
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();
        $this->actingAs(Admin::findOrFail($id), 'admin');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function person(array $columns): void
    {
        DB::table('users')->insert($columns + ['name' => 'OW', 'uid' => '79' . random_int(100000, 999999),
            'created_at' => '2026-09-01 10:00:00', 'updated_at' => now()]);
    }

    private function setting(string $key, string $value): void
    {
        Common::withGuardedKeyWrite(fn () => Setting::updateOrCreate(['key' => $key], ['value' => $value]));
        Cache::flush();
    }

    private function card(string $key): int
    {
        Cache::flush();
        $response = $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])->get('/admin/statistics/stats-data');
        $response->assertOk();

        return (int) $response->json('data.' . $key);
    }

    public function test_online_now_needs_a_request_inside_the_window_not_just_the_flag(): void
    {
        $before = $this->card('onlineUser');

        $this->person(['online' => 1, 'last_seen_at' => now()->subSeconds(30)]);   // connected
        $this->person(['online' => 1, 'last_seen_at' => null]);                      // flag only: never seen
        $this->person(['online' => 1, 'last_seen_at' => now()->subMinutes(10)]);   // the phone died
        $this->person(['online' => 0, 'last_seen_at' => now()]);                     // signed out

        $this->assertSame(1, $this->card('onlineUser') - $before);
    }

    public function test_this_week_is_sunday_to_saturday_whatever_old_week_rows_a_server_still_holds(): void
    {
        $before = $this->card('newSignUpsThisWeek');
        // an old server may still hold the retired rows; nothing reads them any more
        $this->setting('week_start', 'MONDAY');
        $this->setting('week_end', 'SUNDAY');

        foreach (['2026-10-10 23:59:59', '2026-10-11 00:00:00', '2026-10-11 12:00:00', '2026-10-17 23:59:59', '2026-10-18 00:00:00'] as $at) {
            $this->person(['created_at' => $at]);
        }
        $this->assertSame(3, $this->card('newSignUpsThisWeek') - $before, 'Sunday 11th to Saturday 17th');
    }
}
