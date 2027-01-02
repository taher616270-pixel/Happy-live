<?php

namespace Modules\Targets\Tests\Concerns;

use App\Models\Admin;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Targets\Entities\UnitTargetPolicy;
use Modules\Targets\Services\Earnings\UnitTargetSystem;
use Tests\Concerns\IsolatesAppSettingsFile;
use Tests\Concerns\ProvisionsAdminRbac;

/**
 * The setting up the unit target policy and switch cases share: no policy version and no switch row to start with, a platform
 * admin, a configured rate, and the form's payload saved the way the old unit screen saved it.
 */
trait SetsUpUnitTargetPolicyCases
{
    use DatabaseTransactions;
    use IsolatesAppSettingsFile;
    use ProvisionsAdminRbac;
    use PurgesUnitTargetPolicyTables;

    private Admin $platformAdmin;

    /**
     * Every case here assumes it starts with
     * no policy version and no switch row, and DatabaseTransactions can only
     * roll back what the case itself wrote. A version COMMITTED by anything
     * else - a concurrency test that died before its tearDown, or the TRUNCATE
     * case that used to live in this file and implicitly committed its own
     * fixtures - survived into the next run: measured, one leftover version
     * turned 8 cases red when this file ran alone, while the full directory
     * stayed green because UnitTargetConcurrencyTest purges before it.
     *
     * So the precondition is established here, not assumed. It has to happen
     * BEFORE setUpTraits() opens the wrapping transaction: the purge drops and
     * re-creates the immutability triggers, and that DDL would implicitly
     * commit the transaction it ran inside - the exact bug being fixed. The
     * TRUNCATE case itself is in UnitTargetPolicyTruncateTest, which commits on
     * purpose and cleans up after itself.
     */
    protected function setUpTraits()
    {
        if (DB::connection()->getDriverName() === 'mysql'
            && Schema::hasTable('unit_target_policies')
            && Schema::hasTable('unit_target_system_changes')
            && (DB::table('unit_target_policies')->exists()
                || DB::table('unit_target_system_changes')->exists()
                || DB::table('settings')->where('key', UnitTargetSystem::SETTING_KEY)->exists())
        ) {
            DB::table('settings')->where('key', UnitTargetSystem::SETTING_KEY)->delete();
            $this->purgeUnitTargetPolicyTables();
        }

        return parent::setUpTraits();
    }

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL admin schema');
        }

        foreach (['admin_users', 'admin_roles', 'admin_role_users', 'admin_permissions', 'admin_role_permissions', 'unit_target_policies', 'unit_target_system_changes', 'settings'] as $table) {
            if (! Schema::hasTable($table)) {
                $this->markTestSkipped("required table {$table} missing in the test DB");
            }
        }

        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);

        // One case writes to settings.json deliberately, to prove the switch
        // does NOT follow it. The real file is restored in tearDown.
        $this->backupAppSettingsFiles();

        // a percent-shaped version derives its dollar amounts only at a rate an admin set; these cases save as a server with one does
        $this->setRate(1000);

        $this->flushCache();

        $this->platformAdmin = $this->adminWithRole('administrator');
    }

    /**
     * A cold cache, with the one flag the screen lives behind put back: the
     * route carries `web-agency-feature`, exactly as the Targets screen does,
     * and a flushed `host_agency` would 403 every case here for a reason that
     * has nothing to do with what it is testing.
     */
    private function flushCache(): void
    {
        Cache::flush();
        Cache::forever('host_agency', 1);
    }

    protected function tearDown(): void
    {
        $this->restoreAppSettingsFiles();

        parent::tearDown();
    }

    private function adminWithRole(string $roleSlug, array $slugs = []): Admin
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'i153_' . uniqid(),
            'password' => bcrypt('x'),
            'name' => 'proof',
            'type' => 'employee',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $roleId = $this->adminRoleId($roleSlug);
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);

        foreach ($slugs as $slug) {
            $permissionId = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?? DB::table('admin_permissions')->insertGetId([
                    'name' => $slug, 'slug' => $slug, 'created_at' => now(), 'updated_at' => now(),
                ]);

            DB::table('admin_role_permissions')->updateOrInsert(
                ['role_id' => $roleId, 'permission_id' => $permissionId],
                ['created_at' => now(), 'updated_at' => now()]
            );
        }

        return Admin::findOrFail($id);
    }

    /**
     * A version in dollars: unit_amount is what the host is paid for one unit, and agency_percent/bd_percent are each a
     * percentage of it, paid on top. The default starts now, where the server puts the clock in; a case about effective_from
     * sets start_mode to 'later' and sends one.
     *
     * @return array<string, string>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'unit_diamonds' => '10000',
            'unit_amount' => '1.0000',
            'agency_percent' => '10',
            'bd_percent' => '5',
            'start_mode' => 'now',
        ], $overrides);
    }

    /** A configured exchange rate - used only to prove the legacy shape ignores it entirely. */
    private function setRate(int $diamondsPerUsd): void
    {
        DB::table('settings')->updateOrInsert(
            ['key' => \Modules\AgencyApp\Services\Earnings\TargetDiamondsRateService::KEY],
            ['value' => (string) $diamondsPerUsd, 'created_at' => now(), 'updated_at' => now()]
        );
        Cache::forget(\Modules\AgencyApp\Services\Earnings\TargetDiamondsRateService::KEY);
    }

    /** @return array<string, string> */
    private static function scheduled(string $effectiveFrom): array
    {
        return ['start_mode' => 'later', 'effective_from' => $effectiveFrom];
    }

    /**
     * A unit price version written the way the old unit screen wrote it - its form is retired with the target pages, so
     * through the model, which refuses an illegal version whoever writes it. Answers a redirect as the screen did, so the cases read the same.
     */
    private function savePolicy(array $overrides = [])
    {
        $data = $this->payload($overrides);
        $attributes = array_diff_key($data, array_flip(['start_mode', 'effective_from', 'confirm_big_change', 'created_by']));
        // one clock for "start now" and the check (as the units page does): read twice, a second boundary between them refuses it as past
        $now = Carbon::now();
        $attributes['effective_from'] = ($data['start_mode'] ?? 'now') === 'later' ? ($data['effective_from'] ?? '') : $now->format('Y-m-d H:i:s');

        try {
            $policy = new UnitTargetPolicy($attributes);
            $policy->created_by = (int) $this->platformAdmin->id;
            $policy->validatedAt = $now;
            $policy->save();
        } catch (\DomainException | \InvalidArgumentException | \Illuminate\Database\QueryException) {
            // refused: nothing is written
        }

        return \Illuminate\Testing\TestResponse::fromBaseResponse(redirect(admin_url('agency-target-units')));
    }
}
