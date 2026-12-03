<?php

namespace Modules\Levels\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;

use App\Models\Admin;
use Illuminate\Support\Facades\DB;

/**
 * Owner directive (2026-09-05), second half of the level-curve silent-failure
 * report: the panel's own defaults guaranteed the failure LevelCurveApplySilent-
 * FailureRegressionTest proves -- levels_count sat at a hardcoded "100" no
 * matter which ladder was selected, so picking e.g. the 150-level wealth
 * ladder left it mismatched, and Apply always rejected via
 * assertStrictlyAscending(). Fixed on two fronts:
 *
 *  1. work.blade.php: selecting a level type now fills levels_count with that
 *     type's actual current row count (still freely editable to shorten on
 *     purpose) -- covered by rendering, not by PHPUnit (it's a client-side
 *     'change' handler, no JS engine here).
 *  2. UpgradeLevelController::curvePreview() now also returns a `tail` block
 *     (existing_count / tail_level / tail_exp / last_curve_value /
 *     will_reject) computed read-only against the same `vips` table
 *     LevelCurveService::apply() itself reads -- so the exact same rejection
 *     apply() would throw is knowable BEFORE Apply is pressed. This test
 *     covers that server-side computation directly.
 *
 * The owner's third question (block Apply outright when will_reject is true,
 * vs. let the admin submit and see the error) is answered by BLOCKING --
 * work.blade.php's renderTailWarning() disables the Apply button whenever
 * will_reject is true. Reasoning: the Apply button already stays disabled
 * until a successful preview (pre-existing pattern); a *known* guaranteed
 * rejection is no different from an invalid field value in that sense, so
 * enforcing it the same way closes the loophole outright instead of trading
 * a silent failure for a visible-but-still-avoidable one. It does not block
 * the legitimate path (delete/fix the conflicting rows in the levels grid,
 * then Apply) -- it only refuses to submit a request whose failure is already
 * known before it is sent.
 */
class LevelCurvePreviewTailWarningTest extends RegressionTestCase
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
            'email' => 'qa-tailwarn-actor-' . uniqid(),
            'password' => bcrypt('x'),
            'name' => 'QA Tail Warning Actor',
            'type' => 'employee',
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
        DB::table($this->vipsTable())->where('type', self::TEST_TYPE)->delete();
    }

    private function preview(array $overrides = []): array
    {
        $response = $this->post(route('admin.level-curve-preview'), array_merge([
            'level_type'   => self::TEST_TYPE,
            'levels_count' => 3,
            'first_exp'    => 1000,
            'last_exp'     => 1320,
        ], $overrides), ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json']);

        $response->assertStatus(200);

        return $response->json();
    }

    public function test_no_tail_warning_when_the_curve_covers_every_existing_row(): void
    {
        for ($level = 1; $level <= 3; $level++) {
            DB::table($this->vipsTable())->insert([
                'type' => self::TEST_TYPE, 'level' => $level, 'exp' => $level * 10,
                'img' => '', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $data = $this->preview(['levels_count' => 3]);

        $this->assertSame(3, $data['tail']['existing_count']);
        $this->assertNull($data['tail']['tail_level']);
        $this->assertFalse($data['tail']['will_reject']);
    }

    public function test_tail_warning_is_informational_when_the_untouched_rows_stay_higher(): void
    {
        // Level 4 is far above anything a 3-level, growth-15% curve from 1000
        // could reach -- the tail exists (levels_count=3 < existing_count=4)
        // but Apply would still succeed.
        $seed = [1 => 10, 2 => 20, 3 => 30, 4 => 999_999_999_999];
        foreach ($seed as $level => $exp) {
            DB::table($this->vipsTable())->insert([
                'type' => self::TEST_TYPE, 'level' => $level, 'exp' => $exp,
                'img' => '', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $data = $this->preview(['levels_count' => 3]);

        $this->assertSame(4, $data['tail']['existing_count']);
        $this->assertSame(4, $data['tail']['tail_level']);
        $this->assertSame(999_999_999_999, $data['tail']['tail_exp']);
        $this->assertFalse($data['tail']['will_reject']);
    }

    /**
     * The exact shape of the owner's report at small scale: rows exist beyond
     * levels_count, and the curve outgrows them. This is the same fixture as
     * LevelCurveApplySilentFailureRegressionTest's failing-apply case --
     * proving the PREVIEW can see the rejection before Apply is ever pressed.
     */
    public function test_tail_warning_flags_the_exact_rejection_apply_would_throw(): void
    {
        $seed = [1 => 10, 2 => 20, 3 => 30, 4 => 40];
        foreach ($seed as $level => $exp) {
            DB::table($this->vipsTable())->insert([
                'type' => self::TEST_TYPE, 'level' => $level, 'exp' => $exp,
                'img' => '', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $data = $this->preview(['levels_count' => 3, 'first_exp' => 1000, 'last_exp' => 1320]);

        $this->assertSame(4, $data['tail']['existing_count']);
        $this->assertSame(4, $data['tail']['tail_level']);
        $this->assertSame(40, $data['tail']['tail_exp']);
        $this->assertSame(1320, $data['tail']['last_curve_value']);
        $this->assertTrue($data['tail']['will_reject']);

        // And Apply really does reject with exactly this shape -- the preview
        // is not predicting something apply() disagrees with.
        $response = $this->post(route('admin.level-curve-apply'), [
            'level_type' => self::TEST_TYPE, 'levels_count' => 3,
            'first_exp' => 1000, 'last_exp' => 1320,
        ]);
        $response->assertStatus(302);
        $toastr = session('toastr');
        $this->assertSame('error', $toastr->first('type'));
        $this->assertSame(40, (int) DB::table($this->vipsTable())->where('type', self::TEST_TYPE)->where('level', 4)->value('exp'));
    }
}
