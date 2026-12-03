<?php

declare(strict_types=1);

namespace Modules\Gifts\Tests\Feature\Wallet;

use Modules\Events\Ports\EventRewardReports;
use Modules\Gifts\Entities\Gift;
use Modules\Gifts\Entities\GiftLog;
use Modules\Mall\Models\Pack;
use Modules\PaymentGateways\Entities\PaymentCoin;
use App\Models\User;
use Modules\PaymentGateways\Support\EloquentCoinPackageCatalog;
use Modules\Wallet\Services\Charges\ColorNamePacks;
use App\Support\UserPayload;
use Modules\Mall\Services\EloquentWornItems;
use Modules\PaymentGateways\Support\CoinPackageCatalog;
use Modules\PaymentGateways\Support\NullCoinPackageCatalog;
use Modules\Gifts\Support\GiftLedger\GiftLedger;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Wallet\Services\WalletService;
use Tests\TestCase;
use Modules\Gifts\Support\GiftLedger\LedgerNames;

/**
 * M1 (wave 6): the wallet/charge base asks the store (WornItems), the gifts ledger (GiftLedger, via DiamondReadService and
 * the statistics tabs), the events feature (EventRewardReports::userCoinReport) and the gateways (CoinPackageCatalog::titles)
 * through ports. What each real implementation answers equals what the base used to read itself; what the Null one answers is
 * "nothing", never an error.
 */
final class M1PortsFromBaseTest extends TestCase
{
    use DatabaseTransactions;

    // ---- WornItems / ColorNamePacks ------------------------------------

    private function pack(int $userId, int $type, int $used, int $expire): void
    {
        DB::table('packs')->insert([
            'user_id' => $userId, 'type' => $type, 'is_used' => $used, 'expire' => $expire,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_the_store_implementation_answers_what_the_prefetch_query_and_has_in_pack_answered(): void
    {
        [$worn, $off, $expired, $other, $nobody] = User::factory()->count(5)->create()->all();
        $this->pack($worn->id, 18, 1, 0);
        $this->pack($off->id, 18, 0, 0);
        $this->pack($expired->id, 18, 1, now()->subDay()->timestamp);
        $this->pack($other->id, 19, 1, 0);

        $items = new EloquentWornItems();
        $ids = [$worn->id, $off->id, $expired->id, $other->id, $nobody->id];

        $this->assertSame(
            [$worn->id => true, $off->id => false, $expired->id => false, $other->id => false, $nobody->id => false],
            $items->hasMany($ids, 18, true)
        );
        $this->assertSame(
            [$worn->id => true, $off->id => true, $expired->id => false, $other->id => false, $nobody->id => false],
            $items->hasMany($ids, 18, false),
            'not asking for is_used lets the switched-off pack count'
        );
        foreach ($ids as $id) {
            $this->assertSame(\Modules\Mall\Services\Packs\PackAccessService::hasInPack($id, 18, true), $items->flags([$id], 18, true, true)[$id], "has() of {$id}");
        }
        $this->assertSame([], $items->hasMany([], 18, true));
    }

    public function test_without_the_store_nobody_wears_anything(): void
    {
        UserPayload::flush();

        ColorNamePacks::prefetch([5, 6]);
        $this->assertFalse(ColorNamePacks::has(5));
        $this->assertFalse(ColorNamePacks::has(77), 'a user that was not prefetched is asked the same way and nobody wears anything');
    }

    public function test_color_name_packs_asks_the_store_once_for_a_page_and_falls_back_to_it_for_a_user_it_did_not_prefetch(): void
    {
        // the part answers only while its owner (the store) is on
        \App\Models\AppFeature::query()->updateOrCreate(['slug' => 'mall'], ['status' => 1, 'name' => 'mall']);
        \Illuminate\Support\Facades\Cache::forget('app_feature_status_mall');
        $asked = [];
        UserPayload::register('worn_item_flags', 'mall', function (array $ids, $resource, array $ctx) use (&$asked) {
            $asked[] = [$ids, $ctx['type'], $ctx['only_used']];

            return [3 => true, 9 => true] + array_fill_keys($ids, false);
        });

        ColorNamePacks::prefetch([3, 4, 3, null]);

        $this->assertSame([[[3, 4], 18, true]], $asked, 'one question for the whole page: distinct ids, the coloured name, only the ones in use');
        $this->assertFalse(ColorNamePacks::has(4));
        $this->assertCount(1, $asked, 'prefetched users cost nothing more');

        $this->assertTrue(ColorNamePacks::has(9));
        $this->assertSame([[9], 18, true], $asked[1]);
    }

    // ---- diamonds statistics tabs --------------------------------------


    // ---- event coins ----------------------------------------------------

    public function test_the_controller_asks_the_events_port_for_the_event_coins(): void
    {
        $spy = new class implements EventRewardReports {
            public array $asked = [];

            public function list(string $type, ?int $id, int $perPage, int $page): array
            {
                return ['items' => [], 'total' => 0];
            }

            public function reclaim(string $type, int $rewardId): bool
            {
                return false;
            }

            public function userCoinReport(int $userId, ?string $startDate, ?string $endDate): array
            {
                $this->asked[] = [$userId, $startDate, $endDate];

                return [['id' => $userId, 'type' => 'daily_prize', 'diamonds' => 7, 'operation_no' => 1, 'created_at' => 'x']];
            }
        };
        $this->app->instance(EventRewardReports::class, $spy);
        $user = User::factory()->create();
        $this->actingAs($user, 'sanctum');
        request()->merge(['start_date' => '2026-03-01', 'end_date' => '2026-03-31']);

        $response = app(\Modules\Wallet\Http\Controllers\Api\CoinReportController::class)->eventCoins();

        $this->assertSame([[$user->id, '2026-03-01', '2026-03-31']], $spy->asked);
        $this->assertStringContainsString('"diamonds":7', $response->getContent());
    }

    public function test_event_coins_with_array_dates_asks_for_no_window_instead_of_failing(): void
    {
        $asked = [];
        $spy = new class($asked) implements EventRewardReports {
            public function __construct(public array &$asked) {}

            public function list(string $type, ?int $id, int $perPage, int $page): array
            {
                return ['items' => [], 'total' => 0];
            }

            public function reclaim(string $type, int $rewardId): bool
            {
                return false;
            }

            public function userCoinReport(int $userId, ?string $startDate, ?string $endDate): array
            {
                $this->asked[] = [$startDate, $endDate];

                return [];
            }
        };
        $this->app->instance(EventRewardReports::class, $spy);
        $this->actingAs(User::factory()->create(), 'sanctum');
        request()->merge(['start_date' => ['a'], 'end_date' => ['b']]);

        $response = app(\Modules\Wallet\Http\Controllers\Api\CoinReportController::class)->eventCoins();

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame([[null, null]], $asked);
    }

    // ---- gateway titles -------------------------------------------------

    public function test_the_catalog_titles_are_the_recharge_report_pluck_and_the_null_one_has_none(): void
    {
        $this->assertSame(PaymentCoin::orderBy('type')->pluck('title', 'type')->toArray(), (new EloquentCoinPackageCatalog())->titles());
        $this->assertSame([], (new NullCoinPackageCatalog())->titles());
        $this->assertInstanceOf(CoinPackageCatalog::class, app(CoinPackageCatalog::class));
    }
}
