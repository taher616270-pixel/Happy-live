<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Tests\Feature\Agencies;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Modules\AgencyApp\Entities\UserTargetEarning;
use Modules\AgencyApp\Support\AgencyLeaveSettings;
use Tests\TestCase;

/**
 * Owner 11-16: who takes a host out of his agency is one setting with three choices, and the day window is gone.
 *   self   the host leaves by himself, whenever he likes (the default); the owner cannot remove him;
 *   owner  the agency owner removes the host, whenever he likes; the host cannot leave by himself;
 *   admin  neither: only the platform admin, from the panel.
 * Whatever the mode, every way out closes the host's rows as a transfer (HostTransferCarryTest holds the money).
 */
final class HostLeaveModeTest extends TestCase
{
    use DatabaseTransactions;

    private int $agency;

    private User $owner;

    private User $host;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
            \App\Http\Middleware\AppFeatureEnable::class,
        ]);
        $this->owner = User::factory()->create();
        Schema::disableForeignKeyConstraints();
        $this->agency = (int) DB::table('agencies')->insertGetId([
            'name' => 'QA-LEAVE-' . uniqid(), 'type' => 1, 'country_id' => 0, 'app_owner_id' => $this->owner->id, 'coins' => 0,
            'phone' => (string) random_int(10000000, 99999999), 'phone_code' => '+20', 'status' => 1, 'is_frozen' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        Schema::enableForeignKeyConstraints();
        DB::table('users')->where('id', $this->owner->id)->update(['agency_id' => $this->agency]);
        $this->host = User::factory()->create(['agency_id' => $this->agency, 'type_user' => 1, 'is_host' => 1]);
        // the switch and the day window of old servers are gone: none of them may hold the host back
        DB::table('settings')->whereIn('key', ['host_can_leave_agency', 'leave_from_day', 'leave_to_day'])->delete();
    }

    private function mode(?string $mode): void
    {
        DB::table('settings')->where('key', AgencyLeaveSettings::MODE_KEY)->delete();
        if ($mode !== null) {
            DB::table('settings')->insert(['key' => AgencyLeaveSettings::MODE_KEY, 'value' => $mode]);
        }
        Cache::flush();
    }

    private function leave()
    {
        Sanctum::actingAs($this->host->fresh());

        return $this->postJson('/api/agencies/request-leave-agency');
    }

    private function ownerRemoves()
    {
        Sanctum::actingAs($this->owner->fresh());

        return $this->postJson('/api/agencies/kick-of-agency', ['user_id' => $this->host->id]);
    }

    private function inAgency(): bool
    {
        return (int) DB::table('users')->where('id', $this->host->id)->value('agency_id') === $this->agency;
    }

    public function test_by_default_the_host_leaves_by_himself_now_and_the_owner_cannot_remove_him(): void
    {
        $this->mode(null);
        $this->assertSame(AgencyLeaveSettings::MODE_SELF, AgencyLeaveSettings::mode());

        $this->ownerRemoves();
        $this->assertTrue($this->inAgency(), 'the owner removes nobody in "self"');

        $response = $this->leave()->assertOk();
        $this->assertTrue((bool) $response->json('success'), (string) $response->getContent());
        $this->assertFalse($this->inAgency(), 'he is out at once - no request left waiting');
        $this->assertSame(0, DB::table('leave_agency_requests')->where('user_id', $this->host->id)->count(), 'no request that nobody answers');
    }

    public function test_owner_mode_the_owner_removes_the_host_who_cannot_leave(): void
    {
        $this->mode(AgencyLeaveSettings::MODE_OWNER);

        $refused = $this->leave();
        $this->assertFalse((bool) $refused->json('success'));
        $this->assertSame(__('agencyapp::api_responses.host_leaves_through_the_owner'), $refused->json('message'));
        $this->assertTrue($this->inAgency());

        $this->assertTrue((bool) $this->ownerRemoves()->json('success'));
        $this->assertFalse($this->inAgency(), 'the owner took him out');
    }

    public function test_admin_mode_neither_leaves_nor_removes_but_the_admin_takes_him_out(): void
    {
        $this->mode(AgencyLeaveSettings::MODE_ADMIN);

        $this->assertFalse((bool) $this->leave()->json('success'));
        $this->ownerRemoves();
        $this->assertTrue($this->inAgency(), 'nobody in the app');

        $user = $this->host->fresh();
        DB::transaction(fn () => app(\Modules\AgencyApp\Support\Agencies\AgencyMembership::class)->kickUserFromAgency($user, 0));
        $this->assertFalse($this->inAgency(), 'the platform admin\'s removal');
    }

    public function test_every_way_out_closes_the_window_as_a_transfer(): void
    {
        foreach ([AgencyLeaveSettings::MODE_SELF => fn () => $this->leave(), AgencyLeaveSettings::MODE_OWNER => fn () => $this->ownerRemoves()] as $mode => $out) {
            $this->mode($mode);
            DB::table('users')->where('id', $this->host->id)->update(['agency_id' => $this->agency]);
            $row = (int) DB::table('user_target_earnings')->insertGetId([
                'user_id' => $this->host->id, 'user_agency_id' => $this->agency, 'month' => now()->month, 'year' => now()->year,
                'period_type' => 'monthly', 'earning_usd' => 0, 'agency_earning_usd' => 0, 'is_finished' => 0, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $out();

            $this->assertSame(UserTargetEarning::CLOSED_BY_TRANSFERRED, DB::table('user_target_earnings')->where('id', $row)->value('closed_by'), $mode);
        }
    }

    public function test_the_app_reads_the_mode_and_the_old_keys_never_hold_a_host_back(): void
    {
        foreach (AgencyLeaveSettings::MODES as $mode) {
            $this->mode($mode);
            $this->assertSame($mode === AgencyLeaveSettings::MODE_SELF, AgencyLeaveSettings::hostCanLeaveAgency(), $mode);
            $this->assertSame(['open' => true, 'from' => 1, 'to' => 31], AgencyLeaveSettings::leaveWindow());
        }
        $this->mode('everyone');
        $this->assertSame(AgencyLeaveSettings::MODE_SELF, AgencyLeaveSettings::mode(), 'a stray value reads as the default');
    }

    public function test_the_settings_writer_takes_one_of_the_three_only(): void
    {
        $rule = new \Modules\AgencyApp\Classes\AgencySettingsRule();
        foreach (AgencyLeaveSettings::MODES as $mode) {
            $this->assertNull($rule->refusal([AgencyLeaveSettings::MODE_KEY => $mode]), $mode);
        }
        foreach (['', 'everyone', '1', null] as $bad) {
            $this->assertNotNull($rule->refusal([AgencyLeaveSettings::MODE_KEY => $bad]), var_export($bad, true));
        }
    }

    public function test_the_migration_keeps_the_old_rows_and_turns_a_closed_switch_into_owner_mode(): void
    {
        $migration = require base_path('Modules/AgencyApp/Database/Migrations/2026_11_16_200000_the_host_leave_mode_replaces_the_switch_and_the_day_window.php');
        foreach (['0' => 'owner', '1' => 'self'] as $switch => $mode) {
            DB::table('settings')->whereIn('key', [AgencyLeaveSettings::MODE_KEY, 'host_leave_settings_backup_20261116'])->delete();
            DB::table('settings')->insert([['key' => 'host_can_leave_agency', 'value' => (string) $switch], ['key' => 'leave_from_day', 'value' => '5'], ['key' => 'leave_to_day', 'value' => '9']]);

            $migration->up();
            $migration->up();

            $this->assertSame($mode, DB::table('settings')->where('key', AgencyLeaveSettings::MODE_KEY)->value('value'), "switch {$switch}");
            $this->assertSame(0, DB::table('settings')->whereIn('key', ['host_can_leave_agency', 'leave_from_day', 'leave_to_day'])->count(), 'the old rows are gone');

            $migration->down();
            $this->assertSame(['host_can_leave_agency' => (string) $switch, 'leave_from_day' => '5', 'leave_to_day' => '9'], DB::table('settings')->whereIn('key', ['host_can_leave_agency', 'leave_from_day', 'leave_to_day'])->orderBy('key')->pluck('value', 'key')->all(), 'down() gives them back');
            $this->assertFalse(DB::table('settings')->where('key', AgencyLeaveSettings::MODE_KEY)->exists());
            DB::table('settings')->whereIn('key', ['host_can_leave_agency', 'leave_from_day', 'leave_to_day'])->delete();
        }
    }
}
