<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Admin\Controllers\Concerns\CachesDashboardEndpoints;
use App\Admin\Support\PanelSlots;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * `portals` of a dashboard.card / dashboard.tab is an ALLOW list: an entry that names none is the platform admin's only, so a figure a feature adds
 * (an agency's wallet, a BD's earnings) reaches a country, a region or a tenant dashboard only when its feature says so (owner 2026-11-12: a country
 * manager and a BD see statistics and targets, no money).
 */
final class DashboardPortalAllowListTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        PanelSlots::flush();
    }

    protected function tearDown(): void
    {
        PanelSlots::flush();
        parent::tearDown();
    }

    private function card(string $key, array $extra = []): void
    {
        PanelSlots::register('dashboard.card', $key, 'zz_s1', ['uri' => "statistics/{$key}", 'handler' => fn () => response()->json(['n' => 1]), 'permission' => 'browse-dashboard'] + $extra);
    }

    private function tab(string $key, array $extra = []): void
    {
        PanelSlots::register('dashboard.tab', $key, 'zz_s1', ['label' => "Tab {$key}", 'icon' => 'fa-star', 'view' => 'admin.dashboard.zz_s1_tab'] + $extra);
    }

    private function host(string $portal): object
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
                return $query;
            }

            public function cards(): array
            {
                return array_keys($this->dashboardCards());
            }
        };
    }

    public function test_a_card_that_names_no_portal_is_the_admins_only_and_a_named_one_is_in_exactly_those(): void
    {
        $this->card('noPortals');
        $this->card('countsOnly', ['portals' => ['country', 'region']]);
        $this->card('adminOnly', ['portals' => ['admin']]);

        $this->assertSame(['noPortals', 'adminOnly'], $this->host('admin')->cards());
        $this->assertSame(['countsOnly'], $this->host('country')->cards());
        $this->assertSame(['countsOnly'], $this->host('region')->cards());
        $this->assertSame([], $this->host('tenant')->cards());
    }

    public function test_a_card_the_portal_does_not_list_answers_404_not_its_figure(): void
    {
        $this->card('noPortals');
        $this->card('countsOnly', ['portals' => ['country']]);

        $this->assertSame(['n' => 1], $this->host('country')->callAction('countsOnly', [Request::create('/country/statistics/countsOnly')])->getData(true));
        $this->expectException(\Symfony\Component\HttpKernel\Exception\NotFoundHttpException::class);
        $this->host('country')->callAction('noPortals', [Request::create('/country/statistics/noPortals')]);
    }

    public function test_portals_that_are_not_a_list_of_portal_keys_are_refused_at_registration(): void
    {
        foreach ([[], 'country', [''], [1], ['country', null]] as $i => $portals) {
            try {
                $this->card("bad{$i}", ['portals' => $portals]);
                $this->fail('case ' . $i . ' was accepted');
            } catch (InvalidArgumentException) {
                $this->assertNull(PanelSlots::get('dashboard.card', "bad{$i}"));
            }
        }
        $this->expectException(InvalidArgumentException::class);
        $this->tab('badTab', ['portals' => 'country']);
    }

    public function test_a_tab_that_names_no_portal_is_drawn_for_the_admin_only(): void
    {
        $this->tab('moneyTab');
        $this->tab('countsTab', ['portals' => ['country']]);
        $dir = resource_path('views/admin/dashboard');
        file_put_contents($dir . '/zz_s1_tab.blade.php', 'ZZ-S1-BODY');

        try {
            $admin = view('admin.dashboard.chart', ['statsBase' => 'admin'])->render();
            $country = view('admin.dashboard.chart', ['showPlatformProfit' => false, 'statsBase' => 'country', 'dashboardPortal' => 'country'])->render();
        } finally {
            @unlink($dir . '/zz_s1_tab.blade.php');
        }

        $this->assertStringContainsString('id="moneyTab-tab"', $admin);
        $this->assertStringNotContainsString('id="countsTab-tab"', $admin, 'a tab of the country is not the admin\'s');
        $this->assertStringNotContainsString('id="moneyTab-tab"', $country, 'a tab with no portals is not drawn in a country dashboard');
        $this->assertStringNotContainsString('"#moneyTab"', $country, 'nor can the URL hash open it');
        $this->assertStringContainsString('id="countsTab-tab"', $country);
    }
}
