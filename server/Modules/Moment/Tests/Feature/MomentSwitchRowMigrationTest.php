<?php

declare(strict_types=1);

namespace Modules\Moment\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Moment\Entities\Moment;
use Tests\TestCase;

/**
 * 2026_10_19_110000: the app_features row of the moments is called 'moments' (it was 'moment'). A server that had the old row
 * keeps the owner's decision; a server with moments but no row gets it open; an empty server gets it closed; a row that is
 * already there is never touched.
 */
final class MomentSwitchRowMigrationTest extends TestCase
{
    use DatabaseTransactions;

    private function run_(): void
    {
        $migration = require base_path('Modules/Moment/Database/Migrations/2026_10_19_110000_settle_the_moment_switch_row.php');
        $migration->up();
    }

    private function reset_(): void
    {
        DB::table('app_features')->whereIn('slug', ['moment', 'moments'])->delete();
        DB::table('moment')->delete();
    }

    private function rowStatus(string $slug): ?int
    {
        $s = DB::table('app_features')->where('slug', $slug)->value('status');

        return $s === null ? null : (int) $s;
    }

    public function test_the_old_rows_decision_travels_to_the_new_row_open_or_closed(): void
    {
        foreach ([0, 1] as $status) {
            $this->reset_();
            DB::table('app_features')->insert(['name' => 'Moment Feature', 'slug' => 'moment', 'status' => $status]);

            $this->run_();

            $this->assertSame($status, $this->rowStatus('moments'), "old row status {$status}");
            $this->assertSame($status, $this->rowStatus('moment'), 'the old row is left as it was');
        }
    }

    public function test_without_an_old_row_the_new_row_follows_whether_the_server_has_moments(): void
    {
        $this->reset_();
        $this->run_();
        $this->assertSame(0, $this->rowStatus('moments'), 'an empty server starts closed');

        $this->reset_();
        Moment::query()->create(['user_id' => User::factory()->create()->id, 'description' => 'p']);
        $this->run_();
        $this->assertSame(1, $this->rowStatus('moments'), 'a server that has moments starts open');
    }

    public function test_an_existing_new_row_is_never_touched_and_a_second_run_changes_nothing(): void
    {
        $this->reset_();
        DB::table('app_features')->insert(['name' => 'Moment Feature', 'slug' => 'moment', 'status' => 1]);
        DB::table('app_features')->insert(['name' => 'Owner closed it', 'slug' => 'moments', 'status' => 0]);

        $this->run_();
        $this->run_();

        $this->assertSame(0, $this->rowStatus('moments'));
        $this->assertSame('Owner closed it', DB::table('app_features')->where('slug', 'moments')->value('name'));
        $this->assertSame(1, DB::table('app_features')->where('slug', 'moments')->count());
    }
}
