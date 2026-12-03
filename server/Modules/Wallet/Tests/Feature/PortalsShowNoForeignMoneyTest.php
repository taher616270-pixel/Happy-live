<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests\Feature;

use App\Admin\Support\PanelSlots;
use App\Admin\Support\ProfileTabs;
use App\Admin\Support\UserGridScopes;
use Illuminate\Http\Request;
use Modules\Wallet\Admin\Support\CoinBalanceUserList;
use Tests\TestCase;

/**
 * A country, region or BD account sees the money of its OWN account and nothing of anybody else's (owner decision 11-12). What the wallet drew in the portals for other
 * people's accounts is gone: the coin balance column and the `?have_coins=1` filter of the users list, the coins in the stat strip of a user's profile, and the two money
 * tabs of that profile (charge reports, coin log). The platform admin keeps the list column and filter. The pages themselves are drawn in PortalProfilePageTest.
 */
class PortalsShowNoForeignMoneyTest extends TestCase
{
    /** a list model that records what the scope did to it */
    private function model(): object
    {
        return new class {
            public array $calls = [];

            public function __call(string $name, array $args): static
            {
                $this->calls[] = $name;

                return $this;
            }
        };
    }

    private function apply(string $uri, string $screen): array
    {
        $model = $this->model();
        PanelSlots::get(UserGridScopes::PLACE, 'have_coins')['apply']($model, Request::create($uri, 'GET', ['have_coins' => 1]), $screen);

        return $model->calls;
    }

    public function test_the_balance_filter_is_the_platform_lists_only(): void
    {
        $this->assertSame(['users'], CoinBalanceUserList::SCREENS);
        $this->assertSame(['addSelect', 'where', 'orderByDesc'], $this->apply('/admin/users', 'users'), 'the platform admin keeps the filter');

        foreach (['/country/users', '/region/users', '/bd/users', '/ag/users'] as $portal) {
            $this->assertSame([], $this->apply($portal, 'users'), "$portal: ?have_coins=1 filters and orders nothing");
            $this->assertSame([], $this->apply($portal, 'portal-users'), "$portal: the portals' list is not a screen of the filter");
        }
    }

    public function test_the_wallet_draws_no_coins_in_a_portal_profile(): void
    {
        $this->assertNull(PanelSlots::get('profile.stat', 'coins'), 'no coin figure in the stat strip of a profile in the portals');

        foreach ([ProfileTabs::SURFACE_PORTAL, ProfileTabs::SURFACE_PORTAL_MANAGER] as $surface) {
            $owners = array_values(ProfileTabs::registered($surface));
            $this->assertNotContains('wallet', $owners, "the wallet has no tab on the {$surface} surface");
        }
        $this->assertDirectoryDoesNotExist(base_path('Modules/Wallet/Resources/views/portal-profile'), 'the bodies of the two money tabs are gone');
    }
}
