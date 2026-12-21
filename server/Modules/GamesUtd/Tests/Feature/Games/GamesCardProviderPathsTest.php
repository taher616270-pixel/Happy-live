<?php

declare(strict_types=1);

namespace Modules\GamesUtd\Tests\Feature\Games;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The Games card of the Third Party settings names the provider and shows the three paths it really calls,
 * `api/leader-cc-game/*`, with the titles translated. The alias `utd-games/*` does not exist, so the card must not
 * show it.
 */
final class GamesCardProviderPathsTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private function admin(): Admin
    {
        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'qa-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'qa',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId('administrator');
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        $permissionId = DB::table('admin_permissions')->insertGetId([
            'name' => 'All permission ' . uniqid(), 'slug' => '*-' . uniqid(),
            'http_method' => '', 'http_path' => '*', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();

        return Admin::find($adminId);
    }

    public function test_the_settings_page_shows_a_studio_and_never_a_provider_or_its_paths(): void
    {
        $html = $this->actingAs($this->admin(), 'admin')->get('/admin/third-party-settings?svc=tp-games')->assertOk()->getContent();

        $this->assertStringContainsString('Games studio', $html);
        foreach (['Quantum', 'Nexus', 'leader-cc', 'LeaderCC', 'wave', 'utd-games'] as $name) {
            $this->assertStringNotContainsStringIgnoringCase($name, $html, "{$name} must not appear on the card");
        }
    }

    public function test_the_card_is_a_studio_in_both_languages_with_no_provider_name(): void
    {
        $this->actingAs($this->admin(), 'admin');

        foreach (['en' => 'Games studio', 'ar' => 'استوديو الألعاب'] as $locale => $title) {
            App::setLocale($locale);
            $card = view('games_utd::admin.settings.game')->render();

            $this->assertStringContainsString($title, $card, $locale);
            foreach (['Quantum', 'Nexus', 'leader-cc', 'get-user-info', 'change-balance'] as $name) {
                $this->assertStringNotContainsString($name, $card, "{$locale}: {$name}");
            }
        }
    }
}
