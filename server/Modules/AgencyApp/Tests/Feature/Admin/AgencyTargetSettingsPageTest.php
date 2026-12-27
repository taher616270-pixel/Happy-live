<?php

namespace Modules\AgencyApp\Tests\Feature\Admin;

use App\Models\Admin;
use App\Support\FeatureCalls;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\AgencyApp\Services\Earnings\TierAmounts;
use Modules\Targets\Entities\Target;
use Modules\Targets\Entities\TargetGeneration;
use Modules\Targets\Entities\UnitTargetPolicy;
use Modules\Targets\Services\Earnings\UnitTargetSystem;
use Modules\Targets\Tests\Concerns\PurgesTargetsTable;
use Modules\Targets\Tests\Concerns\PurgesUnitTargetPolicyTables;
use Tests\Concerns\IsolatesAppSettingsFile;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The target pages (owner 11-18: "choose the system in one place, set each system inside its own"): the system page chooses the levels or
 * the units and nothing else; the levels page holds the ladder only and the units page the unit price only, each level or unit split in
 * the host's, the agency's, the BD's and the app's percentages of its value at THE coin price (owner 11-11 evening: one price), the dollars
 * worked out on save at the price of that moment and kept with it; the settings page keeps what the target is measured with. Each page
 * saves its own thing only.
 *
 * Committed fixtures (PurgesTargetsTable's DDL ends the base transaction); every row is deleted again in tearDown.
 */
#[\PHPUnit\Framework\Attributes\Group('needs:Targets')]
class AgencyTargetSettingsPageTest extends TestCase
{
    use IsolatesAppSettingsFile;
    use ProvisionsAdminRbac;
    use PurgesTargetsTable;
    use PurgesUnitTargetPolicyTables;
    use \Modules\AgencyApp\Tests\Concerns\SavesTheLadderOnTheTargetPage;

    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL admin schema');
        }

        // the units' tables are the targets add-on's: with the add-on open they must be there, so their absence fails the tests instead
        // of skipping them silently (Mariam 11-17); only a server without the add-on skips
        $targetsOpen = \Nwidart\Modules\Facades\Module::has('Targets') && \Nwidart\Modules\Facades\Module::isEnabled('Targets');
        foreach (['admin_users', 'targets', 'target_generations', 'unit_target_policies', 'unit_target_system_changes', 'settings'] as $table) {
            if (! Schema::hasTable($table)) {
                if ($targetsOpen && in_array($table, ['unit_target_policies', 'unit_target_system_changes'], true)) {
                    $this->fail("the targets add-on is open but its table {$table} is missing: its migrations did not run");
                }
                $this->markTestSkipped("required table {$table} missing in the test DB");
            }
        }

        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        $this->backupAppSettingsFiles();
        $this->purgeTargetsTable();
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        $this->purgeUnitTargetPolicyTables();
        DB::table('settings')->where('key', UnitTargetSystem::SETTING_KEY)->delete();
        DB::table('user_target_earnings')->where('is_finished', 0)->update(['is_finished' => 1]);

        Cache::flush();
        Cache::forever('host_agency', 1);
        foreach (['diamonds' => '100', 'hours' => '0', 'days' => '0'] as $key => $value) {
            DB::table('settings')->updateOrInsert(['key' => $key], ['value' => $value]);
            Cache::forget($key);
        }
        $this->pinTheCoinPrice(1000);

        $id = DB::table('admin_users')->insertGetId([
            'email' => 'ts_' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'name' => 'target settings admin',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        $this->admin = Admin::findOrFail($id);
    }

    protected function tearDown(): void
    {
        $this->restoreAppSettingsFiles();
        DB::table('settings')->where('key', UnitTargetSystem::SETTING_KEY)->delete();
        $this->purgeUnitTargetPolicyTables();
        $this->purgeTargetsTable();
        DB::table('admin_role_users')->where('user_id', $this->admin->id)->delete();
        DB::table('admin_users')->where('id', $this->admin->id)->delete();
        Cache::flush();
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function page(string $page)
    {
        return $this->actingAs($this->admin, 'admin')->get('/admin/' . $page);
    }

    private function send(string $page, array $data)
    {
        return $this->actingAs($this->admin, 'admin')->post('/admin/' . $page, $data);
    }

    /** a level: [diamonds, host %, agency %, app %, bd %, hours, days] */
    private function levels(array ...$levels): array
    {
        return ['levels' => array_map(fn (array $l) => [
            'threshold' => (string) $l[0], 'host_percent' => (string) $l[1], 'agency_percent' => (string) $l[2], 'app_percent' => (string) $l[3],
            'bd_percent' => (string) ($l[4] ?? '0'), 'hours' => (string) ($l[5] ?? ''), 'days' => (string) ($l[6] ?? ''),
        ], $levels)];
    }

    private function unit(string $diamonds, string $host, string $agency, string $bd, string $app): array
    {
        return ['unit' => ['diamonds' => $diamonds, 'host_percent' => $host, 'agency_percent' => $agency, 'bd_percent' => $bd, 'app_percent' => $app]];
    }

    private function unitsLive(): void
    {
        DB::table('settings')->updateOrInsert(['key' => UnitTargetSystem::SETTING_KEY], ['value' => UnitTargetSystem::UNIT]);
        \App\Helpers\Common::forgetSettingCaches(UnitTargetSystem::SETTING_KEY);
    }

    // ---------------------------------------------------------------- the pages

    public function test_each_page_holds_its_own_thing_only(): void
    {
        $system = $this->page('agency-target-system')->assertOk()->getContent();
        $this->assertStringContainsString('name="target_system" value="levels"', $system);
        $this->assertStringContainsString('name="target_system" value="units"', $system);
        $this->assertStringNotContainsString('name="levels[', $system, 'no table on the system page');
        $this->assertStringNotContainsString('name="unit[', $system, 'no amount on the system page');

        $levels = $this->page('agency-target-levels')->assertOk()->getContent();
        $this->assertStringContainsString(__('agency_target_settings_add_first_level'), $levels, 'the empty state');
        $this->assertStringContainsString('name="levels[__INDEX__][host_percent]"', $levels);
        $this->assertStringContainsString('name="levels[__INDEX__][app_percent]"', $levels, 'the app\'s share is typed');
        $this->assertStringNotContainsString('name="target_system"', $levels);
        $this->assertStringNotContainsString('name="unit[', $levels);
        $this->assertStringContainsString(e(__('agency_target_coin_price_is', ['coins' => number_format(1000)])), $levels, 'the price the value is worked out at');

        $units = $this->page('agency-target-units')->assertOk()->getContent();
        $this->assertStringContainsString('name="unit[diamonds]"', $units);
        $this->assertStringContainsString('name="unit[app_percent]"', $units);
        $this->assertStringNotContainsString('name="target_system"', $units);
        $this->assertStringNotContainsString('name="levels[', $units);

        $settings = $this->page('agency-target-settings')->assertOk()->getContent();
        foreach (['target_period', 'user_days', 'PercentageTarget', 'remaining_diamonds'] as $pane) {
            $this->assertStringContainsString('data-pane="' . $pane . '"', $settings, "no tab for {$pane}");
        }
        $this->assertStringNotContainsString('target_rate', $settings, 'the target rate of its own is gone (one price)');
        $this->assertStringNotContainsString('name="agency_target_diamonds_per_usd"', $settings);
        $this->assertStringNotContainsString('name="target_system"', $settings);
        $this->assertStringNotContainsString('name="levels[', $settings);
    }

    public function test_saving_levels_splits_each_at_the_coin_price_and_keeps_that_price(): void
    {
        // 100,000 diamonds at 1,000 coins = $100: the host 9% = $9, the agency 1% = $1, the app 90%
        $this->send('agency-target-levels', $this->levels([100000, '9', '1', '90'], [200000, '9.25', '1', '89.75', '0', '10', '2']))
            ->assertRedirect('/admin/agency-target-levels')->assertSessionHasNoErrors();

        $ladder = Target::currentLadder()->sortBy('diamonds')->values();
        $this->assertSame([100000, 200000], $ladder->pluck('diamonds')->map(fn ($d) => (int) $d)->all());
        $this->assertSame(['host' => '9.0000', 'agency' => '1.0000', 'bd' => '0.0000'], TierAmounts::of($ladder[0]));
        $this->assertSame(['host' => '18.5000', 'agency' => '2.0000', 'bd' => '0.0000'], TierAmounts::of($ladder[1]));
        $this->assertSame(['9.00', '1.00', '0.00', '90.00'], [(string) $ladder[0]->usd, number_format((float) $ladder[0]->agency_share, 2, '.', ''), (string) $ladder[0]->db_percentage, (string) $ladder[0]->app_profit_percentage], 'the percentages as typed');
        $this->assertSame([10, 2], [(int) $ladder[1]->hours, (int) $ladder[1]->days]);
        $this->assertSame(1000, (int) TargetGeneration::query()->whereKey($ladder[0]->generation_id)->value('coin_rate'), 'the price is kept with the ladder');

        // the same table at the same price: nothing new
        $generations = DB::table('target_generations')->count();
        $this->send('agency-target-levels', $this->levels([100000, '9', '1', '90'], [200000, '9.25', '1', '89.75', '0', '10', '2']))->assertSessionHasNoErrors();
        $this->assertSame($generations, DB::table('target_generations')->count());

        // a new price: the ladder in force keeps paying what it was saved at; saved again, the same percentages are worked out at the new one
        $this->pinTheCoinPrice(2000);
        $this->assertSame(['host' => '9.0000', 'agency' => '1.0000', 'bd' => '0.0000'], TierAmounts::of(Target::currentLadder()->sortBy('diamonds')->first()), 'a later price changes nothing saved');
        $this->assertStringContainsString(e(__('agency_target_split_at_another_price', ['coins' => number_format(1000)])), $this->page('agency-target-levels')->getContent());
        $this->send('agency-target-levels', $this->levels([100000, '9', '1', '90'], [200000, '9.25', '1', '89.75', '0', '10', '2']))->assertSessionHasNoErrors();
        $this->assertSame($generations + 1, DB::table('target_generations')->count());
        $this->assertSame(['host' => '4.5000', 'agency' => '0.5000', 'bd' => '0.0000'], TierAmounts::of(Target::currentLadder()->sortBy('diamonds')->first()));
    }

    public function test_the_percentages_are_percentages_and_make_100(): void
    {
        $this->send('agency-target-levels', $this->levels([100000, '9', '1', '89']))->assertSessionHasErrors(['levels.0.app_percent' => __('agency_target_percents_sum_100', ['level' => 1])]);
        $this->send('agency-target-levels', $this->levels([100000, '0', '10', '90']))->assertSessionHasErrors(['levels.0.host_percent' => __('agency_target_host_percent_positive', ['level' => 1])]);
        $this->send('agency-target-levels', $this->levels([100000, 'abc', '1', '90']))->assertSessionHasErrors(['levels.0.host_percent']);
        $this->send('agency-target-levels', $this->levels([100000, '9.123', '1', '89.877']))->assertSessionHasErrors(['levels.0.host_percent']);
        $this->send('agency-target-levels', $this->levels([100000, '150', '0', '-50']))->assertSessionHasErrors(['levels.0.host_percent']);
        $this->send('agency-target-levels', $this->levels([100000, '9', '1', '90'], [50000, '9', '1', '90']))->assertSessionHasErrors(['levels.1.threshold']);
        $this->assertCount(0, Target::currentLadder(), 'nothing was written');

        $this->send('agency-target-units', $this->unit('10000', '80', '10', '5', '4'))->assertSessionHasErrors(['unit.app_percent']);
        $this->assertNull(UnitTargetPolicy::inForceAt(), 'nothing was written');
    }

    /** Adam's P3 (11-18): a level or a unit that pays the host $0.00 at the coin price is refused, in words; one cent is a price */
    public function test_a_level_or_a_unit_that_pays_the_host_nothing_is_refused(): void
    {
        // 1,000,000 coins = $1: 100,000 diamonds = $0.10, the host's 9% = $0.009 -> $0.00; 200,000 diamonds -> $0.018 -> $0.01
        $this->pinTheCoinPrice(1000000);

        $this->send('agency-target-levels', $this->levels([100000, '9', '1', '90']))
            ->assertSessionHasErrors(['levels.0.host_percent' => __('agency_target_host_amount_zero', ['level' => 1, 'coins' => number_format(1000000)])]);
        $this->assertCount(0, Target::currentLadder(), 'nothing was written');

        $this->send('agency-target-units', $this->unit('100000', '9', '1', '0', '90'))
            ->assertSessionHasErrors(['unit.host_percent' => __('agency_target_unit_host_amount_zero', ['coins' => number_format(1000000)])]);
        $this->assertNull(UnitTargetPolicy::inForceAt(), 'nothing was written');

        $this->send('agency-target-levels', $this->levels([200000, '9', '1', '90']))->assertSessionHasNoErrors();
        $this->assertSame('0.0100', TierAmounts::of(Target::currentLadder()->first())['host'], 'one cent is a price');
        $this->send('agency-target-units', $this->unit('200000', '9', '1', '0', '90'))->assertSessionHasNoErrors();
        $this->assertSame('0.0100', (string) UnitTargetPolicy::inForceAt()->unit_amount);
    }

    /** the cuts never pay more than the value: the host in cents, the others at four decimals, each cut down, the rest is the app's */
    public function test_the_split_never_pays_more_than_the_value_and_the_rest_is_the_apps(): void
    {
        $this->pinTheCoinPrice(3);
        // 1,001 diamonds at 3 coins = $333.6666: a third each to the host, the agency and the BD, 0.01% to the app
        $this->send('agency-target-levels', $this->levels([1001, '33.33', '33.33', '0.01', '33.33']))->assertSessionHasNoErrors();
        $tier = Target::currentLadder()->first();
        $amounts = TierAmounts::of($tier);
        $this->assertSame('111.2100', $amounts['host'], 'the host in whole cents, cut down');
        $this->assertSame('111.2111', $amounts['agency'], 'the agency at four decimals, cut down');
        $value = \Modules\Targets\Support\TargetSplit::value(1001, 3);
        $paid = bcadd(bcadd($amounts['host'], $amounts['agency'], 4), \Modules\AgencyApp\Services\Earnings\BdEntitlement::addonInstalled() ? $amounts['bd'] : '0', 4);
        $this->assertLessThanOrEqual(0, bccomp($paid, $value, 4), 'never more than the value');
        $split = \Modules\Targets\Support\TargetSplit::of(1001, 3, ['host' => '33.33', 'agency' => '33.33', 'bd' => '33.33']);
        $this->assertSame($value, bcadd(bcadd(bcadd($split['host'], $split['agency'], 4), $split['bd'], 4), $split['app'], 4), 'the four make the value: what the cuts leave is the app\'s');
        $this->assertSame(1, bccomp($split['app'], '0', 4), 'and the app keeps it');
    }

    public function test_the_units_page_writes_a_unit_price_only(): void
    {
        $this->saveLadderOnTheTargetPage($this->admin, [[100000, '9', '1']]);
        $generations = DB::table('target_generations')->count();

        // 10,000 diamonds at 1,000 coins = $10: the host 80% = $8, the agency 10% = $1, the BD 5% = $0.50, the app 5%
        $this->send('agency-target-units', $this->unit('10000', '80', '10', '5', '5'))->assertRedirect('/admin/agency-target-units')->assertSessionHasNoErrors();

        $policy = UnitTargetPolicy::inForceAt();
        $this->assertTrue($policy->pricesUnits());
        $bd = \Modules\AgencyApp\Services\Earnings\BdEntitlement::addonInstalled();
        $this->assertSame([10000, '8.0000', '1.0000', $bd ? '0.5000' : '0.0000', 1000], [(int) $policy->unit_diamonds, (string) $policy->unit_amount, (string) $policy->agency_amount, (string) $policy->bd_amount, (int) $policy->coin_rate]);
        $this->assertSame($generations, DB::table('target_generations')->count(), 'the ladder is not touched');
        $this->assertSame(UnitTargetSystem::TIERED, UnitTargetSystem::current(), 'nor the system');

        // the same unit at the same price: no new version
        $this->send('agency-target-units', $this->unit('10000', '80', '10', '5', '5'))->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('unit_target_policies')->count());
    }

    /** the page groups the diamonds (10,000,000) and the server reads the digits; up to 9e15 (owner 11-16), one more is refused */
    public function test_the_diamonds_may_be_typed_grouped_up_to_9e15(): void
    {
        $this->send('agency-target-levels', $this->levels(['1,000,000', '9', '1', '90']))->assertSessionHasNoErrors();
        $this->assertSame([1000000], Target::currentLadder()->pluck('diamonds')->map(fn ($d) => (int) $d)->all());

        // 9e15 diamonds at 1,000 coins = $9e12: the host 9%, the agency 1%
        $this->send('agency-target-levels', $this->levels(['9,000,000,000,000,000', '9', '1', '90']))->assertSessionHasNoErrors();
        $top = Target::currentLadder()->first();
        $this->assertSame(9_000_000_000_000_000, (int) $top->diamonds);
        $this->assertSame(['host' => '810000000000.0000', 'agency' => '90000000000.0000', 'bd' => '0.0000'], TierAmounts::of($top));
        $page = $this->page('agency-target-levels')->getContent();
        $this->assertStringContainsString('value="9,000,000,000,000,000"', $page, 'shown grouped');
        $this->assertStringContainsString('<span dir="ltr" class="pnl-num" data-value-usd>', $page, 'the amount keeps its $ on the left in Arabic');
        $this->assertStringContainsString('data-total', $page, 'the four percentages\' total');

        $this->send('agency-target-levels', $this->levels(['9000000000000001', '9', '1', '90']))->assertSessionHasErrors(['levels.0.threshold']);
        $this->send('agency-target-levels', $this->levels(['1,000a', '9', '1', '90']))->assertSessionHasErrors(['levels.0.threshold']);
        $this->assertSame(9_000_000_000_000_000, (int) Target::currentLadder()->first()->diamonds, 'nothing was written');

        $this->send('agency-target-units', $this->unit('9000000000000001', '80', '10', '5', '5'))->assertSessionHasErrors(['unit.diamonds']);
        $this->assertNull(UnitTargetPolicy::inForceAt(), 'nothing was written');
        $this->send('agency-target-units', $this->unit('9,000,000,000,000,000', '80', '10', '5', '5'))->assertSessionHasNoErrors();
        $this->assertSame(9_000_000_000_000_000, (int) UnitTargetPolicy::inForceAt()->unit_diamonds);
    }

    public function test_saving_the_levels_while_the_units_are_live_leaves_the_units_live(): void
    {
        $this->send('agency-target-units', $this->unit('10000', '80', '10', '5', '5'))->assertSessionHasNoErrors();
        $this->unitsLive();
        $policies = DB::table('unit_target_policies')->count();

        $html = $this->page('agency-target-levels')->getContent();
        $this->assertStringContainsString(e(__('agency_target_levels_not_live')), $html, 'the page says its system is not the live one');
        $this->send('agency-target-levels', $this->levels([100000, '9', '1', '90']))->assertSessionHasNoErrors();

        $this->assertCount(1, Target::currentLadder(), 'the ladder is prepared');
        $this->assertSame(UnitTargetSystem::UNIT, UnitTargetSystem::current(), 'the units stay live');
        $this->assertSame($policies, DB::table('unit_target_policies')->count(), 'the unit price is not touched');
    }

    public function test_the_switch_needs_the_system_it_switches_to_to_be_set(): void
    {
        $this->send('agency-target-system', ['target_system' => 'units'])->assertSessionHasErrors(['target_system' => __('agency_target_system_units_need_a_price')]);
        $this->assertSame(UnitTargetSystem::TIERED, UnitTargetSystem::current());

        $this->send('agency-target-units', $this->unit('10000', '80', '10', '5', '5'))->assertSessionHasNoErrors();
        $this->send('agency-target-system', ['target_system' => 'units'])->assertSessionHasNoErrors();
        $this->assertSame(UnitTargetSystem::UNIT, UnitTargetSystem::current(), 'switched, once the unit has a price');

        $this->send('agency-target-system', ['target_system' => 'levels'])->assertSessionHasErrors(['target_system' => __('agency_target_system_levels_need_a_ladder')]);
        $this->assertSame(UnitTargetSystem::UNIT, UnitTargetSystem::current());
    }

    public function test_without_a_coin_price_nothing_is_priced_and_nothing_is_saved(): void
    {
        $this->app->instance(\App\Contracts\CoinRate::class, new class implements \App\Contracts\CoinRate {
            public function current(): int
            {
                throw new \App\Exceptions\CoinRateUnavailable('no price');
            }
        });

        $this->assertStringContainsString(e(__('agency_target_coin_price_not_set')), $this->page('agency-target-levels')->getContent());
        $this->send('agency-target-levels', $this->levels([100000, '9', '1', '90']))->assertSessionHasErrors(['form' => __('agency_target_coin_price_not_set')]);
        $this->send('agency-target-units', $this->unit('10000', '80', '10', '5', '5'))->assertSessionHasErrors(['form' => __('agency_target_coin_price_not_set')]);
        $this->assertCount(0, Target::currentLadder());
        $this->assertNull(UnitTargetPolicy::inForceAt());
    }

    /** owner 11-11: one price - the target's own diamonds-per-dollar setting (and its old fallback) prices nothing any more */
    public function test_the_old_target_rate_prices_nothing(): void
    {
        foreach ([\Modules\AgencyApp\Services\Earnings\TargetDiamondsRateService::KEY => '1', 'zones_coins' => '1'] as $key => $value) {
            DB::table('settings')->updateOrInsert(['key' => $key], ['value' => $value]);
            Cache::forget($key);
        }

        $this->send('agency-target-levels', $this->levels([100000, '9', '1', '90']))->assertSessionHasNoErrors();
        $this->assertSame('9.0000', TierAmounts::of(Target::currentLadder()->first())['host'], 'worked out at the coin price (1,000), not at the old rate (1)');

        // and the page that wrote it takes it no more: a post of the old rate is not stored
        $this->actingAs($this->admin, 'admin')->from('/admin/agency-target-settings')->post(route('admin.app.settings.update'), [\Modules\AgencyApp\Services\Earnings\TargetDiamondsRateService::KEY => '2500']);
        $this->assertSame('1', (string) DB::table('settings')->where('key', \Modules\AgencyApp\Services\Earnings\TargetDiamondsRateService::KEY)->value('value'));
    }

    /** Adam 11-18 (a data loss, Salim): a ladder in force is never emptied from the levels page */
    public function test_an_empty_level_table_never_wipes_the_ladder_in_force(): void
    {
        $this->send('agency-target-levels', $this->levels([100000, '9', '1', '90']))->assertSessionHasNoErrors();
        $ladder = Target::currentLadder()->pluck('id')->all();
        $generations = DB::table('target_generations')->count();

        $this->send('agency-target-levels', ['levels' => []])->assertSessionHasErrors(['levels' => __('agency_target_settings_ladder_cannot_be_emptied')]);

        $this->assertSame($generations, DB::table('target_generations')->count(), 'no generation was started');
        $this->assertSame($ladder, Target::currentLadder()->pluck('id')->all(), 'the ladder in force is the same');
    }

    /** a ladder typed in dollars (11-11 to 11-18) keeps paying as it was saved; the page reads its percentages off its amounts and says so */
    public function test_a_ladder_typed_in_dollars_keeps_paying_and_the_page_says_so(): void
    {
        TargetGeneration::startNew([['diamonds' => 100000, 'host_usd' => '9.0000', 'agency_usd' => '1.0000', 'bd_usd' => '0.0000', 'usd' => 0, 'agency_share' => 0, 'db_percentage' => 0, 'app_profit_percentage' => 0, 'hours' => 0, 'days' => 0, 'moment' => '', 'reel' => '']], Carbon::now()->subDay());

        $html = $this->page('agency-target-levels')->getContent();
        $this->assertStringContainsString(e(__('agency_target_levels_typed_in_dollars')), $html);
        $this->assertMatchesRegularExpression('/name="levels\[0\]\[host_percent\]"[^>]*value="9"/', $html, 'the host\'s $9 of $100 reads 9%');
        $this->assertSame('9.0000', TierAmounts::of(Target::currentLadder()->first())['host'], 'it pays what it was saved with');
    }

    public function test_the_bd_share_is_there_only_with_the_bd_addon(): void
    {
        if (! FeatureCalls::has('bd.installed')) {
            $this->assertStringNotContainsString('bd_percent', $this->page('agency-target-levels')->getContent(), 'no BD share without the add-on');
            FeatureCalls::register('bd.installed', 'agencies', fn (): bool => true);
        }

        $this->assertStringContainsString('name="levels[__INDEX__][bd_percent]"', $this->page('agency-target-levels')->getContent());
        $this->send('agency-target-levels', $this->levels([100000, '9', '1', '85', '5']))->assertSessionHasNoErrors();
        $this->assertSame('5.0000', TierAmounts::of(Target::currentLadder()->first())['bd']);
    }

    public function test_only_a_platform_admin_reaches_the_pages(): void
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'ts_staff_' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'name' => 'staff',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);

        try {
            // A rendered 403 on a panel page ends the PHP process (the Pjax refusal exits), so the guard is exercised on the
            // controllers directly: abort() throws the HttpException before anything renders.
            $this->actingAs(Admin::findOrFail($id), 'admin');
            $refused = 0;
            foreach ([
                \Modules\Targets\Http\Controllers\Admin\AgencyTargetSystemController::class,
                \Modules\Targets\Http\Controllers\Admin\AgencyTargetLevelsController::class,
                \Modules\Targets\Http\Controllers\Admin\AgencyTargetUnitsController::class,
            ] as $class) {
                $controller = app($class);
                foreach (['index', 'store'] as $action) {
                    try {
                        $action === 'index' ? $controller->index(app(\Encore\Admin\Layout\Content::class)) : $controller->store();
                    } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
                        $this->assertSame(403, $e->getStatusCode());
                        $refused++;
                    }
                }
            }
            $this->assertSame(6, $refused, 'every action of the three pages refuses a non-platform admin');
            $this->assertCount(0, Target::currentLadder());
        } finally {
            DB::table('admin_users')->where('id', $id)->delete();
        }
    }

    public function test_the_old_target_urls_land_on_their_pages(): void
    {
        $this->page('targets')->assertRedirect(admin_url('agency-target-levels'));
        $this->page('unit-target')->assertRedirect(admin_url('agency-target-units'));
    }

    /** Karam P3: the period is a window of the levels system: with the units live there is no period tab */
    public function test_the_period_tab_is_there_with_the_levels_only(): void
    {
        $this->assertStringContainsString('data-pane="target_period"', $this->page('agency-target-settings')->getContent(), 'levels live: the period tab');
        $this->unitsLive();
        $html = $this->page('agency-target-settings')->assertOk()->getContent();
        $this->assertStringNotContainsString('data-pane="target_period"', $html, 'units live: no period tab');
        $this->assertStringContainsString('data-pane="user_days"', $html, 'the other tabs stay');
    }

    /**
     * The agencies split, card 6 (Salim 11-18): the ladder's PDF and Excel export, from the levels page once a ladder is saved.
     */
    public function test_a_saved_ladder_exports_as_pdf_and_excel_from_the_levels_page(): void
    {
        $this->assertStringNotContainsString('id="agency_target_export_pdf"', $this->page('agency-target-levels')->getContent(), 'no ladder: nothing to export');
        $this->send('agency-target-levels', $this->levels([100000, '9', '1', '90', '0', '10', '2'], [200000, '9.25', '1', '89.75', '0', '20', '4']))->assertSessionHasNoErrors();

        $html = $this->page('agency-target-levels')->assertOk()->getContent();
        preg_match('/<a[^>]*id="agency_target_export_pdf"[^>]*>/', $html, $pdf);
        preg_match('/<a[^>]*id="agency_target_export_excel"[^>]*>/', $html, $excel);
        $this->assertNotEmpty($pdf, 'the PDF button is on the page');
        $this->assertNotEmpty($excel, 'the Excel button is on the page');
        preg_match('/href="([^"]+)"/', $pdf[0], $pdfHref);
        preg_match('/href="([^"]+)"/', $excel[0], $excelHref);
        $this->assertStringContainsString('/admin/download-target-pdf?', html_entity_decode($pdfHref[1]));

        $day = now()->format('Y_m_d');
        // the PDF is a response (the leftovers card, item 3: it was mPDF's own header() and echo)
        $file = $this->actingAs($this->admin, 'admin')->get(parse_url(html_entity_decode($pdfHref[1]), PHP_URL_PATH) . '?' . parse_url(html_entity_decode($pdfHref[1]), PHP_URL_QUERY));
        $file->assertOk();
        $this->assertStringStartsWith('%PDF', (string) $file->getContent(), 'a PDF, not the error page');
        $this->assertStringContainsString("target_data_{$day}.pdf", (string) $file->headers->get('content-disposition'));

        $sheet = $this->actingAs($this->admin, 'admin')->get(parse_url(html_entity_decode($excelHref[1]), PHP_URL_PATH) . '?' . parse_url(html_entity_decode($excelHref[1]), PHP_URL_QUERY));
        $sheet->assertOk();
        $this->assertStringContainsString("target_data_{$day}.xlsx", (string) $sheet->headers->get('content-disposition'));
    }

    public function test_the_agency_settings_page_has_nothing_of_the_target(): void
    {
        $html = $this->page('agency-settings')->assertStatus(200)->getContent();
        preg_match('/<div class="pnl-settings">.*<\/div>\s*<script>/s', $html, $body);
        $this->assertNotEmpty($body, 'the agency settings body is on the page');

        foreach (['name="target_system"', 'name="agency_target_period"', 'name="agency_target_diamonds_per_usd"', 'name="hours_days"', 'name="remaining_diamonds"', 'agency-target-', 'unit-target/switch', 'name="levels['] as $mark) {
            $this->assertStringNotContainsString($mark, $body[0], "the agency settings page still carries {$mark}");
        }
        $this->assertStringContainsString('name="host_leave_mode"', $body[0], 'the agency\'s own settings stay');
    }
}
