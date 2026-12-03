<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Feature\Payment;

use App\Admin\Controllers\SettingController;
use Modules\Wallet\Http\Controllers\Api\CoinReportController;
use Modules\PaymentGateways\Entities\PaymentCoin;
use Modules\PaymentGateways\Support\EloquentCoinPackageCatalog;
use Modules\PaymentGateways\Support\CoinPackageCatalog;
use Modules\PaymentGateways\Support\NullCoinPackageCatalog;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Collection;
use Tests\TestCase;

/**
 * PORT-P10: the base lists and switches gateways through CoinPackageCatalog. The real one reads payment_coins exactly as
 * the three call sites did; the Null one is a base without the charging feature.
 */
final class CoinPackageCatalogTest extends TestCase
{
    use DatabaseTransactions;

    private function coin(string $type, int $status, string $package = 'user'): PaymentCoin
    {
        return PaymentCoin::create(['type' => $type, 'package_type' => $package, 'title' => 'p10-' . $type . '-' . uniqid(), 'status' => $status]);
    }

    public function test_the_charging_feature_binds_the_real_catalog_and_a_bare_base_gets_the_null_one(): void
    {
        $this->assertInstanceOf(EloquentCoinPackageCatalog::class, app(CoinPackageCatalog::class));

        $this->app->bind(CoinPackageCatalog::class, NullCoinPackageCatalog::class);
        $null = app(CoinPackageCatalog::class);
        $this->assertSame([], $null->types());
        $this->assertCount(0, $null->gatewayRows());
        $this->assertNull($null->typeOf(1));
        $null->setStatus(1, 1);
    }

    public function test_types_are_sorted_with_repeats_like_the_old_pluck(): void
    {
        $this->coin('zz_p10', 1, 'user');
        $this->coin('zz_p10', 1, 'shipping');
        $this->coin('aa_p10', 0);

        $types = (new EloquentCoinPackageCatalog())->types();

        $this->assertSame(PaymentCoin::orderBy('type')->pluck('type')->toArray(), $types);
        $this->assertSame(2, count(array_keys($types, 'zz_p10', true)));
        $this->assertLessThan(array_search('zz_p10', $types, true), array_search('aa_p10', $types, true));
    }

    public function test_gateway_rows_are_one_per_type_open_first_with_settings_loaded(): void
    {
        $open = $this->coin('p10_open', 1);
        $first = $this->coin('p10_closed', 0);
        $this->coin('p10_closed', 1, 'shipping');

        $rows = (new EloquentCoinPackageCatalog())->gatewayRows();

        $this->assertInstanceOf(Collection::class, $rows);
        $this->assertSame(1, $rows->where('type', 'p10_closed')->count(), 'a type appears once');
        $this->assertSame($first->id, $rows->firstWhere('type', 'p10_closed')->id, 'the first row of the type');
        $this->assertTrue($rows->firstWhere('type', 'p10_closed')->relationLoaded('settings'));
        $ids = $rows->pluck('id')->all();
        $this->assertLessThan(array_search($first->id, $ids, true), array_search($open->id, $ids, true), 'open before closed');
    }

    public function test_type_of_and_set_status_follow_the_row_and_leave_a_missing_one_alone(): void
    {
        $catalog = new EloquentCoinPackageCatalog();
        $coin = $this->coin('p10_switch', 0);
        \Modules\PaymentGateways\Entities\Coin::create(['usd' => 1, 'coin' => 1000, 'status' => 1, 'payment_gateway_id' => $coin->id]); // a gateway opens only with an open package

        $this->assertSame('p10_switch', $catalog->typeOf($coin->id));
        $this->assertNull($catalog->typeOf(999999999));

        $catalog->setStatus($coin->id, '1');
        $this->assertSame(1, (int) $coin->fresh()->status);

        $catalog->setStatus(999999999, 1);
        $this->assertSame(1, (int) $coin->fresh()->status);
    }

    public function test_the_three_base_call_sites_ask_the_catalog(): void
    {
        $spy = new class implements CoinPackageCatalog {
            public array $calls = [];

            public function types(): array
            {
                $this->calls[] = 'types';

                return ['p10_spy'];
            }

            public function titles(): array
            {
                $this->calls[] = 'titles';

                return [];
            }

            public function gatewayRows(): Collection
            {
                $this->calls[] = 'rows';

                return collect();
            }

            public function typeOf(int|string $id): ?string
            {
                $this->calls[] = 'typeOf';

                return null;
            }

            public function setStatus(int|string $id, mixed $status): void
            {
                $this->calls[] = 'setStatus';
            }
        };
        $this->app->instance(CoinPackageCatalog::class, $spy);

        $user = \App\Models\User::factory()->create();
        $this->actingAs($user, 'sanctum');
        app()->make(CoinReportController::class)->rechargeCoins();
        $this->assertSame(['types', 'titles'], $spy->calls, 'the recharge report reads the types and the titles from the catalog');
    }
}
