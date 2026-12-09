<?php

namespace Modules\AgencyApp\Tests\Feature\Targets;

use Modules\AgencyApp\Console\UpdateUserSalaries;
use App\Models\Admin;
use Modules\AgencyApp\Entities\Target;
use Modules\AgencyApp\Entities\TargetGeneration;
use Modules\Targets\Entities\UnitTargetPolicy;
use Carbon\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\ProvisionsAdminRbac;
use Modules\Targets\Tests\Concerns\PurgesTargetsTable;
use Tests\Feature\Regression\RegressionTestCase;

class AdamProofTest extends RegressionTestCase
{
    use PurgesTargetsTable;
    use ProvisionsAdminRbac;
    use \Modules\AgencyApp\Tests\Concerns\SavesTheLadderOnTheTargetPage;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('target_edits')->delete();
        $this->purgeTargetsTable();
    }

    private function adminWithRole(string $roleSlug): Admin
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'i154_' . uniqid(),
            'password' => bcrypt('x'),
            'name' => 'issue 154',
            'type' => 'employee',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('admin_role_users')->insert([
            'role_id' => $this->adminRoleId($roleSlug), 'user_id' => $id,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return Admin::findOrFail($id);
    }

    private function row(int $d): array
    {
        return ['diamonds' => $d, 'usd' => 50, 'agency_share' => 20, 'db_percentage' => 10,
                'hours' => 0, 'days' => 0, 'moment' => '', 'reel' => ''];
    }

    /**
     * PROOF B, fixed: host_percent = 0 used to pass every check and pay the
     * host $0.0000 per unit, forever, on an insert-only table - the same trap
     * already closed for legacy unit_amount but missing from its new-shape
     * replacement. rejectionReason() must now refuse it.
     */
    public function test_a_new_shape_unit_policy_with_a_zero_host_share_is_rejected(): void
    {
        $reason = UnitTargetPolicy::rejectionReason([
            'unit_diamonds' => '1000',
            'host_percent' => '0',
            'agency_percent' => '20',
            'bd_percent' => '10',
            'effective_from' => Carbon::now()->addMinute(),
        ], Carbon::now());

        $this->assertSame(__('unit_target_host_percent_must_be_positive'), $reason,
            'host_percent=0 must be refused exactly as legacy unit_amount=0 already is');

        // agency_percent/bd_percent = 0 is a real, legitimate configuration
        // (an agency or BD earning nothing from a unit) and must stay accepted -
        // the fix must not overreach into rejecting those too.
        $stillAccepted = UnitTargetPolicy::rejectionReason([
            'unit_diamonds' => '1000',
            'host_percent' => '50',
            'agency_percent' => '0',
            'bd_percent' => '0',
            'effective_from' => Carbon::now()->addMinute(),
        ], Carbon::now());

        $this->assertNull($stillAccepted, 'agency_percent/bd_percent = 0 remains a valid configuration');
    }

    /**
     * PROOF C, part 1 (unit level): a skipped sweep is now distinguishable
     * from a real one by its exit code, not just its log text.
     */
    public function test_a_skipped_sweep_returns_a_distinct_exit_code_not_success(): void
    {
        $lock = Cache::lock(UpdateUserSalaries::LOCK, 1800);
        $this->assertTrue($lock->get());

        try {
            $exit = Artisan::call('users:update-salaries');
            $this->assertSame(UpdateUserSalaries::SKIPPED, $exit,
                'a skipped sweep must not return Command::SUCCESS - that is what made it indistinguishable from a real one');
            $this->assertStringContainsString('already running - skipped', Artisan::output());
        } finally {
            $lock->release();
        }
    }

    /**
     * PROOF C, part 2 and PROOF D, on the target page (the agencies split, card 6: TargetController and its Confirm are gone; the page saves
     * the ladder through LadderChangeSettlement). With the scheduled sweep's lock held, the sweep is skipped (UpdateUserSalaries::SKIPPED)
     * and a ladder save must write no generation at all - the old ladder's windows were never settled.
     */
    public function test_a_ladder_save_writes_nothing_while_the_scheduled_sweep_holds_the_lock(): void
    {
        if (!Schema::hasTable('admin_users') || !Schema::hasTable('admin_role_users')) {
            $this->markTestSkipped('needs the MySQL admin schema');
        }

        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        Cache::forever('host_agency', 1);

        TargetGeneration::startNew([$this->row(1000)], Carbon::now()->subHour());
        $generationsBefore = TargetGeneration::query()->count();

        $admin = $this->adminWithRole('administrator');
        $lock = Cache::lock(UpdateUserSalaries::LOCK, 1800);
        $this->assertTrue($lock->get());

        try {
            $response = $this->addLevelOnTheTargetPage($admin, 2500, self::oldPercentInDollars(2500, 30), self::oldPercentInDollars(2500, 7));
        } finally {
            $lock->release();
        }

        $response->assertRedirect()->assertSessionHasErrors('form');
        $this->assertSame($generationsBefore, TargetGeneration::query()->count(),
            'no new generation was inserted - the settle pass never ran');
        $this->assertSame(0, Target::currentLadder()->where('diamonds', 2500)->count(),
            'the new level never reached the ladder either');
    }

    /** the settlement's own lock (LadderChangeSettlement::LOCK): two ladder saves never run at once - the second writes nothing */
    public function test_a_ladder_save_writes_nothing_while_another_save_holds_the_settlement_lock(): void
    {
        if (!Schema::hasTable('admin_users') || !Schema::hasTable('admin_role_users')) {
            $this->markTestSkipped('needs the MySQL admin schema');
        }

        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        Cache::forever('host_agency', 1);

        TargetGeneration::startNew([$this->row(1000)], Carbon::now()->subHour());
        $generationsBefore = TargetGeneration::query()->count();

        $admin = $this->adminWithRole('administrator');
        $lock = Cache::lock(\Modules\AgencyApp\Services\Earnings\LadderChangeSettlement::LOCK, 300);
        $this->assertTrue($lock->get());

        try {
            $response = $this->addLevelOnTheTargetPage($admin, 2500, self::oldPercentInDollars(2500, 30), self::oldPercentInDollars(2500, 7));
        } finally {
            $lock->release();
        }

        $response->assertRedirect()->assertSessionHasErrors(['form' => __('update_start')]);
        $this->assertSame($generationsBefore, TargetGeneration::query()->count(), 'the second save wrote no generation');

        // the control: with the lock free the same save goes through
        $this->addLevelOnTheTargetPage($admin, 2500, self::oldPercentInDollars(2500, 30), self::oldPercentInDollars(2500, 7))
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(1, Target::currentLadder()->where('diamonds', 2500)->count());
    }
}
