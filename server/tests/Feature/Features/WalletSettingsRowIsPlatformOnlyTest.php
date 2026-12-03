<?php

declare(strict_types=1);

namespace Tests\Feature\Features;

use App\Features\PanelMenuGate;
use App\Models\Admin;
use App\Services\Admin\MenuVisibility;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The row "Wallet settings" opens a page only `*` opens (the coin price and the wallet freeze are money, owner decision 11-23). With the real feature.json of the
 * wallet, whoever holds `wallet.settings` is not shown a row that answers 403: only the administrator role and the `*` grant see it. (PlatformOnlyMenuRowTest
 * pins the rule on a throw-away module; this pins that the wallet really declares it.)
 */
#[\PHPUnit\Framework\Attributes\Group('needs:Wallet')]
final class WalletSettingsRowIsPlatformOnlyTest extends TestCase
{
    use ProvisionsAdminRbac, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        PanelMenuGate::useDefault(null);
    }

    protected function tearDown(): void
    {
        PanelMenuGate::useDefault(null);
        parent::tearDown();
    }

    private function admin(string $roleSlug, array $permissions): Admin
    {
        $tag = uniqid();
        $id = DB::table('admin_users')->insertGetId(['email' => "ws-{$tag}@example.test", 'password' => bcrypt('x'), 'name' => 'ws', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        $role = DB::table('admin_roles')->where('slug', $roleSlug)->value('id')
            ?? DB::table('admin_roles')->insertGetId(['name' => "ws {$tag}", 'slug' => $roleSlug, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_users')->insert(['role_id' => $role, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        foreach ($permissions as $slug) {
            $perm = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?? DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_role_permissions')->insertOrIgnore(['role_id' => $role, 'permission_id' => $perm, 'created_at' => now(), 'updated_at' => now()]);
        }

        return Admin::find($id);
    }

    public function test_the_wallet_declares_its_settings_row_platform_only(): void
    {
        $this->assertTrue(PanelMenuGate::default()->isPlatformOnly(['uri' => 'wallet-settings']));
        $this->assertFalse(PanelMenuGate::default()->isPlatformOnly(['uri' => 'wallet-transactions']), 'the other wallet rows keep their permission');
    }

    public function test_a_holder_of_wallet_settings_is_not_shown_the_row_and_the_star_is(): void
    {
        $row = ['id' => 99999002, 'uri' => 'wallet-settings', 'title' => 'Wallet settings', 'permission' => 'wallet.settings', 'roles' => []];
        $holder = $this->admin('ws-holder-' . uniqid(), ['wallet.settings']);
        $star = $this->admin('ws-star-' . uniqid(), ['*']);
        $administrator = $this->admin('administrator', []);

        $this->assertFalse(MenuVisibility::canSee($holder, $row), 'it would open a 403');
        $this->assertTrue(MenuVisibility::canSee($star, $row));
        $this->assertTrue(MenuVisibility::canSee($administrator, $row));
    }
}
