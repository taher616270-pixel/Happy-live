<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Tests\Feature\Agency;

use Modules\AgencyApp\Actions\ChangeAgencyAction;
use Modules\AgencyApp\Actions\KickOfAgencyAction;
use Modules\AgencyApp\Presenters\AgencyCardPresenter;
use App\Admin\Support\UserGridColumns;
use App\Admin\Support\UserRowActions;
use Modules\AgencyApp\Providers\AgencyAppServiceProvider;
use ReflectionProperty;
use Tests\TestCase;

/**
 * #1241 (A4-1 patch 1): the agency buttons and the two agency columns of the panel's user lists are registered by the
 * agencies provider, with the guards each screen had when the base drew them.
 *
 * While a key is still in the slot's BASE_KEYS the slot ignores it (the base draws it), so the entries are read straight
 * from the slot's registry here: patch 2 of A4-1 (the base stops drawing) turns on the real apply() path.
 */
final class UserListAgencySlotsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        UserRowActions::flush();
        UserGridColumns::flush();
        $provider = new AgencyAppServiceProvider($this->app);
        AgencyAppServiceProvider::registerUserRowActions();
        $provider->registerUserGridColumns();
    }

    protected function tearDown(): void
    {
        UserRowActions::flush();
        UserGridColumns::flush();
        parent::tearDown();
    }

    private function buttons(): array
    {
        $p = new ReflectionProperty(UserRowActions::class, 'buttons');
        $p->setAccessible(true);

        return $p->getValue();
    }

    private function columns(): array
    {
        $p = new ReflectionProperty(UserGridColumns::class, 'columns');
        $p->setAccessible(true);

        return $p->getValue();
    }

    public function test_the_users_screen_buttons_keep_the_capability_prefix_the_base_used(): void
    {
        $b = $this->buttons();

        $this->assertSame('kick-agency-switch', $b['kick-agency']['permission']);
        // the base asked for 'chang-agency-switch-users' (sic): that is the permission the table holds
        $this->assertSame('chang-agency-switch', $b['change-agency']['permission']);
        foreach (['kick-agency', 'change-agency'] as $key) {
            $this->assertSame(['users'], $b[$key]['screens'], $key);
            $this->assertSame('agencies', $b[$key]['owner'], $key);
        }
    }

    public function test_free_and_family_screens_draw_them_with_no_capability_only_the_row_condition(): void
    {
        $b = $this->buttons();

        foreach (['kick-agency-open', 'change-agency-open'] as $key) {
            $this->assertNull($b[$key]['permission'], $key);
            $this->assertSame(['free-users', 'users-family'], $b[$key]['screens'], $key);
        }
    }

    public function test_the_row_conditions_and_the_buttons_they_build(): void
    {
        $b = $this->buttons();
        $request = request();
        $inAgency = (object) ['id' => 7, 'agency_id' => 3, 'family_id' => 0];
        $inFamily = (object) ['id' => 8, 'agency_id' => 0, 'family_id' => 5];
        $nobody = (object) ['id' => 9, 'agency_id' => 0, 'family_id' => 0];

        foreach (['kick-agency', 'kick-agency-open', 'change-agency', 'change-agency-open'] as $key) {
            $this->assertTrue(($b[$key]['when'])($inAgency), $key);
            $this->assertFalse(($b[$key]['when'])($inFamily), $key);
            $this->assertFalse(($b[$key]['when'])($nobody), $key);
        }

        $this->assertInstanceOf(KickOfAgencyAction::class, ($b['kick-agency']['make'])($inAgency, $request));
        $change = ($b['change-agency']['make'])($inAgency, $request);
        $this->assertInstanceOf(ChangeAgencyAction::class, $change);
        $id = new ReflectionProperty($change, 'id');
        $id->setAccessible(true);
        $this->assertSame(7, $id->getValue($change));
    }

    public function test_the_buttons_sit_before_the_invite_switch_as_the_base_drew_them(): void
    {
        $b = $this->buttons();

        foreach (['kick-agency', 'change-agency', 'kick-agency-open', 'change-agency-open'] as $key) {
            $this->assertLessThan(20, $b[$key]['order'], $key);
        }
    }

    public function test_the_agency_columns_render_the_card_or_the_none_badge_bound_to_the_row(): void
    {
        $c = $this->columns();
        // the agency column is drawn on the portals' users list too (since the base list takes the agency parts from slots): there it
        // shows the card or nothing and sorts on the column, so it is a configure per screen and not one display
        $this->assertSame(['users', 'portal-users'], $c['agency_id']['screens']);
        $this->assertSame(['users'], $c['shipping_agency_id']['screens']);
        $this->assertNull($c['agency_id']['display']);
        $c['agency_id']['display'] = $this->configured($c['agency_id']['configure'], 'users')->display;
        $portal = $this->configured($c['agency_id']['configure'], 'portal-users');
        $this->assertSame('name', $c['agency_id']['after']);
        $this->assertSame('name', $c['shipping_agency_id']['after']);
        $this->assertSame([20, 21], [$c['agency_id']['order'], $c['shipping_agency_id']['order']]);
        $this->assertSame('Agency', $c['agency_id']['label']);
        $this->assertSame('shipping agency', $c['shipping_agency_id']['label']);

        $none = new class {
            public $agency = null;
            public $shippingAgency = null;
        };
        $this->assertStringContainsString('ug-link-none', $c['agency_id']['display']->call($none));
        $this->assertStringContainsString('ug-link-none', $c['shipping_agency_id']['display']->call($none));
        $this->assertSame('', ($portal->display)->call($none), 'the portals draw nothing for a user in no agency');
        $this->assertTrue($portal->sorted, 'the portals sort on the column');

        $this->app->instance(AgencyCardPresenter::class, new class extends AgencyCardPresenter {
            public function adminAgencyData($agency): string
            {
                return 'AGENCY:' . $agency->name;
            }

            public function adminShippingAgencyData($agency): string
            {
                return 'SHIPPING:' . $agency->name;
            }
        });
        $row = new class {
            public $agency;
            public $shippingAgency;
        };
        $row->agency = (object) ['name' => 'A1'];
        $row->shippingAgency = (object) ['name' => 'S1'];
        $this->assertSame('AGENCY:A1', $c['agency_id']['display']->call($row));
        $this->assertSame('SHIPPING:S1', $c['shipping_agency_id']['display']->call($row));
        $this->assertSame('AGENCY:A1', ($portal->display)->call($row));
    }

    /** what a screen's configure does to its column: the display it sets and whether it sorts */
    private function configured(\Closure $configure, string $screen): object
    {
        $column = new class {
            public ?\Closure $display = null;

            public bool $sorted = false;

            public function display(\Closure $display): self
            {
                $this->display = $display;

                return $this;
            }

            public function sortable(): self
            {
                $this->sorted = true;

                return $this;
            }
        };
        $configure($column, null, $screen);
        $this->assertNotNull($column->display, "{$screen} sets a display");

        return $column;
    }

    private function actions(): object
    {
        return new class {
            public array $added = [];

            public function add($a): void
            {
                $this->added[] = $a;
            }
        };
    }
}
