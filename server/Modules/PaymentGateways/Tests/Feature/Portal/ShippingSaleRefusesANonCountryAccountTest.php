<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Feature\Portal;

use Modules\PaymentGateways\Entities\ShippingAgency;
use Modules\PaymentGateways\Services\ShippingAgencyCoinsEngine;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\AdminPositions\Tests\Support\OpensEntityStopSwitches;
use Tests\TestCase;

/**
 * Money (b4-3a review): sellToAgency takes any row object as the seller, so the signature does not prove the account is a country
 * account. A row of another type that carries a country_id (a bd, a region, a sub account) must not spend that country's wallet.
 */
final class ShippingSaleRefusesANonCountryAccountTest extends TestCase
{
    use DatabaseTransactions;
    use OpensEntityStopSwitches;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openEntityStopSwitches();
    }

    /** @return array{0: int, 1: int, 2: int} country, spender account, agency */
    private function world(string $spenderType): array
    {
        $country = DB::table('countries')->insertGetId(['name' => 'SFN-' . uniqid(), 'e_name' => 'SFN', 'status' => 1, 'coins' => 1000, 'created_at' => now(), 'updated_at' => now()]);
        $spender = DB::table('admin_users')->insertGetId([
            'email' => 'sfn-m-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'SFN M', 'type' => $spenderType, 'country_id' => $country,
            'di' => 0, 'is_frozen_wallet' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $agency = DB::table('agencies')->insertGetId(['name' => 'sfn-ag-' . uniqid(), 'type' => 2, 'status' => 1, 'is_frozen' => 0, 'coins' => 50, 'country_id' => $country, 'created_at' => now(), 'updated_at' => now()]);

        return [$country, $spender, $agency];
    }

    private function sell(int $spender, int $agency): bool
    {
        return app(ShippingAgencyCoinsEngine::class)->sellToAgency(
            DB::table('admin_users')->where('id', $spender)->first(),
            ShippingAgency::findOrFail($agency),
            300,
            'sfn-' . uniqid()
        );
    }

    /** @return array<string, array{0: string}> */
    public static function otherTypes(): array
    {
        return ['bd' => ['bd'], 'region' => ['region'], 'sub_country' => ['sub_country'], 'employee' => ['employee'], 'the removed position' => ['shipping_super_admin']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('otherTypes')]
    public function test_a_row_of_another_type_with_a_country_spends_nothing(string $type): void
    {
        [$country, $spender, $agency] = $this->world($type);
        $legs = DB::table('shipping_admin_transactions')->count();

        try {
            $this->sell($spender, $agency);
            $this->fail('a ' . $type . ' row sold from a country wallet');
        } catch (\RuntimeException) {
        }

        $this->assertSame(1000, (int) DB::table('countries')->where('id', $country)->value('coins'));
        $this->assertSame(50, (int) DB::table('agencies')->where('id', $agency)->value('coins'));
        $this->assertSame($legs, DB::table('shipping_admin_transactions')->count());
    }

    public function test_the_country_account_itself_still_sells(): void
    {
        [$country, $spender, $agency] = $this->world('country');

        $this->assertTrue($this->sell($spender, $agency));
        $this->assertSame(700, (int) DB::table('countries')->where('id', $country)->value('coins'));
        $this->assertSame(350, (int) DB::table('agencies')->where('id', $agency)->value('coins'));
    }
}
