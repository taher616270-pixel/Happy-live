<?php

namespace Modules\Wallet\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;

use App\Admin\Support\ProfileTabs;
use App\Models\Admin;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The base does not know the wallet: the admin user profile (admin/users/{id}) used to read the user's balance and draw a
 * "wallet transactions" tab from Modules\UsersWallet, so on a server without the wallet (no users_wallets table) it answered 500
 * (42S02). The balance and the tab are the wallet feature's: it registers its tab through ProfileTabs like every other feature.
 */
class ProfileKnowsNoWalletTest extends RegressionTestCase
{
    /** what the panel surfaces of the base must never name again */
    private const FORBIDDEN = ['wallet_available_by_user', 'users_wallets', 'wallet-logs-tab'];

    private array $adminIds = [];

    private array $userIds = [];

    protected function setUp(): void
    {
        parent::setUp();
        ProfileTabs::flush();
        // a server booted WITH the wallet has its chip registered: this test is the one without it
        \App\Admin\Support\PanelSlots::flush();
    }

    protected function tearDown(): void
    {
        ProfileTabs::flush();
        parent::tearDown();
    }

    private function admin(): Admin
    {
        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'qa-pw-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA-PW',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->adminIds[] = $adminId;
        $roleId = $this->adminRoleId('qa-pw-role-' . uniqid(), ['name' => 'QA PW Role']);
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        foreach (['browse-users', 'show-users'] as $slug) {
            $permissionId = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?: DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'http_method' => '', 'http_path' => '', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);
        }

        return Admin::find($adminId);
    }

    /** @return list<string> the forbidden names found in the base's panel files */
    public static function offenders(?array $extraFiles = null): array
    {
        $files = $extraFiles;
        if ($files === null) {
            $files = [];
            foreach ([base_path('app/Admin'), base_path('resources/views'), base_path('routes')] as $dir) {
                foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)) as $f) {
                    if ($f->isFile() && preg_match('/\.php$/', $f->getFilename())) {
                        $files[] = $f->getPathname();
                    }
                }
            }
        }
        $found = [];
        foreach ($files as $file) {
            $src = (string) file_get_contents($file);
            // a PHP file is read without its comments: a sentence about the wallet is not a use of it
            if (str_ends_with($file, '.php') && ! str_ends_with($file, '.blade.php')) {
                $src = '';
                foreach (token_get_all((string) file_get_contents($file)) as $t) {
                    if (is_array($t) && in_array($t[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                        continue;
                    }
                    $src .= is_array($t) ? $t[1] : $t;
                }
            }
            foreach (self::FORBIDDEN as $name) {
                if (str_contains($src, $name)) {
                    $found[] = str_replace(base_path() . DIRECTORY_SEPARATOR, '', $file) . ' names ' . $name;
                }
            }
        }

        return $found;
    }

    public function test_the_panel_surfaces_of_the_base_name_no_wallet_balance_table_or_log(): void
    {
        $this->assertSame([], self::offenders());
    }

    public function test_the_profile_and_the_statistics_screens_import_nothing_of_the_wallet_module(): void
    {
        // TEMPORARY exception (john 10-22): HandleActionPolicy still maps the wallet screens' models to their permission slugs (names only, no read)
        // until walid declares those names from Modules/Wallet; then this guard takes the WalletLog class name for all of app/Admin too.
        foreach (['app/Admin/Controllers/UserController.php', 'app/Admin/Controllers/AllStatisticController.php', 'app/Admin/Controllers/Concerns/HomePortalTrait.php', 'resources/views/user_profile.blade.php'] as $file) {
            $this->assertStringNotContainsString('Modules\\Wallet\\Entities\\WalletLog', (string) file_get_contents(base_path($file)), $file);
        }
    }

    public function test_a_feature_draws_a_chip_on_the_profile_through_the_profile_chip_slot(): void
    {
        $admin = $this->admin();
        $user = $this->makeUser();
        $this->actingAs($admin, 'admin');
        \App\Admin\Support\PanelSlots::flush();

        try {
            $plain = $this->get('/admin/users/' . $user->id)->assertOk()->getContent();
            $this->assertStringNotContainsString('qa-chip-value', $plain, 'no feature, no chip');

            \App\Admin\Support\PanelSlots::register('profile.chip', 'balance', 'qa', ['label' => 'Balance', 'order' => 10, 'value' => fn (User $u) => 'qa-chip-value-' . $u->id]);
            \App\Admin\Support\PanelSlots::register('profile.chip', 'hidden', 'qa', ['label' => 'Hidden', 'order' => 5, 'value' => fn (User $u) => 'qa-chip-hidden', 'visible' => fn () => false]);
            $html = $this->get('/admin/users/' . $user->id)->assertOk()->getContent();

            $this->assertSame(1, substr_count($html, 'qa-chip-value-' . $user->id));
            $this->assertStringNotContainsString('qa-chip-hidden', $html, 'visible() false draws nothing');
            $this->assertStringNotContainsString(__('diamonds'), $html, 'the base draws no diamonds chip of its own');
        } finally {
            \App\Admin\Support\PanelSlots::flush();
            DB::table('admin_users')->whereIn('id', $this->adminIds)->delete();
            DB::table('users')->whereIn('id', [$user->id])->delete();
        }
    }

    public function test_the_guard_sees_a_file_that_reads_the_wallet(): void
    {
        $bad = tempnam(sys_get_temp_dir(), 'pw') . '.php';
        file_put_contents($bad, "<?php\n// users_wallets in a comment is fine\n\$a = wallet_available_by_user(\$id);\n");
        try {
            $this->assertSame([$bad . ' names wallet_available_by_user'], self::offenders([$bad]));
        } finally {
            @unlink($bad);
        }
    }

    public function test_the_profile_opens_with_no_users_wallets_table_at_all_and_the_wallet_tab_is_not_the_bases(): void
    {
        $this->assertNotContains('wallet_logs', ProfileTabs::BASE_KEYS);

        $admin = $this->admin();
        $user = $this->makeUser();
        $this->userIds[] = $user->id;
        $this->actingAs($admin, 'admin');

        // DDL commits the test's transaction: what this test made is removed by hand in finally
        DB::statement('RENAME TABLE users_wallets TO users_wallets_qa_away');
        try {
            foreach (['', '?tab=wallet_logs', '?tab=user-coins'] as $q) {
                $html = $this->get('/admin/users/' . $user->id . $q)->assertOk()->getContent();
                $this->assertStringNotContainsString('wallet-logs-tab', $html, "no wallet tab in the base {$q}");
                $this->assertStringNotContainsString('Undefined variable', $html);
            }

            ProfileTabs::register('wallet_logs', 'wallet', 'wallet-transactions', fn (User $u, Request $r) => '<p class="qa-wallet-body">log of ' . $u->id . '</p>');
            $html = $this->get('/admin/users/' . $user->id . '?tab=wallet_logs')->assertOk()->getContent();
            $this->assertSame(1, substr_count($html, 'qa-wallet-body'), 'the wallet feature draws its own tab through the slot');
            $this->assertSame(1, substr_count($html, 'href="?tab=wallet_logs"'));
        } finally {
            DB::statement('RENAME TABLE users_wallets_qa_away TO users_wallets');
            DB::table('admin_users')->whereIn('id', $this->adminIds)->delete();
            DB::table('users')->whereIn('id', $this->userIds)->delete();
        }
    }
}
