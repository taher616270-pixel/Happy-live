<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Tests\Feature\Regression;

use App\Admin\Support\DashboardCardScope;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\AdminPositions\Support\Area\AreaBoards;
use Modules\AdminPositions\Support\Area\AreaFigures;
use Modules\AgencyApp\Entities\Agency;
use Modules\AgencyApp\Services\AgencyDashboardCards;
use Tests\TestCase;

/**
 * Hesham's regions spec (1112, section 1), owner 2026-11-05 «الدولة والمنطقة ما يشوفوش» (#334): the agencies feature shows a region, a
 * country or a BD portal no money of the app - no dollars the hosts and the agencies earned, no agency wallet, no coins the recharge
 * agencies moved. The platform admin keeps all of it (the controls).
 */
final class PortalsShowNoAgencyMoneyTest extends TestCase
{
    use DatabaseTransactions;

    private const MONEY_KEY = '/usd|dollar|balance|salary|earning|wallet|profit|cut/i';

    private int $country;

    protected function setUp(): void
    {
        parent::setUp();
        $this->country = (int) DB::table('countries')->insertGetId(['name' => 'QA-PNAM-' . uniqid(), 'e_name' => 'QA-PNAM-EN-' . uniqid(), 'status' => '1', 'created_at' => now(), 'updated_at' => now()]);
        $agency = new Agency();
        $agency->forceFill(['name' => 'QA-PNAM', 'country_id' => $this->country, 'type' => 1, 'coins' => 5000])->saveQuietly();
        DB::table('agency_target_earnings')->insert(['agency_id' => $agency->id, 'earning_usd' => '55.5000', 'cut_amount' => '0', 'month' => (int) now()->month, 'year' => (int) now()->year, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function stats(string $portal): array
    {
        $scope = new DashboardCardScope(fn ($q, ?string $c = null) => $q->where($c ?? 'country_id', $this->country), $portal);

        return AgencyDashboardCards::getStats(Request::create('/x'), $scope)->getData(true);
    }

    /** RED on agencies 1.7.3: the portals' agency card answered agency_target_earnings, user_target_earnings and avgAgencyWallet */
    public function test_the_agencies_card_of_a_portal_answers_no_money_key(): void
    {
        foreach (['country', 'region', 'bd'] as $portal) {
            $keys = array_keys($this->stats($portal));
            $this->assertContains('agencyCount', $keys, "the {$portal} card still counts");
            foreach ($keys as $key) {
                $this->assertDoesNotMatchRegularExpression(self::MONEY_KEY, $key, "the {$portal} portal's agency card answers {$key}");
            }
        }

        $admin = $this->stats('admin');
        $this->assertSame(56.0, (float) $admin['agency_target_earnings'], 'the control: the platform admin keeps the agencies\' dollars');
        $this->assertArrayHasKey('avgAgencyWallet', $admin);
    }

    /** RED on agencies 1.7.3: the card's view drew the money cards on every portal */
    public function test_the_agencies_card_of_a_portal_draws_no_money_card(): void
    {
        $portal = view('agencyapp::dashboard.agency_stats', ['statsBase' => 'country'])->render();
        $admin = view('agencyapp::dashboard.agency_stats', ['statsBase' => 'admin'])->render();

        foreach (['agency_target_earnings', 'user_target_earnings', 'avgAgencyWallet'] as $key) {
            $this->assertStringNotContainsString('data-stat="' . $key . '"', $portal, "the country portal draws {$key}");
            $this->assertStringContainsString('data-stat="' . $key . '"', $admin, "the control: the admin draws {$key}");
        }
        $this->assertStringContainsString('data-stat="agencyCount"', $portal);
    }

    /** RED on agencies 1.7.3: earnings_usd (the dollars of a country's hosts) and topChargeAgencies (coins by recharge agency) were registered */
    public function test_the_country_pages_get_no_money_figure_and_no_money_board(): void
    {
        $this->assertFalse(AreaFigures::has('earnings_usd'), 'the dollars the hosts of a country earned');
        $this->assertFalse(AreaBoards::has('topChargeAgencies'), 'the recharge agencies ranked by the coins they moved');
        $this->assertTrue(AreaFigures::has('agencies'), 'the control: the agencies count');
        $this->assertTrue(AreaBoards::has('topAgencies'), 'the control: the agencies by members');
    }

    /** S1 (caf812af67): a dashboard tab or card that names no portal is the admin's only - the agencies' are drawn on the admin's, the country's and the region's */
    public function test_the_agencies_tab_and_cards_name_the_admin_the_country_and_the_region(): void
    {
        $entries = ['tab:agencies' => \App\Admin\Support\PanelSlots::get('dashboard.tab', 'agencies')];
        foreach (['agencyTarget', 'comparisonAgencyTarget', 'getStats'] as $card) {
            $entries['card:' . $card] = \App\Admin\Support\PanelSlots::get('dashboard.card', $card);
        }
        foreach ($entries as $name => $entry) {
            $this->assertNotNull($entry, "{$name} is registered");
            $this->assertEqualsCanonicalizing(['admin', 'country', 'region'], $entry['portals'] ?? [], "{$name} names its dashboards");
        }
    }
}
