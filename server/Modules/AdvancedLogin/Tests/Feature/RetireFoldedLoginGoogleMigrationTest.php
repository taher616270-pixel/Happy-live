<?php

namespace Modules\AdvancedLogin\Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The upgrade that folds login_google into advanced_login runs with nothing but the database (no App\ class), and still forgets the
 * google_login_enabled cache slots a stale reader could hold.
 */
class RetireFoldedLoginGoogleMigrationTest extends TestCase
{
    use DatabaseTransactions;

    private const FILE = 'Modules/AdvancedLogin/Database/Migrations/2026_11_02_100000_retire_the_folded_login_google.php';

    private function migration(): object
    {
        return require base_path(self::FILE);
    }

    private function row(string $slug, ?int $status): void
    {
        DB::table('app_features')->where('slug', $slug)->delete();
        if ($status !== null) {
            DB::table('app_features')->insert(['name' => $slug, 'slug' => $slug, 'status' => $status, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function test_the_file_names_no_application_class(): void
    {
        $code = (string) file_get_contents(base_path(self::FILE));
        $this->assertDoesNotMatchRegularExpression('/\bApp\\\\|\bModules\\\\/', preg_replace('~/\*.*?\*/~s', '', $code));
    }

    public function test_a_database_with_the_old_closed_rows_closes_google_and_forgets_every_cache_slot(): void
    {
        DB::table('settings')->where('key', 'google_login_enabled')->delete();
        $this->row('login_google', 0);
        $this->row('advanced_login', 1);
        foreach (['google_login_enabled', 'settings.google_login_enabled', 'google_login_enabled:absent', 'settings.google_login_enabled:absent'] as $slot) {
            Cache::forever($slot, 'stale');
        }

        $this->migration()->up();

        $this->assertSame('0', (string) DB::table('settings')->where('key', 'google_login_enabled')->value('value'));
        $this->assertSame(0, DB::table('app_features')->where('slug', 'login_google')->count());
        $this->assertSame(1, (int) DB::table('app_features')->where('slug', 'advanced_login')->value('status'));
        foreach (['google_login_enabled', 'settings.google_login_enabled', 'google_login_enabled:absent', 'settings.google_login_enabled:absent'] as $slot) {
            $this->assertFalse(Cache::has($slot), $slot . ' is forgotten');
        }
    }

    public function test_an_open_old_row_opens_the_new_switch_and_writes_no_setting(): void
    {
        DB::table('settings')->where('key', 'google_login_enabled')->delete();
        $this->row('login_google', 1);
        $this->row('advanced_login', null);

        $this->migration()->up();

        $this->assertSame(1, (int) DB::table('app_features')->where('slug', 'advanced_login')->value('status'));
        $this->assertSame(0, DB::table('settings')->where('key', 'google_login_enabled')->count());
        $this->assertSame(0, DB::table('app_features')->where('slug', 'login_google')->count());
    }

    public function test_an_empty_database_changes_nothing_and_running_twice_is_the_same(): void
    {
        DB::table('settings')->where('key', 'google_login_enabled')->delete();
        $this->row('login_google', null);
        $this->row('advanced_login', null);

        $this->migration()->up();
        $this->migration()->up();

        $this->assertSame(0, DB::table('app_features')->whereIn('slug', ['login_google', 'advanced_login'])->count());
        $this->assertSame(0, DB::table('settings')->where('key', 'google_login_enabled')->count());
    }
}
