<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Tests\Feature\Regression;

use App\Models\Admin;
use App\Models\User;
use App\Support\FeatureCalls;
use Carbon\Carbon;
use Encore\Admin\Facades\Admin as AdminFacade;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\AgencyApp\Entities\MonthlyDiamondReceive;
use Modules\AgencyApp\Entities\TargetGeneration;
use Modules\AgencyApp\Http\Controllers\Admin\AgencyController as AdminAgencyController;
use Modules\AgencyApp\Services\Earnings\TargetEarningCloseLedger;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;
use Modules\AgencyApp\Tests\Concerns\BuildsHostWithTargetsWorld;
use Tests\Concerns\ProvisionsAdminRbac;

/**
 * 1.7.90 (Mariam 11-17, P2 on 1.7.89): the member stay the panel opens for an owner it replaces carries the join_date of the owner stay it
 * closes. A stay that began at the change made the old owner's host centre read his month from that moment: 150,000 diamonds and 3 hours
 * on the 10th showed as 0 / 00:00:00 / 0 days after a change on the 15th, while the engine still paid him the level.
 */
final class OldOwnerHostCentreAfterTransferTest extends AgencyRegressionTestCase
{
    use BuildsHostWithTargetsWorld;
    use ProvisionsAdminRbac;

    private array $world;
    private int $adminId;
    private array $tokens = [];

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::create(2026, 10, 15, 12, 0, 0, 'UTC'));
        foreach (['timezone' => 'UTC', 'agency_target_diamonds_per_usd' => '1000', 'hours_days' => '2', 'agency_target_period' => 'monthly'] as $key => $value) {
            DB::table('settings')->updateOrInsert(['key' => $key], ['value' => $value, 'created_at' => now(), 'updated_at' => now()]);
            \App\Helpers\Common::forgetSettingCaches($key);
        }
        Cache::flush();
        Cache::forever('host_agency', 1);
        $this->world = $this->buildHostWithTargetsWorld(974391);
        $this->adminId = (int) DB::table('admin_users')->insertGetId([
            'id' => random_int(700_000_000, 749_999_999),
            'email' => 'oo-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'old owner admin', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $this->adminId, 'created_at' => now(), 'updated_at' => now()]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Cache::flush();
        parent::tearDown();
    }

    public function test_the_old_owner_centre_shows_his_month_after_the_panel_replaces_him(): void
    {
        [$owner, $agency] = $this->ownerWithWorkOnThe10th();
        $before = $this->centre($owner);
        $this->assertSame(['150K', '03:00:00', 1], $this->shown($before), 'the centre before the change');

        $this->changeOwner($agency);

        $stay = DB::table('users_joined_agencies')->where('user_id', $owner->id)->where('agency_id', $agency)->whereNull('leave_date')->first();
        $this->assertNotNull($stay, 'the old owner has an open stay (1.7.89)');
        $this->assertSame(2, (int) $stay->type);
        $this->assertSame('2026-10-01', substr((string) $stay->join_date, 0, 10), 'the member stay carries the owner stay\'s join_date, not the moment of the change');

        $after = $this->centre($owner);
        $this->assertSame(['150K', '03:00:00', 1], $this->shown($after), 'the centre after the change shows the same month');
        $this->assertSame($before['percentage_achieved'] ?? null, $after['percentage_achieved'] ?? null);

        $this->assertNull(
            TargetEarningCloseLedger::agencyMismatch((int) $owner->id, $agency, null, '2026-10-14'),
            'a window that ended before the change still belongs to the agency he was in all along'
        );
    }

    /**
     * the closed owner stay and the open member stay share a join_date: the centre and the agency's targets list read the open one, so
     * work after the change counts, and a salary row the sweep writes after the change is his
     */
    public function test_work_after_the_change_is_in_the_centre_too(): void
    {
        [$owner, $agency] = $this->ownerWithWorkOnThe10th();
        $this->changeOwner($agency);

        Carbon::setTestNow(Carbon::create(2026, 10, 17, 12, 0, 0, 'UTC'));
        $this->giveWork($owner, 50000, 2.0, 16);

        $this->assertSame(['200K', '05:00:00', 2], $this->shown($this->centre($owner)));

        $this->assertSame(0, DB::table('user_target_earnings')->where('user_id', $owner->id)->count(), 'no salary row before the sweep');
        Cache::flush();
        Cache::forever('host_agency', 1);
        (new \Modules\AgencyApp\Services\Earnings\HostEarningsService($owner->fresh(), month: 10, year: 2026))->calculateTarget(10, 2026);
        $agencyShare = (float) DB::table('user_target_earnings')->where('user_id', $owner->id)->where('is_finished', 0)->value('agency_earning_usd');
        $this->assertSame(7.0, $agencyShare, 'the sweep after the change wrote his row');

        $request = \Illuminate\Http\Request::create('/api/x', 'GET', ['month' => 10, 'year' => 2026]);
        app()->instance('request', $request);
        $row = (new \Modules\AgencyApp\Transformers\Api\V1\AgencyUsersTargetResource(User::find($owner->id)))->withMonth(2026, 10)->resolve($request);
        $this->assertSame(7.0, $row['target_earning'], 'the targets list reads his row through his open stay');
    }

    /** @return array{0: User, 1: int} */
    private function ownerWithWorkOnThe10th(): array
    {
        $owner = $this->world['owner'];
        $agency = (int) $this->world['agency']->id;
        DB::table('agency_join_requests')->insert(['user_id' => $owner->id, 'agency_id' => $agency, 'status' => 1, 'created_at' => '2026-10-01', 'updated_at' => '2026-10-01']);
        DB::table('users_joined_agencies')->insert(['agency_id' => $agency, 'user_id' => $owner->id, 'type' => 1, 'join_date' => '2026-10-01', 'created_at' => now(), 'updated_at' => now()]);
        TargetGeneration::startNew([['diamonds' => 100000, 'usd' => 70, 'host_usd' => 70, 'agency_usd' => 7, 'bd_usd' => 0, 'hours' => 2, 'days' => 1]], Carbon::create(2026, 1, 1));
        $this->giveWork($owner, 150000, 3.0, 10);

        return [$owner, $agency];
    }

    private function giveWork(User $host, int $diamonds, float $hours, int $day): void
    {
        $agency = (int) $this->world['agency']->id;
        $row = MonthlyDiamondReceive::firstOrNew(['user_id' => $host->id, 'agency_id' => $agency, 'month' => 10, 'year' => 2026]);
        $row->monthly_diamond_received = (int) $row->monthly_diamond_received + $diamonds;
        $row->save();
        $at = sprintf('2026-10-%02d 15:00:00', $day);
        DB::table('gift_logs')->insert([
            'type' => 2, 'giftId' => 1, 'giftName' => 'QA', 'giftNum' => 1, 'giftPrice' => $diamonds, 'roomowner_id' => 0, 'sender_id' => 0,
            'receiver_id' => $host->id, 'agency_id' => $agency, 'is_play' => 2, 'created_at' => $at, 'updated_at' => $at,
        ]);
        $start = Carbon::parse(sprintf('2026-10-%02d 10:00:00', $day), 'UTC');
        DB::table('live_times')->insert([
            'uid' => $host->id, 'hours' => $hours, 'days' => 1, 'start_time' => $start->getTimestamp(),
            'end_time' => (string) $start->copy()->addMinutes((int) ($hours * 60))->getTimestamp(), 'created_at' => $start, 'updated_at' => $start,
        ]);
    }

    private function changeOwner(int $agencyId): void
    {
        $next = User::factory()->create(['type_user' => 1]);
        $bd = [];
        if (FeatureCalls::call('bd.installed', false)) {
            $bd = ['bd_id' => (string) DB::table('admin_users')->insertGetId(['id' => random_int(750_000_000, 799_999_999), 'email' => null, 'password' => bcrypt('x'), 'name' => 'bd', 'type' => 'bd', 'default' => 0, 'created_at' => now(), 'updated_at' => now()])];
        }

        \Illuminate\Support\Facades\Auth::shouldUse('admin');
        AdminFacade::guard()->login(Admin::find($this->adminId));
        $data = ['app_owner_id' => (string) $next->id, 'name' => 'QA-WORLD-AGENCY-' . $agencyId, 'status' => 1, 'phone' => '30' . $agencyId, 'phone_code' => '+20', '_method' => 'PUT'] + $bd;
        $request = \Illuminate\Http\Request::create('/admin/agencies/' . $agencyId, 'PUT', $data);
        $request->setRouteResolver(fn () => \Illuminate\Support\Facades\Route::getRoutes()->match($request));
        app()->instance('request', $request);
        app(AdminAgencyController::class)->update($agencyId);

        $this->assertSame((int) $next->id, (int) DB::table('agencies')->where('id', $agencyId)->value('app_owner_id'), 'the panel changed the owner');
    }

    private function centre(User $user): array
    {
        Cache::flush();
        Cache::forever('host_agency', 1);
        $token = $this->tokens[$user->id] ??= $user->createToken('p')->plainTextToken;
        Cache::forget('latest_token_id_' . $user->id);

        $response = $this->withHeader('Authorization', 'Bearer ' . $token)->postJson('/api/agencies/host-reports', ['month' => '10', 'year' => 2026]);
        $response->assertOk();

        return (array) $response->json('data');
    }

    /** @return array{0: string, 1: string, 2: int} diamonds (as the centre writes them: 150K), hours on the mic, active days */
    private function shown(array $centre): array
    {
        return [(string) ($centre['diamonds'] ?? ''), (string) ($centre['live_minutes'] ?? ''), (int) ($centre['active_days'] ?? -1)];
    }
}
