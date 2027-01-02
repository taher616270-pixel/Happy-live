<?php

namespace Modules\Targets\Tests\Feature\Targets;

use Modules\Targets\Jobs\SettleTargetSystemSwitch;
use Modules\Targets\Entities\UnitTargetPolicy;
use Modules\Targets\Services\Earnings\UnitTargetLedger;
use Modules\Targets\Services\Earnings\UnitTargetSystem;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The observer's epoch-cache callback runs after the commit, in the same list as
 * SettleTargetSystemSwitch::dispatch()->afterCommit(), and Laravel runs that list in one loop with no try/catch.
 * So a cache error in the callback is caught and logged: the switch is committed, and its settlement is still
 * dispatched.
 */
class UnitTargetSystemChangeObserverCacheGuardTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['unit_target_policies', 'unit_target_system_changes', 'settings'] as $t) {
            if (!Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing in the test DB.");
            }
        }
    }

    protected function tearDown(): void
    {
        // unit_target_policies is insert-only (DB trigger refuses DELETE/
        // UPDATE, by design - see its own migration) and is left as-is, the
        // same way real history would be; the switch audit and the setting
        // row are the only state this test needs to reset.
        DB::table('unit_target_system_changes')->delete();
        DB::table('settings')->where('key', UnitTargetSystem::SETTING_KEY)->delete();
        Cache::forget(UnitTargetSystem::SETTING_KEY);
        Cache::forget(\App\Helpers\Common::settingCacheKey(UnitTargetSystem::SETTING_KEY));
        Cache::forget('all_settings');
        Cache::forget(UnitTargetLedger::EPOCH_CACHE_KEY);

        parent::tearDown();
    }

    public function test_a_throwing_epoch_cache_callback_does_not_starve_the_settlement_dispatch(): void
    {
        // effective_from 50 YEARS AGO, not now() (test-isolation fix, found
        // while investigating cross-test contamination, - see this
        // class's own docblock for why this row cannot be wrapped in
        // DatabaseTransactions and therefore leaks permanently into whatever
        // database the suite runs against, unit_target_policies being
        // insert-only by trigger). "now()" put this row's effective_from
        // within the SAME SECOND as any other test's own freshly-created
        // policy elsewhere in the same run (Carbon truncates to the second on
        // this column), which is a real tie UnitTargetPolicy::inForceAt()
        // then had to break - and it broke it towards THIS row, created_by
        // null, in at least one measured case
        // (PanelUserModelIsNotGuaranteedTest::
        // test_the_write_endpoints_answer_a_session_holding_the_vendor_model,
        // asserting a real admin id and getting 0 instead). Fifty years in
        // the past can never tie with a "now()" written by any other test,
        // ever, while still satisfying switchTo()'s own "a policy must be in
        // force" requirement exactly as well as "now" did.
        //
        // validatedAt set to the SAME past instant, not left null: booted()'s
        // creating hook checks retroactivity against $policy->validatedAt
        // (defaulting to real now() only when null), so a bare ::create()
        // with an old effective_from and no validatedAt is refused as
        // retroactive by the model's own guard - the one this test is not
        // about. A public property, not a fillable column, hence built and
        // saved directly rather than through ::create()'s mass assignment.
        // unit_diamonds 10000, not 1000 (second test-isolation fix, same
        // investigation): 10000 is the de-facto default every other test in
        // this suite posts (SetsUpUnitTargetPolicyCases::payload() and its own
        // copies elsewhere) - matching it means this permanently-leaked row
        // can never become the OLD side of another test's own
        // isSharpRateChange() comparison by accident. 1000 did exactly that,
        // measured: a DIFFERENT test posting the common 10000 against this
        // row's 1000 is a tenfold jump (over SHARP_CHANGE_FACTOR=5), which
        // that test's own form submission (no confirm_big_change - it has no
        // reason to expect one) got silently REFUSED by, then read whatever
        // policy was already in force - this leaked row - instead of the
        // version it thought it had just saved.
        $backdated = now()->subYears(50);
        $leakedPolicy = new UnitTargetPolicy([
            'unit_diamonds' => 10000,
            'unit_amount' => 1,
            'agency_percent' => 20,
            'bd_percent' => 10,
            'effective_from' => $backdated,
            'created_by' => null,
        ]);
        $leakedPolicy->validatedAt = $backdated;
        $leakedPolicy->save();

        Bus::fake([SettleTargetSystemSwitch::class]);

        Log::spy();

        // The epoch-cache key throws on its SECOND call within this commit, the one the observer's afterCommit callback
        // makes (the FIRST is the synchronous drop earlier in created(), which must keep succeeding). Every other cache
        // key switchTo() itself touches (the settings keys) is let through normally.
        $epochForgetCalls = 0;

        Cache::shouldReceive('forget')
            ->withArgs(fn ($key) => $key === UnitTargetLedger::EPOCH_CACHE_KEY)
            ->andReturnUsing(function () use (&$epochForgetCalls) {
                $epochForgetCalls++;

                if ($epochForgetCalls === 2) {
                    throw new \RuntimeException('redis blip (measured, simulated)');
                }

                return true;
            });
        Cache::shouldReceive('forever')
            ->withArgs(fn ($key) => $key === UnitTargetLedger::EPOCH_CACHE_KEY)
            ->andReturn(true);
        Cache::shouldReceive('forget')->andReturn(true);
        Cache::shouldReceive('forever')->andReturn(true);
        Cache::shouldReceive('get')->andReturnUsing(fn ($key, $default = null) => value($default));
        Cache::shouldReceive('put')->andReturn(true);
        Cache::shouldReceive('rememberForever')->andReturnUsing(fn ($key, $callback) => $callback());

        // switchTo() wraps the setting write + the audit insert in its OWN
        // DB::transaction() - this call returning is the real commit the
        // observer's afterCommit list needs to fire against.
        $switched = UnitTargetSystem::switchTo(UnitTargetSystem::UNIT, null);

        $this->assertTrue($switched, 'the switch itself must succeed despite the cache blip');

        // THE FIX TARGET: the settlement job must still be dispatched even
        // though the callback registered immediately before it on the same
        // afterCommit list threw.
        Bus::assertDispatched(SettleTargetSystemSwitch::class);

        // The failure must be LOGGED, not silently lost.
        Log::shouldHaveReceived('error')
            ->withArgs(fn ($message, $context = []) =>
                str_contains($message, 'UnitTargetSystemChangeObserver')
                && ($context['exception'] ?? null) instanceof \Throwable)
            ->once();
    }
}
