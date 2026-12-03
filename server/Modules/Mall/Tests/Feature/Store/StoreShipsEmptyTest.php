<?php

namespace Modules\Mall\Tests\Feature\Store;

use App\Http\Middleware\CheckLatestToken;
use App\Http\Middleware\UpdateLastSeen;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * Owner 2026-11-05: the store comes EMPTY, the admin adds the products from the panel; the feature arrives clean. Nothing the feature ships
 * (a seeder, a data file, a migration, a replay) writes a row of `wares`, and a store with no products answers the app with an empty list.
 */
class StoreShipsEmptyTest extends RegressionTestCase
{
    use \Modules\Mall\Tests\Support\OpensTheWallet;

    /** what writes a row of wares, in any of the shapes the code has used */
    private const WRITES_A_PRODUCT = [
        '/table\(\s*[\'"]wares[\'"]\s*\)\s*->\s*(insert|insertGetId|insertOrIgnore|updateOrInsert|upsert)\b/i',
        '/\bWare::\s*(create|insert|insertOrIgnore|firstOrCreate|updateOrCreate|upsert|forceCreate)\b/',
        '/INSERT\s+(IGNORE\s+)?INTO\s+[`"]?wares\b/i',
        '/REPLACE\s+INTO\s+[`"]?wares\b/i',
    ];

    private function shipped(): array
    {
        $files = [];
        $root = module_path('Mall', 'Database');
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)) as $file) {
            $files[] = $file->getPathname();
        }

        return $files;
    }

    public function test_the_feature_ships_no_seeder_and_no_catalogue_data_file(): void
    {
        foreach ($this->shipped() as $path) {
            $this->assertStringNotContainsString('Seeders', str_replace('\\', '/', $path), 'a seeder ships with the store: ' . $path);
            $this->assertStringNotContainsString('store_wares', $path, 'a catalogue data file ships with the store: ' . $path);
        }
        $manifest = (string) file_get_contents(module_path('Mall', 'feature.json'));
        $this->assertStringNotContainsString('Seeder', $manifest, 'the manifest names a seeder');
        $this->assertStringNotContainsString('store_wares', (string) file_get_contents(module_path('Mall', 'legacy_names.php')));
    }

    public function test_no_migration_replay_or_seeder_of_the_feature_writes_a_product(): void
    {
        $this->assertNotEmpty($this->shipped(), 'the scan found nothing: it is blind');
        foreach ($this->shipped() as $path) {
            if (! str_ends_with($path, '.php')) {
                continue;
            }
            $code = (string) file_get_contents($path);
            foreach (self::WRITES_A_PRODUCT as $pattern) {
                $this->assertSame(0, preg_match($pattern, $code), basename($path) . ' writes a row of wares (' . $pattern . '): the store ships empty');
            }
        }
    }

    public function test_a_store_with_no_product_answers_an_empty_list_with_200(): void
    {
        $this->openTheWallet();
        $this->withoutMiddleware([CheckLatestToken::class, UpdateLastSeen::class]);
        DB::table('app_features')->updateOrInsert(['slug' => 'mall'], ['status' => 1]);
        \App\Support\FeatureSwitch::flush();
        DB::table('wares')->delete();   // inside the test's transaction
        Sanctum::actingAs($this->makeUser());

        foreach ([4, 5, 6, 7, 12, 28] as $type) {
            $this->getJson('/api/mall/wares?type=' . $type)->assertOk()->assertJsonPath('data', []);
        }
    }
}
