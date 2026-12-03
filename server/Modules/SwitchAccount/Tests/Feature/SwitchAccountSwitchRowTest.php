<?php

declare(strict_types=1);

namespace Modules\SwitchAccount\Tests\Feature;

use App\Features\AppCheckFeatures;
use App\Services\AppFeatureService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * An old server never ran feature:install, so it has no app_features row 'account_switch'. No row already means open everywhere; the
 * migration makes the row exist, OPEN, so the panel can show and close it, and never touches a row that is there.
 */
final class SwitchAccountSwitchRowTest extends TestCase
{
    use DatabaseTransactions;

    private const FIRST = '2024_03_24_165757_create_special_user_accounts_table';

    private function migration(): object
    {
        return require base_path('Modules/SwitchAccount/Database/Migrations/2026_10_19_100000_open_the_account_switch_row.php');
    }

    /** the server's history: user_accounts was created in an earlier batch than the one that is running now */
    private function anOldServer(): void
    {
        DB::table('migrations')->where('migration', self::FIRST)->update(['batch' => 1]);
        DB::table('migrations')->insert(['migration' => 'zein-switch-row-current-batch', 'batch' => (int) DB::table('migrations')->max('batch') + 1]);
    }

    private function rows(): array
    {
        return DB::table('app_features')->where('slug', 'account_switch')->get(['name', 'status'])->map(fn ($r) => [$r->name, (int) $r->status])->all();
    }

    public function test_a_server_without_the_row_gets_it_open_and_nothing_else_changes(): void
    {
        DB::table('app_features')->where('slug', 'account_switch')->delete();
        $this->anOldServer();
        Cache::forget('app_feature_status_account_switch');
        $others = DB::table('app_features')->orderBy('slug')->get(['slug', 'status', 'name'])->all();

        $this->migration()->up();

        $this->assertSame([['Account Switch Feature', 1]], $this->rows());
        $this->assertTrue(AppFeatureService::isEnable('account_switch'));
        $this->assertEquals($others, DB::table('app_features')->where('slug', '!=', 'account_switch')->orderBy('slug')->get(['slug', 'status', 'name'])->all());
        $payload = (new AppCheckFeatures(null, fn () => DB::table('app_features')->pluck('status', 'slug')->all()))->features();
        $this->assertTrue($payload['account_switch']['enabled'], 'app-check tells the app it is open');
    }

    public function test_the_run_that_creates_the_table_leaves_the_row_to_feature_install(): void
    {
        DB::table('app_features')->where('slug', 'account_switch')->delete();
        DB::table('migrations')->where('migration', self::FIRST)->update(['batch' => (int) DB::table('migrations')->max('batch')]);

        $this->migration()->up();

        $this->assertSame([], $this->rows(), 'a fresh install must find no row, so that it creates it CLOSED');
    }

    public function test_running_it_again_changes_nothing(): void
    {
        DB::table('app_features')->where('slug', 'account_switch')->delete();
        $this->anOldServer();

        $this->migration()->up();
        $this->migration()->up();

        $this->assertSame([['Account Switch Feature', 1]], $this->rows());
    }

    public function test_a_closed_row_stays_closed_and_keeps_its_name(): void
    {
        DB::table('app_features')->where('slug', 'account_switch')->delete();
        $this->anOldServer();
        DB::table('app_features')->insert(['name' => 'Owner chose this', 'slug' => 'account_switch', 'status' => 0, 'created_at' => now(), 'updated_at' => now()]);

        $this->migration()->up();

        $this->assertSame([['Owner chose this', 0]], $this->rows());
    }
}
