<?php

namespace Modules\Levels\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;

use App\Models\Admin;
use Illuminate\Support\Facades\DB;

/**
 * REGRESSION GUARD (owner report 2026-09-05): "I applied the curve, went to
 * check the levels, they were never applied." Measured live on the demo
 * database: vips.updated_at for type=1 (100 levels) and type=2 (150 levels)
 * both sat frozen at 2026-08-08 13:49:06 while the panel had been used since.
 *
 * Root cause: UpgradeLevelController::curveApply() calls
 * LevelCurveService::generateToTarget()/apply(), and BOTH throw a plain
 * ValidationException on a business-rule violation (curve overflow,
 * duplicate rows, or -- the one that fires in practice --
 * assertStrictlyAscending() when the entered levels_count is smaller than
 * the type's existing row count and the freshly generated curve outruns the
 * untouched tail rows). Nothing in curveApply() ever catches that exception,
 * so Laravel's default handling takes over: redirect()->back()->withErrors()
 * for a normal (non-AJAX) form POST, with NO admin_toastr call reached and
 * NO `$errors` bag ever rendered anywhere in work.blade.php or
 * settings_new.blade.php. The admin sees the exact same page reload with no
 * message at all -- indistinguishable from the button doing nothing.
 *
 * Verified against production's own numbers: generateToTarget(100, 500, 2000000) (the
 * form's own defaults) produces level 100 = 511,000,000, while the demo's
 * real type=2 row 101 (untouched by a 100-level curve) sits at 162,300,000
 * -- a decrease, which is exactly what assertStrictlyAscending() rejects.
 * This test reproduces that same shape at a small scale: a curve that
 * outgrows one existing row past the requested range.
 */
class LevelCurveApplySilentFailureRegressionTest extends RegressionTestCase
{
    private const TEST_TYPE = 1;

    /**
     * Resolved off Modules\Levels\Entities\LevelTier rather than hardcoded, so
     * this test tracks whichever table LevelCurveService itself is currently
     * reading/writing (vips -> level_tiers rename in progress elsewhere).
     */
    private function vipsTable(): string
    {
        return (new \Modules\Levels\Entities\LevelTier())->getTable();
    }

    private function loginAsAdministrator(): Admin
    {
        $adminId = DB::table('admin_users')->insertGetId([
            'email'   => 'qa-curve-actor-' . uniqid(),
            'password'   => bcrypt('x'),
            'name'       => 'QA Curve Actor',
            'type'       => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId('administrator');
        DB::table('admin_role_users')->insert([
            'role_id' => $roleId, 'user_id' => $adminId,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $admin = Admin::find($adminId);
        $this->actingAs($admin, 'admin');

        return $admin;
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        $this->loginAsAdministrator();

        // Full control over "what already exists" for this type -- the QA
        // schema may or may not carry seeded vips rows, this test does not
        // depend on either.
        DB::table($this->vipsTable())->where('type', self::TEST_TYPE)->delete();
    }

    /**
     * The success path, through the REAL named route, REAL middleware group
     * (web, admin, admin.access, adminIp, multiLanguage, admin.rbac) and REAL
     * admin session -- not a hand-built Request::create() that lands in the
     * wrong guard. Curve length matches the existing row count exactly, so
     * every row is inside the generated curve and the write must succeed.
     */
    public function test_curve_apply_writes_vips_rows_through_the_full_http_route(): void
    {
        $before = now()->subDays(30);
        for ($level = 1; $level <= 10; $level++) {
            DB::table($this->vipsTable())->insert([
                'type' => self::TEST_TYPE, 'level' => $level, 'exp' => $level * 100,
                'img' => '', 'created_at' => $before, 'updated_at' => $before,
            ]);
        }

        $response = $this->post(route('admin.level-curve-apply'), [
            'level_type'   => self::TEST_TYPE,
            'levels_count' => 10,
            'first_exp'    => 500,
            'last_exp'     => 1760,
        ]);

        $response->assertStatus(302);

        $rows = DB::table($this->vipsTable())->where('type', self::TEST_TYPE)->orderBy('level')->get();
        $this->assertCount(10, $rows);
        // Every row was rewritten (fresh curve, not the old level*100 stub values)
        // and updated_at moved off the 30-day-old stamp -- proof of a real write,
        // not a no-op that happened to return 302.
        foreach ($rows as $row) {
            $this->assertNotEquals($row->level * 100, (int) $row->exp);
            $this->assertTrue(\Illuminate\Support\Carbon::parse($row->updated_at)->gt($before));
        }

        $toastr = session('toastr');
        $this->assertNotNull($toastr, 'a successful apply must flash a visible toastr');
        $this->assertSame('success', $toastr->first('type'));
    }

    /**
     * Reproduces the owner's exact report at small scale: rows exist beyond
     * the entered levels_count, and the requested curve outgrows them --
     * assertStrictlyAscending() throws, the whole write rolls back, and
     * (this is the actual bug) the admin must be told why instead of seeing
     * the page reload with nothing.
     */
    public function test_curve_apply_surfaces_a_visible_error_instead_of_failing_silently(): void
    {
        $before = now()->subDays(30);
        // Levels 1-3 will be inside the requested curve; level 4 is the
        // untouched "tail" row the new curve must stay below -- and won't.
        $seed = [1 => 10, 2 => 20, 3 => 30, 4 => 40];
        foreach ($seed as $level => $exp) {
            DB::table($this->vipsTable())->insert([
                'type' => self::TEST_TYPE, 'level' => $level, 'exp' => $exp,
                'img' => '', 'created_at' => $before, 'updated_at' => $before,
            ]);
        }

        $response = $this->post(route('admin.level-curve-apply'), [
            'level_type'   => self::TEST_TYPE,
            'levels_count' => 3,
            'first_exp'    => 1000,
            'last_exp'     => 1320,
        ]);

        $response->assertStatus(302);

        // Nothing must have been written -- the whole point of
        // assertStrictlyAscending() is to protect existing rows from an
        // inconsistent overwrite. That guarantee must survive this fix.
        $rows = DB::table($this->vipsTable())->where('type', self::TEST_TYPE)->orderBy('level')->get()->keyBy('level');
        $this->assertCount(4, $rows);
        foreach ($seed as $level => $exp) {
            $this->assertSame($exp, (int) $rows[$level]->exp);
            $this->assertSame(
                $before->format('Y-m-d H:i:s'),
                \Illuminate\Support\Carbon::parse($rows[$level]->updated_at)->format('Y-m-d H:i:s')
            );
        }

        // The failure must be VISIBLE. Before the fix this session key does
        // not exist at all -- the exception is swallowed by Laravel's default
        // ValidationException handling before admin_toastr() is ever called.
        $toastr = session('toastr');
        $this->assertNotNull($toastr, 'a failed apply must flash a visible error toastr, not redirect silently');
        $this->assertSame('error', $toastr->first('type'));
        // The message text is locale-translated (app locale is 'ar' here), so
        // assert on the level numbers the ascending guard names -- those are
        // digits, unaffected by translation, and pin this to the actual
        // business error rather than a generic catch-all message.
        $this->assertStringContainsString('4', $toastr->first('message'));
        $this->assertStringContainsString('1,320', $toastr->first('message'));
    }
}
