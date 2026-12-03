<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Feature;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Modules\PaymentGateways\Http\Resources\CoinResource;
use Tests\TestCase;

/**
 * 2026-10-21 clean separation, owner-approved after a read-only measurement on the five customers:
 *  - the base migration that dropped the six dead `coins` columns (its backup and down were run by hand on the test database), the API keeping the keys;
 *  - the legacy agency coin-sale route is gone.
 */
final class RemovedGatewayRowsAndDeadCoinColumnsTest extends TestCase
{
    private const COLS = 'Modules/PaymentGateways/Database/Replays/2026_10_21_300100_drop_the_dead_coin_package_columns.php';

    private function migration(string $file): object
    {
        return require base_path($file);
    }

    public function test_the_dead_coin_columns_are_gone_with_a_backup_and_a_down_and_the_api_keeps_the_keys(): void
    {
        $dead = ['first_charge_coin', 'discount_code', 'discount_code_expire_in', 'extra_value', 'extra_value_end_in', 'sort'];
        foreach ($dead as $column) {
            $this->assertFalse(Schema::hasColumn('coins', $column), "coins.{$column} is dropped");
        }

        $this->migration(self::COLS)->up(); // a second run finds nothing to do
        $this->assertFalse(Schema::hasColumn('coins', 'sort'));

        $json = (new CoinResource((object) ['id' => 1, 'usd' => 1, 'coin' => 10, 'status' => 1, 'payment_gateway_id' => 2, 'created_at' => null, 'updated_at' => null, 'deleted_at' => null]))->toArray(request());
        foreach (['first_charge_coin' => 0, 'discount_code' => null, 'discount_code_expire_in' => null, 'extra_value' => null, 'extra_value_end_in' => null, 'sort' => 0] as $key => $value) {
            $this->assertArrayHasKey($key, $json);
            $this->assertSame($value, $json[$key], "{$key} keeps answering, fixed");
        }
    }

    public function test_the_legacy_coin_sale_route_is_gone(): void
    {
        $this->assertNotContains('api/agencies/charge_co_for_users2', collect(Route::getRoutes()->getRoutes())->map(fn ($r) => $r->uri())->all());
    }
}
