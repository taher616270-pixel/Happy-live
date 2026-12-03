<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests\Feature;

use App\Admin\Controllers\Concerns\CachesDashboardEndpoints;
use App\Admin\Support\PanelSlots;
use App\Models\User;
use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The money cards of the dashboards (GET dashboard/finance/cards) are the wallet's: registered from its provider through the
 * 'dashboard.card' slot. With the wallet absent the base draws none, answers 404 and reads no money table (BaseOnlyServesItsAppTest).
 */
final class FinanceCardsSlotTest extends TestCase
{
    use \Modules\Wallet\Tests\Support\NeedsOtherFeatures;

    use DatabaseTransactions;

    /** @var array<string,mixed> */
    private array $saved = [];

    protected function setUp(): void
    {
        parent::setUp();
        foreach ([PanelSlots::class, FeatureCalls::class] as $class) {
            $property = new \ReflectionProperty($class, $class === PanelSlots::class ? 'slots' : 'calls');
            $property->setAccessible(true);
            $this->saved[$class] = [$property, $property->getValue()];
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->saved as [$property, $value]) {
            $property->setValue(null, $value);
        }
        parent::tearDown();
    }

    private function host(string $portal = 'admin'): object
    {
        return new class($portal) extends Controller {
            use CachesDashboardEndpoints;

            public function __construct(private string $portal)
            {
            }

            protected function dashboardPortal(): string
            {
                return $this->portal;
            }

            protected function dashboardScopeBase(): array
            {
                return [[]];
            }

            protected function constrainAreaScope($query, ?string $column = null)
            {
                return $query->where($column ?? 'country_id', 7);
            }
        };
    }

    /** what the payment gateways feature registers from its provider (FeatureCalls payments.*), over its real answer class */
    private function payments(): void
    {
        FeatureCalls::register('payments.purchased_coins_total', 'qa', fn ($from, $to, $users = null) => \Modules\PaymentGateways\Support\PurchasesAnswer::totalCoins($from, $to, $users));
        FeatureCalls::register('payments.recent_purchases', 'qa', fn ($users = null, $limit = 6) => \Modules\PaymentGateways\Support\PurchasesAnswer::recent($users, $limit));
    }

    /** the platform owner's dashboard with ONE country picked in the filter: the figures narrow to it (a region, a country or a BD portal never reaches the cards at all) */
    private function adminLookingAtCountry7(): void
    {
        $scope = \Mockery::mock(\App\Contracts\AdminRecordScope::class)->shouldIgnoreMissing();
        $scope->shouldReceive('filteredScopedIds')->andReturn([7]);
        $this->app->instance(\App\Contracts\AdminRecordScope::class, $scope);
    }

    private function seedMoney(): int
    {
        $in = User::factory()->create(['country_id' => 7])->id;
        $out = User::factory()->create(['country_id' => 8])->id;
        $now = now();
        foreach ([[$in, 5], [$out, 100]] as [$uid, $usd]) {
            DB::table('charges')->insert(['charger_id' => 1, 'charger_type' => 'x', 'user_id' => $uid, 'user_type' => 'x', 'usd' => $usd, 'created_at' => $now, 'updated_at' => $now]);
            DB::table('coin_logs')->insert(['user_id' => $uid, 'user_type' => User::class, 'obtained_coins' => $usd * 10, 'status' => 1, 'created_at' => $now, 'updated_at' => $now]);
        }

        return $in;
    }

    public function test_the_wallet_registers_the_card_and_it_adds_the_scoped_charges_and_purchases(): void
    {
        $this->needs(['users.country_id', 'admin_users.country_id']);
        if (! \Illuminate\Support\Facades\Schema::hasTable('coin_logs')) {
            $this->markTestSkipped('coin_logs is the payment gateways table: this check runs where that feature is installed');
        }
        $this->assertSame('dashboard/finance/cards', PanelSlots::get('dashboard.card', 'financeCards')['uri'] ?? null);
        $this->seedMoney();
        FeatureCalls::flush();
        $this->payments();

        $whole = $this->host('admin')->callAction('financeCards', [Request::create('/admin/dashboard/finance/cards')])->getData(true);
        $this->assertEquals(105, $whole['pending_balance'], 'the owner with no country picked sees every charge (the narrowing below comes from the pick, not from the host)');
        \Illuminate\Support\Facades\Cache::flush(); // the card answers from a cache for a minute: the second ask must be a real one
        $this->adminLookingAtCountry7();
        $answer = $this->host('admin')->callAction('financeCards', [Request::create('/admin/dashboard/finance/cards')])->getData(true);

        $this->assertEquals(5, $answer['pending_balance'], 'charges of the picked country only');
        $this->assertEquals(50, $answer['available_balance'], 'coin purchases of the picked country only');
        $this->assertEquals(0, $answer['total_balance'], 'no targets without the agencies feature');
        $this->assertArrayNotHasKey('today_balance', $answer, 'the gifts card belongs to the gifts feature');
    }

    public function test_the_targets_come_from_agencies_and_a_feature_card_with_compute_rides_the_same_answer(): void
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('coin_logs')) {
            $this->markTestSkipped('coin_logs is the payment gateways table: this check runs where that feature is installed');
        }
        FeatureCalls::flush();
        $seen = null;
        FeatureCalls::register('earnings.target_totals', 'qa', fn () => ['pending' => 1, 'agency' => 2, 'user' => 3]);
        PanelSlots::register('finance.stat', 'qa_today', 'qa', [
            'label' => 'Gifts today', 'uri' => 'dashboard/finance/cards', 'key' => 'qa_today',
            'compute' => function (Request $request, \App\Admin\Support\DashboardCardScope $scope) use (&$seen) {
                $seen = $scope->portal();

                return 12.5;
            },
        ]);
        PanelSlots::register('finance.stat', 'hidden', 'qa', ['label' => 'x', 'uri' => 'u', 'compute' => fn () => 99, 'visible' => fn () => false]);

        $admin = $this->host('admin')->callAction('financeCards', [Request::create('/')])->getData(true);

        $this->assertEquals(6, $admin['total_balance']);
        $this->assertEquals(12.5, $admin['qa_today']);
        $this->assertSame('admin', $seen, 'the compute closure is handed the dashboard scope');
        $this->assertArrayNotHasKey('hidden', $admin, 'an invisible card is not computed');
    }

    public function test_without_the_payment_gateways_the_cards_show_no_purchases_and_the_wallet_reads_no_coin_logs_table(): void
    {
        $this->seedMoneyRows();
        FeatureCalls::flush();
        $queries = [];
        DB::listen(function ($q) use (&$queries) {
            $queries[] = $q->sql;
        });

        $cards = $this->host('admin')->callAction('financeCards', [Request::create('/')])->getData(true);
        $tables = $this->host('admin')->callAction('financeTables', [Request::create('/')])->getData(true);

        $this->assertEquals(0, $cards['available_balance'], 'nobody answers payments.purchased_coins_total');
        $this->assertSame([], $tables['payments'], 'nobody answers payments.recent_purchases');
        $this->assertSame([], array_values(array_filter($queries, fn ($sql) => str_contains($sql, 'coin_logs'))), 'the wallet reads no coin_logs row itself');
    }

    public function test_the_purchases_are_what_the_payment_gateways_answer_with_the_scope_handed_over(): void
    {
        $this->needs(['users.country_id']);
        FeatureCalls::flush();
        $scopeSeen = 'none';
        FeatureCalls::register('payments.purchased_coins_total', 'qa', function ($from, $to, $users = null) use (&$scopeSeen) {
            $scopeSeen = $users;

            return 70;
        });
        FeatureCalls::register('payments.recent_purchases', 'qa', fn ($users = null, $limit = 6) => [
            ['id' => 9, 'gateway' => 'Stripe', 'amount' => 700, 'status' => 1, 'date' => '2026-10-30'],
        ]);

        $this->adminLookingAtCountry7();
        $cards = $this->host('admin')->callAction('financeCards', [Request::create('/')])->getData(true);
        $tables = $this->host('admin')->callAction('financeTables', [Request::create('/')])->getData(true);

        $this->assertEquals(70, $cards['available_balance']);
        $this->assertInstanceOf(\Closure::class, $scopeSeen, 'the owner looking at one country hands that country scope over');
        $this->assertSame('Stripe', $tables['payments'][0]['gateway']);
        $this->assertSame(9, $tables['payments'][0]['id']);
    }

    private function seedMoneyRows(): void
    {
        if (\Illuminate\Support\Facades\Schema::hasTable('coin_logs')) {
            $uid = User::factory()->create(['country_id' => 7])->id;
            DB::table('coin_logs')->insert(['user_id' => $uid, 'user_type' => User::class, 'obtained_coins' => 500, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function test_without_the_wallet_there_is_no_card_and_no_table_is_read(): void
    {
        PanelSlots::flush();
        $queries = [];
        DB::listen(function ($q) use (&$queries) {
            $queries[] = $q->sql;
        });

        try {
            $this->host()->callAction('financeCards', [Request::create('/')]);
            $this->fail('the card must answer 404 without the wallet');
        } catch (\Symfony\Component\HttpKernel\Exception\NotFoundHttpException) {
        }

        $this->assertSame([], array_values(array_filter($queries, fn ($s) => preg_match('/charges|coin_logs|gift_logs|target_earnings/', $s))));
    }

    public function test_the_finance_section_is_drawn_on_the_platform_dashboard_only(): void
    {
        $visible = PanelSlots::get('dashboard.section', 'finance')['visible'] ?? null;
        $this->assertNotNull($visible, 'the section registers a visible rule');
        foreach (['region', 'country', 'bd'] as $portal) {
            $this->app->instance('request', Request::create("/{$portal}/dashboard"));
            $this->assertFalse($visible(), "the {$portal} portal draws no finance section");
        }
    }

    /** the owner's decision: the money cards are the whole app's figures, so they are the platform admin's only (a card that names no portals is the admin's) */
    public function test_the_money_cards_are_not_drawn_in_the_region_country_and_bd_portals(): void
    {
        foreach (['financeCards', 'financeTables', 'financeChartIndex', 'ajaxWalletLogs'] as $action) {
            $card = PanelSlots::get('dashboard.card', $action);
            $this->assertNotNull($card, "{$action} is registered");
            $this->assertArrayNotHasKey('portals', $card, "{$action} names no portal: it is the admin's only");
            $this->assertTrue(PanelSlots::availableIn($card, 'admin'));
            foreach (['region', 'country', 'bd', 'tenant'] as $portal) {
                $this->assertFalse(PanelSlots::availableIn($card, $portal), "{$action} must not be drawn in the {$portal} portal");
                try {
                    $this->host($portal)->callAction($action, [Request::create('/')]);
                    $this->fail("{$action} answered in the {$portal} portal");
                } catch (\Symfony\Component\HttpKernel\Exception\NotFoundHttpException) {
                    $this->addToAssertionCount(1);
                }
            }
        }
    }

    public function test_the_wallet_registers_the_whole_finance_section(): void
    {
        $this->assertSame('wallet::dashboard.finance_section', PanelSlots::get('dashboard.section', 'finance')['view'] ?? null);
        foreach (['financeCards' => 'dashboard/finance/cards', 'financeTables' => 'dashboard/finance/tables', 'financeChartIndex' => 'dashboard/finance/chart', 'ajaxWalletLogs' => 'dashboard/wallet-logs/ajax'] as $action => $uri) {
            $this->assertSame($uri, PanelSlots::get('dashboard.card', $action)['uri'] ?? null, $action);
        }
        $this->assertFileDoesNotExist(resource_path('views/admin/dashboard/widgets/overview_tab.blade.php'), 'the section is the wallet\'s, not the base\'s');
        foreach (['financeTables', 'financeChartIndex', 'ajaxWalletLogs', 'financeCards'] as $method) {
            $this->assertFalse(method_exists(\App\Admin\Controllers\AllStatisticController::class, $method), "the base still has {$method}()");
        }
    }

    public function test_the_tables_and_the_chart_are_scoped_to_the_account_and_the_stat_cards_follow_their_features(): void
    {
        $this->needs(['users.country_id', 'admin_users.country_id']);
        if (! \Illuminate\Support\Facades\Schema::hasTable('coin_logs')) {
            $this->markTestSkipped('coin_logs is the payment gateways table: this check runs where that feature is installed');
        }
        $this->seedMoney();
        DB::table('charges')->update(['user_type' => 'user']);
        FeatureCalls::flush();
        $this->payments();

        $this->adminLookingAtCountry7();
        $tables = $this->host('admin')->callAction('financeTables', [Request::create('/')])->getData(true);
        $this->assertCount(1, $tables['payments'], 'only the payment of the picked country');
        $this->assertCount(1, $tables['topUsers'], 'only the payer of the picked country');
        $this->assertSame([], $tables['withdrawals'], 'no withdrawals without the users wallet feature');

        $chart = $this->host('admin')->callAction('financeChartIndex', [Request::create('/', 'GET', ['days' => 7])])->getData(true);
        $this->assertEquals(5, array_sum($chart['values']));

        $logs = $this->host('admin')->callAction('ajaxWalletLogs', [Request::create('/')])->getData(true);
        $this->assertSame([], $logs['data']);

        $stats = array_keys(array_filter(PanelSlots::all('finance.stat'), fn ($s) => ! isset($s['visible']) || ($s['visible'])()));
        $stats = array_values(array_intersect($stats, ['total_balance', 'pending_balance', 'available_balance'])); // the wallet's own cards; another feature's are its own
        $this->assertSame(['pending_balance', 'available_balance'], array_values($stats), 'targets and gift cards only while their features answer');
    }

    public function test_without_the_wallet_every_finance_url_answers_404(): void
    {
        PanelSlots::flush();
        foreach (['financeCards', 'financeTables', 'financeChartIndex', 'ajaxWalletLogs'] as $action) {
            try {
                $this->host()->callAction($action, [Request::create('/')]);
                $this->fail("{$action} must answer 404 without the wallet");
            } catch (\Symfony\Component\HttpKernel\Exception\NotFoundHttpException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
