<?php

namespace Modules\AgencyApp\Tests\Feature\Agencies;

use App\Admin\Controllers\UserController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Owner 2026-10-22 (clean base): the screens that only the agencies feature needs are deleted from the base and are the feature's own:
 *  - "User Reports" (admin/report_users) and the host reports form (admin/report_user), with their portal-screen rows;
 *  - the owner's top-up of a shipping agency wallet (ShippingAgencyChargeAction);
 *  - the global earnings-transfer switch (admin/send-request-transfer-earnings, setting `transfer_salary`), which the users grid no
 *    longer shows: the agency settings page is its one home.
 * The base must not name them again: no file, no route row, no menu row, no seeder line, no handler.
 */
final class UserReportsAndEarningsSwitchLiveInTheAgenciesFeatureTest extends TestCase
{
    private function src(string $path): string
    {
        return (string) file_get_contents(base_path($path));
    }

    public function test_the_base_has_none_of_the_files(): void
    {
        foreach ([
            'app/Admin/Controllers/ReportFromUsersController.php',
            'app/Admin/Controllers/ReportUserController.php',
            'app/Admin/Actions/ShippingAgencyChargeAction.php',
        ] as $gone) {
            $this->assertFileDoesNotExist(base_path($gone), "{$gone} is the agencies feature's now");
        }
        foreach ([
            'Modules/AgencyApp/Http/Controllers/Admin/ReportUserController.php',
            'Modules/AgencyApp/Actions/ShippingAgencyChargeAction.php',
        ] as $home) {
            $this->assertFileExists(base_path($home));
        }
    }

    public function test_no_base_file_names_the_screens_or_their_rows(): void
    {
        $needle = '/report_users?\b|ReportFromUsers|ReportUserController|Report_user::class|ShippingAgencyChargeAction|send-request-transfer-earnings/';
        $hits = [];
        foreach ([
            'config/portal_screens.php', 'app/Admin/routes.php',
            'app/Admin/Support/HandleActionPolicy.php', 'database/seeders/AdminMenuRebuildSeeder.php',
            'app/Admin/Controllers/UserController.php', 'Modules/AgencyApp/Http/Controllers/Admin/Concerns/SharedUserListScreen.php',
        ] as $file) {
            if (preg_match($needle, $this->src($file), $m)) {
                $hits[] = $file . ' => ' . $m[0];
            }
        }
        $this->assertSame([], $hits);
    }

    public function test_the_routes_are_the_features_and_the_feature_declares_its_row(): void
    {
        foreach (['admin.report_user.index'] as $name) {
            $route = Route::getRoutes()->getByName($name);
            $this->assertNotNull($route, $name);
            $this->assertStringStartsWith('Modules\\AgencyApp\\Http\\Controllers\\Admin\\', ltrim($route->getActionName(), '\\'), $name);
        }
        $switch = Route::getRoutes()->match(Request::create('/admin/send-request-transfer-earnings', 'POST'));
        $this->assertSame('Modules\\AgencyApp\\Http\\Controllers\\Admin\\AgencySettingsController@transferSalary', ltrim($switch->getActionName(), '\\'));

        $manifest = json_decode($this->src('Modules/AgencyApp/feature.json'), true);
        $menuUris = [];
        foreach ($manifest['slots']['panel_menu'] as $section) {
            foreach ($section['children'] as $child) {
                $menuUris[] = $child['uri'];
            }
        }
        $this->assertNotContains('report_users', $menuUris, 'the agencies feature plants no User Reports menu row');

        $screens = array_column($manifest['slots']['panel_screens'], 'id');
        foreach (['admin-report-user'] as $id) {
            $this->assertContains($id, $screens);
        }
    }

    public function test_the_earnings_switch_has_one_handler_and_one_owner(): void
    {
        $this->assertFalse(method_exists(UserController::class, 'transferSalary'), 'the users screen no longer flips the global switch');
        $this->assertFileDoesNotExist(base_path('resources/views/admin/grid/users/userChargeViewNew.blade.php'));
        $this->assertStringNotContainsString("'transfer_salary'", $this->src('Modules/Wallet/Providers/WalletServiceProvider.php'), 'one owner for the key');

        $this->assertSame('1', \App\Support\FeatureRegistrations::settingDefaults()['transfer_salary'] ?? null);
        $this->assertSame('agencies', $this->ownerOfSettingDefault('transfer_salary'));
    }

    private function ownerOfSettingDefault(string $key): ?string
    {
        $p = new \ReflectionProperty(\App\Support\FeatureRegistrations::class, 'settingDefaults');
        $p->setAccessible(true);

        return $p->getValue()[$key]['owner'] ?? null;
    }
}
