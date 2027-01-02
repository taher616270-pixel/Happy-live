<?php

namespace Modules\Targets\Tests\Feature\Targets;

use App\Helpers\Common;
use App\Models\Setting;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Targets\Entities\UnitTargetPolicy;
use Modules\Targets\Services\Earnings\UnitTargetSystem;
use Modules\Targets\Tests\Concerns\SetsUpUnitTargetPolicyCases;
use Tests\TestCase;

/**
 * The app-wide SWITCH of the target system: tiered by default, refused without a policy that prices units, read by the panel
 * and the API from the one store (the settings table), moved by its audited writer only, and every switch writes an audit row.
 */
class UnitTargetSwitchTest extends TestCase
{
    use SetsUpUnitTargetPolicyCases;

    public function test_the_switch_defaults_to_the_tiered_system(): void
    {
        Setting::query()->where('key', UnitTargetSystem::SETTING_KEY)->delete();
        $this->flushCache();

        $this->assertSame(UnitTargetSystem::TIERED, UnitTargetSystem::current());

        // Through the sanctioned gate, because the key is protected - see
        // test_the_generic_settings_savers_cannot_flip_the_switch.
        Common::withGuardedKeyWrite(
            fn () => Setting::updateOrCreate(['key' => UnitTargetSystem::SETTING_KEY], ['value' => 'something-else'])
        );
        $this->flushCache();

        $this->assertSame(UnitTargetSystem::TIERED, UnitTargetSystem::current());
    }

    /**
     * And the rule is in the SERVICE, not on the screen: a command, a job or a
     * seeder meets it too. It used to live only in the controller, so
     * switchTo('unit', $id) against an empty policy table returned true and
     * wrote to_system=unit with policy_id NULL.
     */
    public function test_switch_to_refuses_the_unit_system_with_no_policy_whoever_calls_it(): void
    {
        $this->assertNull(UnitTargetPolicy::inForceAt());

        try {
            UnitTargetSystem::switchTo(UnitTargetSystem::UNIT, (int) $this->platformAdmin->id);
            $this->fail('the unit system was switched on with no price per unit');
        } catch (\DomainException) {
            // expected
        }

        $this->assertSame(UnitTargetSystem::TIERED, UnitTargetSystem::current());
        $this->assertNull(Setting::query()->where('key', UnitTargetSystem::SETTING_KEY)->value('value'));
        $this->assertSame(0, DB::table('unit_target_system_changes')->count());
    }

    /**
     * A version with no amounts cannot price a unit, whoever put it in force. The panel does not
     * write this shape, but a seeder, a command or an old row can, and switchTo() is the one gate
     * every writer passes.
     */
    public function test_switch_to_refuses_a_stored_version_that_carries_no_amounts(): void
    {
        // A row as an install from before the owner's amounts model holds it: written past the model
        // (the creating hook would derive the amounts), so agency_amount is NULL and nothing can price a unit.
        $now = Carbon::now();
        $id = DB::table('unit_target_policies')->insertGetId([
            'unit_diamonds' => 10000, 'unit_amount' => '10.0000', 'agency_percent' => '10.00', 'bd_percent' => '5.00',
            'effective_from' => $now->copy()->subMinute()->format('Y-m-d H:i:s'), 'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->assertSame($id, (int) UnitTargetPolicy::inForceAt()->id, 'precondition: the amount-less version is in force');

        try {
            UnitTargetSystem::switchTo(UnitTargetSystem::UNIT, (int) $this->platformAdmin->id);
            $this->fail('the unit system was switched on with a version that prices nothing');
        } catch (\DomainException $e) {
            $this->assertSame(__('unit_target_switch_needs_amounts'), $e->getMessage());
        }

        $this->assertSame(UnitTargetSystem::TIERED, UnitTargetSystem::current());
        $this->assertSame(0, DB::table('unit_target_system_changes')->count());
    }

    public function test_a_host_percent_version_derives_its_amounts_once_and_can_be_switched_on(): void
    {
        $now = Carbon::now();
        $policy = new UnitTargetPolicy([
            'unit_diamonds' => 10000,
            'host_percent' => '80.00',
            'agency_percent' => '10.00',
            'bd_percent' => '5.00',
            'effective_from' => $now->copy(),
        ]);
        $policy->validatedAt = $now;
        $policy->save();

        $inForce = UnitTargetPolicy::inForceAt();
        $this->assertNotNull($inForce, 'precondition: the version is in force');
        // The owner's model: the percentages were turned into dollar amounts when the row was saved - at the
        // live rate - and the amounts are what prices a unit from here on. host 80% of the unit's dollar value, agency 10%, BD 5%.
        $this->assertTrue($inForce->pricesUnits());
        $rate = (float) \Modules\AgencyApp\Services\Earnings\TargetDiamondsRateService::getTargetDiamondsPerUsd();
        $base = bcdiv('10000', (string) $rate, 8);
        $this->assertSame(0, bccomp((string) $inForce->unit_amount, bcdiv(bcmul($base, '80', 8), '100', 4), 4), 'host amount');
        $this->assertSame(0, bccomp((string) $inForce->agency_amount, bcdiv(bcmul($base, '10', 8), '100', 4), 4), 'agency amount');
        $this->assertSame(0, bccomp((string) $inForce->bd_amount, bcdiv(bcmul($base, '5', 8), '100', 4), 4), 'BD amount');

        $this->assertTrue(UnitTargetSystem::switchTo(UnitTargetSystem::UNIT, (int) $this->platformAdmin->id));
        $this->assertSame(UnitTargetSystem::UNIT, UnitTargetSystem::current());
    }

    /**
     * The two-settings-stores trap: settings() writes settings.json, the API
     * reads the settings TABLE through all_settings. The switch lives in the
     * table, so the panel's answer and the API's are one value - and a write to
     * the JSON store, which succeeds and looks right, moves neither.
     */
    public function test_the_panel_and_the_api_read_the_switch_from_the_one_store(): void
    {
        $this->savePolicy();

        // the audited writer every switch goes through (the system page calls it)
        $this->assertTrue(UnitTargetSystem::switchTo(UnitTargetSystem::UNIT, (int) $this->platformAdmin->id));

        // The row every server-side reader resolves through.
        $this->assertSame(
            UnitTargetSystem::UNIT,
            Setting::query()->where('key', UnitTargetSystem::SETTING_KEY)->value('value')
        );

        // A reader in a process that shares no cache with the writer (the API
        // worker) still gets the same answer.
        $this->flushCache();
        $this->assertSame(UnitTargetSystem::UNIT, UnitTargetSystem::current());

        // What CacheHelper::cacheSettings() - the blob VersionController serves
        // the app from - carries for this key.
        $this->assertSame(
            UnitTargetSystem::UNIT,
            \App\Helpers\CacheHelper::cacheSettings()->firstWhere('key', UnitTargetSystem::SETTING_KEY)?->value
        );

        // The JSON store is not the switch, and it is not allowed to pretend to
        // be: AppSetting refuses the write outright (the key is protected), so
        // there is no second value for anything to read.
        try {
            settings()->set(UnitTargetSystem::SETTING_KEY, UnitTargetSystem::TIERED);
            $this->fail('settings.json accepted a write of the target system switch');
        } catch (\RuntimeException) {
            // expected
        }

        $this->flushCache();

        $this->assertSame(
            UnitTargetSystem::UNIT,
            UnitTargetSystem::current(),
            'the switch followed settings.json - that is the two-stores bug, not a feature'
        );
    }

    /**
     * The switch has one door: the generic key/value settings savers of the panel refuse its key, so it never moves
     * without an audit row and an author.
     *
     * @dataProvider genericSettingsSavers
     */
    public function test_the_generic_settings_savers_cannot_flip_the_switch(string $uri, string $slug, array $extra): void
    {
        $employee = $this->adminWithRole('settings-employee-' . uniqid(), [$slug]);

        $response = $this->actingAs($employee, 'admin')->post($uri, array_merge($extra, [
            UnitTargetSystem::SETTING_KEY => UnitTargetSystem::UNIT,
        ]));

        $this->assertNotSame(500, $response->getStatusCode(), "{$uri} answered with a 500 instead of refusing the key");

        $this->assertNull(
            Setting::query()->where('key', UnitTargetSystem::SETTING_KEY)->value('value'),
            "{$uri} wrote the target system switch"
        );
        $this->flushCache();
        $this->assertSame(UnitTargetSystem::TIERED, UnitTargetSystem::current());
        $this->assertSame(0, DB::table('unit_target_system_changes')->count(), 'the switch moved with no audit row');
    }

    public static function genericSettingsSavers(): array
    {
        return [
            // SettingsController::update
            'app settings' => ['/admin/app-settings/update', 'edit-settings', []],
            // SettingsController::updateAppConfig - its twin.
            'app config' => ['/admin/app-config/update', 'edit-settings', []],
            // AddTargetToJsonController::targetPercentage - the same loop again,
            // one slug away, on the agency settings page.
            'agency settings' => ['/admin/targe-percentage', 'edit-agency-settings', [
                'hours' => 10, 'days' => 10, 'reels' => 0, 'moments' => 0, 'diamonds' => 80,
            ]],
        ];
    }

    /**
     * The choke point behind all three: the Setting model refuses the write
     * unless it comes through UnitTargetSystem::switchTo(). This covers the
     * writers that do not exist yet.
     */
    public function test_the_setting_model_refuses_the_switch_outside_the_audited_writer(): void
    {
        $this->expectException(\RuntimeException::class);

        Setting::updateOrCreate(['key' => UnitTargetSystem::SETTING_KEY], ['value' => UnitTargetSystem::UNIT]);
    }

    /** The protected-key list and the class constant may never drift apart. */
    public function test_the_switch_key_is_in_the_protected_list(): void
    {
        $this->assertContains(UnitTargetSystem::SETTING_KEY, \App\Services\Settings\SensitiveKeyGuard::protectedKeys());
    }

    /** What the immutability guarantee rests on, asserted as state, not as intent. */
    public function test_both_immutability_triggers_exist_on_the_table(): void
    {
        // SHOW, not information_schema: that view opens every schema on the
        // server and dies on any unrelated broken one (1102).
        $triggers = array_map(
            fn ($row) => strtolower((string) ((array) $row)['Trigger']),
            DB::select("SHOW TRIGGERS LIKE 'unit_target_policies'")
        );

        $this->assertContains('unit_target_policies_are_never_updated', $triggers);
        $this->assertContains('unit_target_policies_are_never_deleted', $triggers);
    }

    /** The switch audit records which version was pricing units at the flip. */
    public function test_the_switch_audit_records_the_policy_in_force(): void
    {
        $this->savePolicy();
        $inForce = UnitTargetPolicy::inForceAt();

        // Matching fields (10000/10/5 = payload()'s own defaults, exactly
        // what savePolicy() just wrote): an UNCHANGED-values save writes no
        // second policy version, so the audit row's policy_id is still the
        // ONE $inForce captured above, not a newer version this request
        // itself would otherwise have created.
        // the audited writer every switch goes through (the system page calls it)
        $this->assertTrue(UnitTargetSystem::switchTo(UnitTargetSystem::UNIT, (int) $this->platformAdmin->id));

        $this->assertSame(
            (int) $inForce->id,
            (int) DB::table('unit_target_system_changes')->orderByDesc('id')->value('policy_id')
        );
    }

    /**
     * A value in the cache is not a setting. Anything able to write the shared
     * cache namespace could make current() answer 'unit' with no row behind it
     * and no audit; the protected keys read from their own namespace.
     */
    public function test_a_bare_cache_key_cannot_move_the_switch(): void
    {
        Cache::forever(UnitTargetSystem::SETTING_KEY, UnitTargetSystem::UNIT);

        $this->assertSame(UnitTargetSystem::TIERED, UnitTargetSystem::current());
        $this->assertNull(Setting::query()->where('key', UnitTargetSystem::SETTING_KEY)->value('value'));
    }
}
