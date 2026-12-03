<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Feature\Ledger;

use Modules\PaymentGateways\Entities\ShippingAdminTransaction;
use Modules\PaymentGateways\Services\ShippingCoinMovements;
use Modules\Wallet\Services\Charges\CoinMovementQuery;
use Modules\Wallet\Services\Charges\CoinMovementScope;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * M1 (wave 6): the shipping ledger leg of the coin-movement feed is a registered CoinMovementSource now. Its predicate is the
 * one CoinMovementQuery used to carry; pinned here on its own: the OUT leg only, the sender / country territory rules, the type and
 * date filters, the per-source cap, and the empty-territory guard (a scope with no admin and no country must reach NO row, not all).
 */
final class M1ShippingCoinMovementsTest extends TestCase
{
    use DatabaseTransactions;

    private int $seq = 0;

    private function leg(string $type, int $sender, int $country, string $at = '2026-03-10 10:00:00', int $coins = 100): int
    {
        $out = in_array($type, [ShippingAdminTransaction::SALE_OUT, ShippingAdminTransaction::FUND_OUT, ShippingAdminTransaction::CHARGE_OUT], true);

        return (int) DB::table('shipping_admin_transactions')->insertGetId([
            'operation_key' => 'm1-' . uniqid('', true) . '-' . (++$this->seq), 'type' => $type,
            'operation' => str_contains($type, 'sale') ? 'sale' : (str_contains($type, 'fund') ? 'fund' : 'charge'),
            'sender_type' => 'country', 'sender_id' => $sender, 'receiver_type' => 'shipping_super_admin', 'receiver_id' => 777,
            'coins' => $out ? -$coins : $coins, 'before_amount' => 0, 'after_amount' => 0, 'country_id' => $country,
            'created_at' => $at, 'updated_at' => $at,
        ]);
    }

    private function ids($rows): array
    {
        return $rows->map(fn ($m) => $m->sourceId)->sort()->values()->all();
    }

    public function test_the_sender_rule_and_the_out_leg_only(): void
    {
        $mine = $this->leg(ShippingAdminTransaction::FUND_OUT, 9001, 5);
        $this->leg(ShippingAdminTransaction::FUND_IN, 9001, 5);
        $this->leg(ShippingAdminTransaction::FUND_OUT, 9002, 5);

        $rows = (new ShippingCoinMovements())->fetch(new CoinMovementScope([9001]), []);

        $this->assertSame([$mine], $this->ids($rows), 'the twin IN leg and another sender are not in the feed');
        $this->assertSame('country_to_shipping_admin', $rows[0]->type);
        $this->assertSame(100, $rows[0]->amount);
    }

    public function test_the_country_rule_takes_charge_out_only(): void
    {
        $charge = $this->leg(ShippingAdminTransaction::CHARGE_OUT, 9100, 31);
        $this->leg(ShippingAdminTransaction::FUND_OUT, 9100, 31);
        $this->leg(ShippingAdminTransaction::CHARGE_OUT, 9100, 32);

        $rows = (new ShippingCoinMovements())->fetch(new CoinMovementScope([], [31]), []);

        $this->assertSame([$charge], $this->ids($rows), "FUND_OUT's country_id is the receiver's, never a territory key");
        $this->assertSame('shipping_admin_to_agency', $rows[0]->type);
    }

    public function test_a_scope_with_no_admin_and_no_country_reaches_no_row_even_when_rows_exist(): void
    {
        $this->leg(ShippingAdminTransaction::FUND_OUT, 9200, 41);
        $this->leg(ShippingAdminTransaction::CHARGE_OUT, 9200, 41);
        $source = new ShippingCoinMovements();

        $this->assertCount(0, $source->fetch(new CoinMovementScope([], [], [7]), []), 'a region-entity-only scope');
        $this->assertCount(0, $source->fetch(new CoinMovementScope([], [], [], [7]), []), 'a country-entity-only scope');
        $this->assertCount(0, $source->fetch(new CoinMovementScope(), []));
    }

    public function test_the_type_filter_and_the_date_window(): void
    {
        $fund = $this->leg(ShippingAdminTransaction::FUND_OUT, 9300, 51, '2026-03-05 10:00:00');
        $charge = $this->leg(ShippingAdminTransaction::CHARGE_OUT, 9300, 51, '2026-03-20 10:00:00');
        $source = new ShippingCoinMovements();
        $scope = new CoinMovementScope([9300]);

        $this->assertSame([$fund], $this->ids($source->fetch($scope, ['type' => 'country_to_shipping_admin'])));
        $this->assertSame([$charge], $this->ids($source->fetch($scope, ['type' => 'shipping_admin_to_agency'])));
        $this->assertSame([], $this->ids($source->fetch($scope, ['type' => 'nothing_like_it'])));

        $this->assertSame([$charge], $this->ids($source->fetch($scope, ['from' => '2026-03-10'])));
        $this->assertSame([$fund], $this->ids($source->fetch($scope, ['to' => '2026-03-10'])));
        $this->assertSame([$fund, $charge], $this->ids($source->fetch($scope, ['from' => '2026-03-05', 'to' => '2026-03-20'])), 'both day edges are inside');
    }

    public function test_one_source_is_capped_and_keeps_the_newest_rows(): void
    {
        $rows = [];
        for ($i = 0; $i < CoinMovementQuery::MAX_ROWS_PER_SOURCE + 2; $i++) {
            $rows[] = [
                'operation_key' => 'm1cap-' . uniqid('', true) . "-{$i}", 'type' => ShippingAdminTransaction::FUND_OUT, 'operation' => 'fund',
                'sender_type' => 'country', 'sender_id' => 9400, 'receiver_type' => 'shipping_super_admin', 'receiver_id' => 777,
                'coins' => -1, 'before_amount' => 0, 'after_amount' => 0, 'country_id' => 61,
                'created_at' => '2026-03-10 10:00:00', 'updated_at' => '2026-03-10 10:00:00',
            ];
        }
        foreach (array_chunk($rows, 1000) as $chunk) {
            DB::table('shipping_admin_transactions')->insert($chunk);
        }
        $all = DB::table('shipping_admin_transactions')->where('sender_id', 9400)->orderByDesc('id')->pluck('id')->all();

        $got = (new ShippingCoinMovements())->fetch(new CoinMovementScope([9400]), []);

        $this->assertCount(CoinMovementQuery::MAX_ROWS_PER_SOURCE, $got);
        $this->assertSame(array_slice($all, 0, CoinMovementQuery::MAX_ROWS_PER_SOURCE), $got->map(fn ($m) => $m->sourceId)->all());
    }

    public function test_a_sale_is_listed_by_its_seller_and_by_its_country_with_its_own_type(): void
    {
        $sale = $this->leg(ShippingAdminTransaction::SALE_OUT, 9500, 71);
        $this->leg(ShippingAdminTransaction::SALE_IN, 9500, 71);
        $this->leg(ShippingAdminTransaction::SALE_OUT, 9501, 72);
        $source = new ShippingCoinMovements();

        $bySeller = $source->fetch(new CoinMovementScope([9500]), []);
        $byCountry = $source->fetch(new CoinMovementScope([], [71]), []);

        $this->assertSame([$sale], $this->ids($bySeller), 'the twin IN leg and another seller are not in the feed');
        $this->assertSame([$sale], $this->ids($byCountry), "a region sees the sales of its countries: SALE_OUT's country_id is the real country");
        $this->assertSame('country_to_shipping_agency', $bySeller[0]->type);
        $this->assertSame([$sale], $this->ids($source->fetch(new CoinMovementScope([9500]), ['type' => 'country_to_shipping_agency'])));
    }

    /** the cancelled position's rows stay in the table (clients may hold real history on them): all four old leg types still become a movement, no model is needed */
    public function test_the_rows_of_the_cancelled_position_still_render_as_movements(): void
    {
        $fund = $this->leg(ShippingAdminTransaction::FUND_OUT, 9600, 81);
        $charge = $this->leg(ShippingAdminTransaction::CHARGE_OUT, 9600, 81);
        DB::table('shipping_admin_transactions')->whereIn('id', [$fund, $charge])->update(['sender_type' => 'shipping_super_admin', 'receiver_type' => 'shipping_super_admin']);

        $rows = (new ShippingCoinMovements())->fetch(new CoinMovementScope([9600]), []);

        $this->assertSame([$fund, $charge], $this->ids($rows));
        $byId = $rows->keyBy('sourceId');
        $this->assertSame('country_to_shipping_admin', $byId[$fund]->type);
        $this->assertSame('shipping_admin_to_agency', $byId[$charge]->type);
        $this->assertSame('shipping_super_admin #777', $byId[$fund]->toLabel);
        $this->assertFalse(class_exists('Modules\PaymentGateways\Entities\ShippingSuperAdmin'), 'the entity is gone: the history must not need it');
    }
}
