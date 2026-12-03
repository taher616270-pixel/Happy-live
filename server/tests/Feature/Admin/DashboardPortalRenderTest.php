<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Admin\Controllers\Concerns\HomePortalTrait;
use App\Admin\Support\PanelSlots;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Tests\TestCase;

/**
 * What a portal's dashboard DRAWS follows the `portals` allow list (see DashboardPortalAllowListTest for the registry): the Users section's card views, and the
 * portal the real home controller hands the dashboard (its dashboardPortal(), not the first URL segment).
 */
final class DashboardPortalRenderTest extends TestCase
{
    private string $views;

    protected function setUp(): void
    {
        parent::setUp();
        PanelSlots::flush();
        $this->views = sys_get_temp_dir() . '/s1-views-' . bin2hex(random_bytes(5));
        mkdir($this->views, 0777, true);
        View::addLocation($this->views);
    }

    protected function tearDown(): void
    {
        PanelSlots::flush();
        foreach (glob($this->views . '/*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($this->views);
        parent::tearDown();
    }

    private function cardView(string $key, string $marker, array $extra = []): void
    {
        file_put_contents($this->views . "/zz_card_{$key}.blade.php", $marker);
        PanelSlots::register('dashboard.card', $key, 'zz_s1', [
            'uri' => "statistics/{$key}", 'handler' => fn () => response()->json([]), 'permission' => 'browse-dashboard', 'view' => "zz_card_{$key}",
        ] + $extra);
    }

    public function test_the_users_section_draws_only_the_card_views_the_portal_lists(): void
    {
        $this->cardView('moneyCard', 'ZZ-MONEY-CARD');
        $this->cardView('countsCard', 'ZZ-COUNTS-CARD', ['portals' => ['country']]);
        $this->cardView('adminCard', 'ZZ-ADMIN-CARD', ['portals' => ['admin']]);

        $country = view('admin.dashboard.sections.users', ['statsBase' => 'country', 'dashboardPortal' => 'country'])->render();
        $admin = view('admin.dashboard.sections.users', ['statsBase' => 'admin'])->render();

        $this->assertStringContainsString('ZZ-COUNTS-CARD', $country);
        $this->assertStringNotContainsString('ZZ-MONEY-CARD', $country, 'a card with no portals is not the country\'s');
        $this->assertStringNotContainsString('ZZ-ADMIN-CARD', $country);
        $this->assertStringContainsString('ZZ-MONEY-CARD', $admin);
        $this->assertStringContainsString('ZZ-ADMIN-CARD', $admin);
        $this->assertStringNotContainsString('ZZ-COUNTS-CARD', $admin);
    }

    private function home(string $portal): object
    {
        return new class($portal) extends Controller {
            use HomePortalTrait;

            public function __construct(private string $portal)
            {
            }

            protected function dashboardPortal(): string
            {
                return $this->portal;
            }

            protected function ownerParentIds(): array
            {
                return [];
            }

            public function chart(): \Illuminate\Contracts\View\View
            {
                return $this->dashboardChart();
            }
        };
    }

    public function test_the_home_controller_hands_the_dashboard_its_own_portal_not_the_url_segment(): void
    {
        PanelSlots::register('dashboard.tab', 'countsTab', 'zz_s1', ['label' => 'Counts', 'icon' => 'fa-star', 'view' => 'zz_tab_counts', 'portals' => ['country']]);
        PanelSlots::register('dashboard.tab', 'moneyTab', 'zz_s1', ['label' => 'Money', 'icon' => 'fa-star', 'view' => 'zz_tab_counts']);
        file_put_contents($this->views . '/zz_tab_counts.blade.php', 'ZZ-TAB-BODY');
        // a portal whose URL prefix is not its key
        $this->app->instance('request', Request::create('/zz-prefix/home'));

        $view = $this->home('country')->chart();

        $this->assertSame('country', $view->getData()['dashboardPortal']);
        $html = $view->render();
        $this->assertStringContainsString('id="countsTab-tab"', $html, 'the country\'s tab is drawn although the URL prefix is another word');
        $this->assertStringNotContainsString('id="moneyTab-tab"', $html);
        $this->assertStringNotContainsString('id="countsTab-tab"', $this->home('region')->chart()->render(), 'a region is not the country');
    }
}
