<?php

declare(strict_types=1);

namespace Tests\Feature\Support;

use App\Models\Code;
use App\Services\Otp\OtpCodes;
use App\Support\ActiveUsers;
use App\Support\DashboardCache;
use App\Support\UserActivityDays;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The base counts a day, a week and a month the way the whole product does (App\Support\Boundaries: the day from 00:00 GMT, the week from Sunday),
 * whatever APP_TIMEZONE says. Each test runs the server in Dubai (UTC+4) at 01:30 on 3 December, which is still 2 December in GMT: the old lines
 * (today(), now()->toDateString(), startOfDay()) said 3 December.
 */
final class BaseDaysAreTheUtcDayTest extends TestCase
{
    use DatabaseTransactions;

    private string $zone;

    private string $phpZone;

    protected function setUp(): void
    {
        parent::setUp();
        $this->zone = (string) config('app.timezone');
        $this->phpZone = date_default_timezone_get();
        config(['app.timezone' => 'Asia/Dubai']);
        date_default_timezone_set('Asia/Dubai');
        Carbon::setTestNow(Carbon::parse('2026-12-02 21:30:00', 'UTC'));
        Cache::flush();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        date_default_timezone_set($this->phpZone);
        config(['app.timezone' => $this->zone]);
        parent::tearDown();
    }

    public function test_a_day_of_activity_is_recorded_under_the_gmt_date(): void
    {
        $userId = (int) \App\Models\User::factory()->create()->id;

        UserActivityDays::record($userId, 'Android', 5);

        $this->assertSame(['2026-12-02'], DB::table('user_activity_days')->where('user_id', $userId)->pluck('day')->map(fn ($d) => (string) $d)->all());
    }

    public function test_a_person_seen_by_any_door_is_recorded_under_the_gmt_date_too(): void
    {
        $user = \App\Models\User::factory()->create();

        UserActivityDays::seen($user);

        $this->assertSame(['2026-12-02'], DB::table('user_activity_days')->where('user_id', $user->id)->pluck('day')->map(fn ($d) => (string) $d)->all());
    }

    public function test_the_active_today_range_starts_at_gmt_midnight(): void
    {
        [$from] = ActiveUsers::range('d');

        $this->assertSame('2026-12-02 00:00:00', $from->copy()->utc()->format('Y-m-d H:i:s'));
    }

    public function test_the_dashboard_cache_key_carries_the_gmt_date(): void
    {
        $this->assertStringEndsWith(':2026-12-02', DashboardCache::key('admin', 'home', 'all', []));
    }

    public function test_the_codes_sent_today_are_the_gmt_day_s(): void
    {
        $phone = 'qa-base-day@example.test';
        $stored = fn (string $utc) => Carbon::parse($utc, 'UTC')->setTimezone('Asia/Dubai')->format('Y-m-d H:i:s');
        foreach (['2026-12-02 03:00:00', '2026-12-02 10:00:00'] as $at) {
            Code::forceCreate(['phone' => $phone, 'code' => '123456', 'created_at' => $stored($at), 'updated_at' => $stored($at)]);
        }
        Code::forceCreate(['phone' => $phone, 'code' => '123456', 'created_at' => $stored('2026-12-01 23:00:00'), 'updated_at' => $stored('2026-12-01 23:00:00')]);

        $info = (new OtpCodes())->getCodeInfo($phone);

        $this->assertSame(2, (int) $info->count, 'the two sent on 2 December GMT; the one at 23:00 on the 1st is yesterday');
    }
}
