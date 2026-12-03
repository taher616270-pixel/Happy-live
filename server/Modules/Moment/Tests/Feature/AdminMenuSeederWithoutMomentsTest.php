<?php

declare(strict_types=1);

namespace Modules\Moment\Tests\Feature;

use Database\Seeders\AdminMenuRebuildSeeder;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * The moments plant their own menu (feature.json slots.panel_menu), so the base menu seeder must not insist on their pages:
 * on a base that never had the moments (no Moments section, no moments row) its integrity check passes,
 * and it does not plant the rows back.
 */
final class AdminMenuSeederWithoutMomentsTest extends RegressionTestCase
{
    public function test_the_seeder_passes_on_a_menu_without_the_moments_and_does_not_replant_them(): void
    {
        if (! DB::table('admin_menu')->where('title', 'Games')->whereNull('uri')->exists()) {
            (new AdminMenuRebuildSeeder)->run();
        }

        DB::table('admin_menu')->whereIn('uri', ['moments'])->delete();
        DB::table('admin_menu')->where('parent_id', 0)->where('title', 'Moments')->whereNull('uri')->delete();

        (new AdminMenuRebuildSeeder)->run();

        $this->assertSame(0, DB::table('admin_menu')->whereIn('uri', ['moments'])->count(), 'the base does not plant the moments pages');
        $this->assertSame(0, DB::table('admin_menu')->where('parent_id', 0)->where('title', 'Moments')->count());
    }
}
