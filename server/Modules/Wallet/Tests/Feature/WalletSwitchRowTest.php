<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests\Feature;

use App\Features\AppCheckFeatures;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Nwidart\Modules\Facades\Module;
use Tests\TestCase;

/**
 * An old server never ran feature:install, so it has no app_features row 'wallet'. No row already means open everywhere; the migration
 * makes the row exist, OPEN, so the panel can show and close it, and never touches a row that is there. While feature:install runs it
 * the module is still off, and the install must find no row so that it creates it CLOSED.
 */
final class WalletSwitchRowTest extends TestCase
{
    use DatabaseTransactions;

    private function migration(): object
    {
        return require base_path('Modules/Wallet/Database/Migrations/2026_10_20_100000_open_the_wallet_switch_row.php');
    }

    private function rows(): array
    {
        return DB::table('app_features')->where('slug', 'wallet')->get(['name', 'status'])->map(fn ($r) => [$r->name, (int) $r->status])->all();
    }

    public function test_a_server_with_the_module_on_and_no_row_gets_it_open_and_nothing_else_changes(): void
    {
        DB::table('app_features')->where('slug', 'wallet')->delete();
        $others = DB::table('app_features')->orderBy('slug')->get(['slug', 'status', 'name'])->all();
        $this->assertTrue(Module::isEnabled('Wallet'));

        $this->migration()->up();

        $this->assertSame([['Wallet Feature', 1]], $this->rows());
        $this->assertEquals($others, DB::table('app_features')->where('slug', '!=', 'wallet')->orderBy('slug')->get(['slug', 'status', 'name'])->all());
        $payload = (new AppCheckFeatures(null, fn () => DB::table('app_features')->pluck('status', 'slug')->all()))->features();
        $this->assertTrue($payload['wallet']['enabled'], 'app-check tells the app it is open');
    }

    public function test_the_install_run_with_the_module_still_off_leaves_the_row_to_feature_install(): void
    {
        DB::table('app_features')->where('slug', 'wallet')->delete();
        Module::shouldReceive('isEnabled')->with('Wallet')->andReturn(false);

        $this->migration()->up();

        $this->assertSame([], $this->rows(), 'a fresh install must find no row, so that it creates it CLOSED');
    }

    public function test_running_it_again_changes_nothing(): void
    {
        DB::table('app_features')->where('slug', 'wallet')->delete();

        $this->migration()->up();
        $this->migration()->up();

        $this->assertSame([['Wallet Feature', 1]], $this->rows());
    }

    public function test_a_closed_row_stays_closed_and_keeps_its_name(): void
    {
        DB::table('app_features')->where('slug', 'wallet')->delete();
        DB::table('app_features')->insert(['name' => 'Owner chose this', 'slug' => 'wallet', 'status' => 0, 'created_at' => now(), 'updated_at' => now()]);

        $this->migration()->up();

        $this->assertSame([['Owner chose this', 0]], $this->rows());
    }
}
