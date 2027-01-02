<?php

namespace Modules\Targets\Tests\Feature\Targets;

use App\Models\Admin;
use App\Models\User;
use Modules\Targets\Services\Earnings\UnitTargetSystem;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\IsolatesAppSettingsFile;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * nothing proved the CONFIRMED path of a
 * tiered -> unit switch while open earnings rows exist. Every other test either
 * closes all open rows first (so no confirmation is ever needed) or switches
 * WITHOUT ticking, so removing the confirmation path left the whole suite green.
 *
 * This one is the operator's real journey, on the system page (the
 * system is chosen on a page of its own, the unit priced on its own): the page carries the confirmation field because
 * a row is open, the browser's own form is submitted with it confirmed, the system
 * flips, and the open row is closed by the settlement the switch queues
 * (QUEUE_CONNECTION=sync in tests).
 */
class UnitSwitchConfirmedClosesOpenRowsTest extends TestCase
{
    use DatabaseTransactions;
    use IsolatesAppSettingsFile;
    use ProvisionsAdminRbac;

    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL admin schema');
        }

        foreach (['admin_users', 'admin_roles', 'admin_role_users', 'admin_permissions', 'admin_role_permissions', 'unit_target_policies', 'unit_target_system_changes', 'user_target_earnings', 'settings', 'admin_menu'] as $table) {
            if (! Schema::hasTable($table)) {
                $this->markTestSkipped("required table {$table} missing in the test DB");
            }
        }

        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        $this->backupAppSettingsFiles();

        Cache::flush();
        Cache::forever('host_agency', 1);

        // Rows other suites left committed would make the host count (and the page) depend on the database, not on this test.
        DB::table('user_target_earnings')->where('is_finished', 0)->update(['is_finished' => 1]);
        // the units are switched to only with a unit price in force (priced on the units page first)
        DB::table('unit_target_policies')->insert(['unit_diamonds' => 10000, 'unit_amount' => '1.0000', 'agency_amount' => '0.1000', 'bd_amount' => '0.0000',
            'agency_percent' => '0', 'bd_percent' => '0', 'effective_from' => now()->subDay()->format('Y-m-d H:i:s'), 'created_at' => now(), 'updated_at' => now()]);

        $id = DB::table('admin_users')->insertGetId([
            'email' => 'i517_' . uniqid(), 'password' => bcrypt('x'), 'name' => 'proof',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        $this->admin = Admin::findOrFail($id);
    }

    protected function tearDown(): void
    {
        $this->restoreAppSettingsFiles();

        parent::tearDown();
    }

    private function seedOpenTieredRow(): int
    {
        $host = User::factory()->create(['agency_id' => null]);

        return DB::table('user_target_earnings')->insertGetId([
            'user_id' => $host->id, 'month' => now()->month, 'year' => now()->year,
            'period_type' => 'monthly', 'earning_usd' => 0, 'agency_earning_usd' => 0, 'is_finished' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function tab(): string
    {
        return $this->actingAs($this->admin, 'admin')
            ->get('/admin/agency-target-system')
            ->assertStatus(200)
            ->getContent();
    }

    /**
     * What the browser POSTs for the target page's form when the operator picks the unit system and types its prices: the form's named
     * controls in document order (the levels as the page drew them), the radio on units, and confirm_switch as the page's confirm dialog
     * leaves it - "1" once the operator confirmed, empty otherwise.
     */
    private function submission(string $html, bool $confirmed): array
    {
        // the form's own markup (the kit's option cards and the row <template> are more than libxml's HTML 4 parser keeps inside a form)
        $start = strpos($html, 'id="agency_target_system_form"');
        $this->assertNotFalse($start, 'the target form is missing from the page');
        $form = substr($html, $start, strpos($html, '</form>', $start) - $start);
        $form = preg_replace('#<template.*?</template>#s', '', $form);

        $pairs = [];
        preg_match_all('/<input\b[^>]*>/', $form, $inputs);
        foreach ($inputs[0] as $tag) {
            $attr = fn (string $a) => preg_match('/\s' . $a . '="([^"]*)"/', $tag, $m) ? html_entity_decode($m[1]) : null;
            $name = $attr('name');
            if ($name === null || $name === '' || preg_match('/\sdisabled\b/', $tag)) {
                continue;
            }
            $type = strtolower((string) $attr('type'));
            if ($type === 'radio') {
                if ($attr('value') === 'units') {
                    $pairs[] = $name . '=units';
                }
                continue;
            }
            if ($type === 'checkbox') {
                continue;
            }
            $pairs[] = rawurlencode($name) . '=' . rawurlencode((string) $attr('value'));
        }
        parse_str(implode('&', $pairs), $data);
        $this->assertStringContainsString('value="units"', $form, 'the unit system is one of the choices of the form');
        $data['target_system'] = 'units'; // the operator picks the unit card
        if ($confirmed) {
            $data['confirm_switch'] = '1';
        }

        return $data;
    }

    public function test_confirmed_switch_with_an_open_row_flips_the_system_and_closes_the_row(): void
    {
        $rowId = $this->seedOpenTieredRow();
        $this->assertSame(UnitTargetSystem::TIERED, UnitTargetSystem::current());

        $html = $this->tab();
        $this->assertMatchesRegularExpression(
            '/<input[^>]*name="confirm_switch"/',
            $html,
            'an open row exists, so the page must carry the confirm_switch field its confirm dialog fills'
        );

        $data = $this->submission($html, true);
        $this->assertSame('units', $data['target_system'] ?? null);

        $this->actingAs($this->admin, 'admin')
            ->post('/admin/agency-target-system', $data)
            ->assertRedirect(admin_url('agency-target-system'))
            ->assertSessionHasNoErrors();

        $this->assertSame(UnitTargetSystem::UNIT, UnitTargetSystem::current(), 'the confirmed switch did not happen');

        $row = DB::table('user_target_earnings')->where('id', $rowId)->first();
        $this->assertSame(1, (int) $row->is_finished, 'the open row was not closed by the switch');
        $this->assertSame('system_switch', $row->closed_by);
    }

    /** The contrast that makes the test above mean something: same page, same open row, not confirmed. */
    public function test_the_same_submission_without_the_confirmation_changes_nothing(): void
    {
        $rowId = $this->seedOpenTieredRow();

        $data = $this->submission($this->tab(), false);
        $this->assertEmpty($data['confirm_switch'] ?? '');

        $this->actingAs($this->admin, 'admin')->post('/admin/agency-target-system', $data)
            ->assertStatus(302)
            ->assertSessionHasErrors(['confirm_switch']);

        $this->assertSame(UnitTargetSystem::TIERED, UnitTargetSystem::current());
        $this->assertSame(0, (int) DB::table('user_target_earnings')->where('id', $rowId)->value('is_finished'));
    }
}
