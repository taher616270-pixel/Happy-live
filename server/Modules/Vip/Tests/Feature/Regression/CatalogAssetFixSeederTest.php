<?php

namespace Modules\Vip\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Five catalog rows 404 on the demo itself (meow-demo.utdsoftware.com/storage/
 * <path>), so this is an old data bug shipped to every install, not a
 * per-customer gap. See the *AssetFixSeeder docblocks of the features (Gifts, Levels) for the per-row
 * evidence; this test proves the fix and its idempotency against real rows
 * instead of trusting the queries by inspection alone.
 */
class CatalogAssetFixSeederTest extends RegressionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach ([\Modules\Gifts\Database\Seeders\GiftCatalogAssetFixSeeder::class, \Modules\Levels\Database\Seeders\LevelTierAssetFixSeeder::class] as $seeder) {
            if (! class_exists($seeder)) {
                $this->markTestSkipped("needs $seeder: this test belongs to the features that own those seeders (Gifts, Levels).");
            }
        }
        foreach (['gifts', 'level_tiers', 'configs', 'payment_coins', 'settings'] as $t) {
            if (! Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing in the test DB.");
            }
        }
    }

    public function test_clears_the_1png_placeholder_from_gifts_and_vips(): void
    {
        $giftId = DB::table('gifts')->insertGetId([
            'name' => 'qa-fixture', 'e_name' => 'qa-fixture', 'img' => '1.png',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $vipId = DB::table('level_tiers')->insertGetId([
            'type' => 4, 'level' => 999, 'img' => '1.png',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        // A real upload never collides with the literal placeholder string —
        // must survive untouched.
        $untouchedGiftId = DB::table('gifts')->insertGetId([
            'name' => 'qa-fixture-real', 'e_name' => 'qa-fixture-real', 'img' => 'files/img_real_upload.png',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        (new AllAssetFixSeeders)->run();

        $this->assertSame('', DB::table('gifts')->where('id', $giftId)->value('img'));
        $this->assertSame('', DB::table('level_tiers')->where('id', $vipId)->value('img'));
        $this->assertSame(
            'files/img_real_upload.png',
            DB::table('gifts')->where('id', $untouchedGiftId)->value('img'),
            'a real uploaded filename must never be touched by the 1.png backfill.'
        );
    }

    public function test_deletes_the_dead_paymob_gateway_and_its_settings(): void
    {
        $coinId = DB::table('payment_coins')->insertGetId([
            'title' => 'qa-fixture-paymob', 'photo' => 'images/paymob.png',
            'status' => 1, 'type' => 'paymob', 'package_type' => 'user',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('settings')->insert([
            'key' => 'qa_fixture_paymob_key', 'item_id' => $coinId, 'type' => 'payment',
            'value' => 'secret', 'created_at' => now(), 'updated_at' => now(),
        ]);

        // the paymob clean-up is no seeder any more: the PaymentGateways migration removes the retired gateway rows (with a backup)
        $migration = base_path('Modules/PaymentGateways/Database/Migrations/2026_11_03_100000_remove_the_retired_payment_gateways.php');
        if (! is_file($migration)) {
            $this->markTestSkipped('needs the PaymentGateways migration that removes the retired gateways.');
        }
        (require $migration)->up();

        $this->assertSame(0, DB::table('payment_coins')->where('id', $coinId)->count());
        $this->assertSame(0, DB::table('settings')->where('item_id', $coinId)->count());
    }

    public function test_is_a_no_op_when_run_twice(): void
    {
        DB::table('gifts')->insert([
            'name' => 'qa-fixture', 'e_name' => 'qa-fixture', 'img' => '1.png',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $seeder = new AllAssetFixSeeders;
        $seeder->run();
        $seeder->run();

        $this->assertSame(0, DB::table('gifts')->where('img', '1.png')->count());
    }
}

/** the feature seeders that clear the catalog rows pointing at a file that never existed, run together */
final class AllAssetFixSeeders extends Seeder
{
    public function run(): void
    {
        foreach ([
            \Modules\Gifts\Database\Seeders\GiftCatalogAssetFixSeeder::class,
            \Modules\Levels\Database\Seeders\LevelTierAssetFixSeeder::class,
        ] as $class) {
            (new $class)->run();
        }
    }
}
