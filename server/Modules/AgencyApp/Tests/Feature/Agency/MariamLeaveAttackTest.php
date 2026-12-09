<?php

namespace Modules\AgencyApp\Tests\Feature\Agency;

use App\Models\Admin;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Modules\AgencyApp\Tests\Concerns\BuildsHostWithTargetsWorld;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

class MariamLeaveAttackTest extends TestCase
{
    use BuildsHostWithTargetsWorld;
    use DatabaseTransactions;
    use ProvisionsAdminRbac;
    use \Tests\Concerns\IsolatesAppSettingsFile;

    private array $world;
    private int $other = 976201;
    private User $otherOwner;
    private User $otherHost;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Cache::put('host_agency', 1);
        $this->backupAppSettingsFiles(json_encode(['make_rooms_top' => '0']));
        $this->withoutMiddleware([
            \App\Http\Middleware\VerifyCsrfToken::class, \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class, \App\Http\Middleware\UpdateLastSeen::class, \App\Http\Middleware\AppFeatureEnable::class,
        ]);
        $this->world = $this->buildHostWithTargetsWorld(976200);
        $this->otherOwner = User::factory()->create(['type_user' => 1]);
        $this->otherHost = User::factory()->create(['type_user' => 1, 'is_host' => 1]);
        Schema::disableForeignKeyConstraints();
        DB::table('agencies')->insert([
            'id' => $this->other, 'name' => 'QA-MAR-OTHER', 'type' => 1, 'country_id' => 0, 'app_owner_id' => $this->otherOwner->id, 'coins' => 0, 'phone' => '4000976201',
            'phone_code' => '+20', 'status' => 1, 'is_frozen' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        Schema::enableForeignKeyConstraints();
        DB::table('users')->whereIn('id', [$this->otherOwner->id, $this->otherHost->id])->update(['agency_id' => $this->other]);
        DB::table('settings')->whereIn('key', ['host_can_leave_agency', 'leave_from_day', 'leave_to_day'])->delete();
    }

    protected function tearDown(): void
    {
        $this->restoreAppSettingsFiles();
        parent::tearDown();
    }

    private function mode(string $m): void
    {
        DB::table('settings')->where('key', 'host_leave_mode')->delete();
        DB::table('settings')->insert(['key' => 'host_leave_mode', 'value' => $m]);
        Cache::flush();
    }

    private function agencyOf(int $id): int
    {
        return (int) DB::table('users')->where('id', $id)->value('agency_id');
    }

    public function test_idor_owner_of_other_agency_and_plain_host_cannot_kick(): void
    {
        $this->mode('owner');
        $host = $this->world['host'];
        Sanctum::actingAs($this->otherOwner->fresh());
        $r = $this->postJson('/api/agencies/kick-of-agency', ['user_id' => $host->id]);
        fwrite(STDERR, "\nIDOR other-owner: " . $r->getContent() . "\n");
        $this->assertSame(976200, $this->agencyOf($host->id));

        $co = User::factory()->create(['type_user' => 1, 'is_host' => 1]);
        DB::table('users')->where('id', $co->id)->update(['agency_id' => 976200]);
        Sanctum::actingAs($host->fresh());
        $r = $this->postJson('/api/agencies/kick-of-agency', ['user_id' => $co->id]);
        fwrite(STDERR, 'plain host kicks co-host: ' . $r->getStatusCode() . ' ' . $r->getContent() . "\n");
        $this->assertSame(976200, $this->agencyOf($co->id));

        Sanctum::actingAs($this->world['owner']->fresh());
        $this->postJson('/api/agencies/kick-of-agency', ['user_id' => $this->world['owner']->id]);
        $this->assertSame(976200, $this->agencyOf($this->world['owner']->id));
    }

    public function test_self_mode_owner_cannot_remove_and_owner_cannot_leave(): void
    {
        $this->mode('self');
        $host = $this->world['host'];
        Sanctum::actingAs($this->world['owner']->fresh());
        $this->postJson('/api/agencies/kick-of-agency', ['user_id' => $host->id]);
        $this->assertSame(976200, $this->agencyOf($host->id));
        $r = $this->postJson('/api/agencies/request-leave-agency');
        fwrite(STDERR, "\nowner leaves in self: " . $r->getContent() . "\n");
        $this->assertSame(976200, $this->agencyOf($this->world['owner']->id));
    }

    public function test_transaction_level_panel_vs_app_kick(): void
    {
        $this->mode('self');
        $levels = [];
        DB::listen(function ($q) use (&$levels) {
            if (str_contains($q->sql, 'for update') && str_contains($q->sql, '`users`')) {
                $levels[] = DB::transactionLevel();
            }
        });
        $base = DB::transactionLevel();
        $actor = $this->employee(['kick-agency-switch-users']);
        $host = $this->world['host'];
        $this->actingAs($actor, 'admin')->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])->post("/admin/users/{$host->id}/kick-agency")->assertOk();
        $panel = $levels;
        $levels = [];
        fwrite(STDERR, "\nbase=$base panel user-lock levels=" . json_encode($panel) . "\n");
        DB::table('users')->where('id', $host->id)->update(['agency_id' => 976200]);
        Sanctum::actingAs($host->fresh());
        $this->postJson('/api/agencies/request-leave-agency')->assertOk();
        fwrite(STDERR, 'app user-lock levels=' . json_encode($levels) . "\n");
        // the fix (1.7.77): every lock of the user, the panel's and the app's, is taken inside a transaction of its own (Mariam's finding was the panel's at the base level)
        $this->assertNotEmpty($panel, 'the panel path locks the user');
        $this->assertGreaterThan($base, min($panel), 'panel path locks outside any transaction');
        $this->assertGreaterThan($base, min($levels ?: [$base]), 'app path locks outside any transaction');
    }

    public function test_stale_model_kick_removes_him_from_the_agency_he_moved_to(): void
    {
        $host = $this->world['host'];
        $stale = User::find($host->id);
        DB::table('users')->where('id', $host->id)->update(['agency_id' => $this->other]);
        $refused = false;
        try {
            DB::transaction(fn () => app(\Modules\AgencyApp\Support\Agencies\AgencyMembership::class)->kickUserFromAgency($stale, 1, 976200));
        } catch (\Modules\AgencyApp\Support\Roles\AgencyMembershipRefused) {
            $refused = true;
        }
        $this->assertTrue($refused, 'the exit from A is refused: he is in B now');
        fwrite(STDERR, "\nstale kick: agency now=" . $this->agencyOf($host->id) . ' (B=' . $this->other . ")\n");
        $this->assertSame($this->other, $this->agencyOf($host->id), 'kick from A must not remove him from B');
    }

    /** Salim's call on P3-2: a country manager takes out the hosts of his country's agencies only; the platform staff anyone */
    public function test_a_country_manager_removes_hosts_of_his_countries_only(): void
    {
        $mine = (int) DB::table('countries')->insertGetId(['name' => 'QA-MAR-C1-' . uniqid(), 'e_name' => 'QA-MAR-C1', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $theirs = (int) DB::table('countries')->insertGetId(['name' => 'QA-MAR-C2-' . uniqid(), 'e_name' => 'QA-MAR-C2', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('agencies')->where('id', 976200)->update(['country_id' => $mine]);
        DB::table('agencies')->where('id', $this->other)->update(['country_id' => $theirs]);
        $managerId = (int) DB::table('admin_users')->insertGetId(['email' => 'qa-mar-c-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA mar country', 'type' => 'country', 'country_id' => $mine, 'created_at' => now(), 'updated_at' => now()]);
        $manager = Admin::findOrFail($managerId);
        $this->actingAs($manager, 'admin');
        \Illuminate\Support\Facades\Auth::shouldUse('admin');

        $refused = false;
        try {
            \Modules\AgencyApp\Support\Agencies\PanelHostRemoval::assertInReach($this->otherHost->fresh());
        } catch (\Modules\AgencyApp\Support\Roles\AgencyMembershipRefused) {
            $refused = true;
        }
        $this->assertTrue($refused, 'a host of an agency of another country is out of his reach');

        \Modules\AgencyApp\Support\Agencies\PanelHostRemoval::assertInReach($this->world['host']->fresh());
        $this->addToAssertionCount(1);

        $this->actingAs($this->employee(['kick-agency-switch-users']), 'admin');
        \Modules\AgencyApp\Support\Agencies\PanelHostRemoval::assertInReach($this->otherHost->fresh());
        $this->addToAssertionCount(1);
    }

    private function employee(array $slugs): Admin
    {
        $id = (int) DB::table('admin_users')->insertGetId(['email' => 'qa-mar-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA mar', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        $roleId = $this->adminRoleId('qa-mar-' . uniqid(), ['name' => 'qa-mar']);
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        foreach ($slugs as $slug) {
            $pid = DB::table('admin_permissions')->where('slug', $slug)->value('id') ?: DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_role_permissions')->updateOrInsert(['role_id' => $roleId, 'permission_id' => $pid], ['created_at' => now(), 'updated_at' => now()]);
        }
        Admin::flushAllCachedPermissions();

        return Admin::findOrFail($id);
    }
}
