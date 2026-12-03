<?php

namespace Modules\Wallet\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;

use App\Admin\Support\PanelSlots;
use App\Models\Admin;
use Illuminate\Support\Facades\DB;

/**
 * The other half of ProfileKnowsNoWalletTest: on a server that HAS the wallet, the panel's user profile (admin/users/{id}) shows what the
 * base no longer draws itself - the dollar balance as a chip and the dollar ledger as a tab - because the wallet registers both
 * (ProfileTabs 'wallet_logs', PanelSlots 'profile.chip'). Without the registrations the page is the base's own: ProfileKnowsNoWalletTest.
 *
 * Both are behind the WALLET's permission (browse-core-wallet-transactions, or '*'), not the profile's: an account that may browse users
 * does not thereby read their money, and for such an account the wallet is not touched at all (no query on its tables).
 */
class ProfileShowsTheWalletWhenInstalledTest extends RegressionTestCase
{
    private array $adminIds = [];

    private array $userIds = [];

    protected function tearDown(): void
    {
        DB::table('admin_users')->whereIn('id', $this->adminIds)->delete();
        DB::table('wallet_logs')->whereIn('user_id', $this->userIds)->delete();
        DB::table('users_wallets')->whereIn('user_id', $this->userIds)->delete();
        DB::table('users')->whereIn('id', $this->userIds)->delete();
        parent::tearDown();
    }

    /** @param list<string> $slugs */
    private function admin(array $slugs): Admin
    {
        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'qa-pws-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA-PWS',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->adminIds[] = $adminId;
        $roleId = $this->adminRoleId('qa-pws-role-' . uniqid(), ['name' => 'QA PWS Role']);
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        foreach ($slugs as $slug) {
            $permissionId = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?: DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'http_method' => '', 'http_path' => $slug === '*' ? '*' : '', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);
        }

        return Admin::find($adminId);
    }

    /** a user whose wallet holds 123.45 */
    private function userWithMoney(): int
    {
        $user = $this->makeUser();
        $this->userIds[] = $user->id;
        $walletId = DB::table('users_wallets')->insertGetId(['user_id' => $user->id, 'balance' => '123.45', 'cut_amount' => 0, 'pending_amount' => 0, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('wallet_logs')->insert(['wallet_id' => $walletId, 'user_id' => $user->id, 'amount' => '123.45', 'operation' => 'add', 'type' => 'user', 'before_amount' => '0.00', 'after_amount' => '123.45', 'created_at' => now(), 'updated_at' => now()]);

        return $user->id;
    }

    /** @return array{0:string,1:string,2:list<string>} the profile page, its ledger tab, and the SQL of the wallet tables the two requests ran */
    private function open(int $userId): array
    {
        $sql = [];
        DB::listen(function ($q) use (&$sql) {
            if (preg_match('/\b(users_wallets|wallet_logs)\b/', $q->sql)) {
                $sql[] = $q->sql;
            }
        });
        $page = $this->get('/admin/users/' . $userId)->assertOk()->getContent();
        $tab = $this->get('/admin/users/' . $userId . '?tab=wallet_logs')->assertOk()->getContent();

        return [$page, $tab, $sql];
    }

    public function test_an_account_with_the_wallet_permission_sees_the_tab_and_the_balance_chip(): void
    {
        $userId = $this->userWithMoney();
        $this->actingAs($this->admin(['browse-users', 'show-users', 'browse-core-wallet-transactions']), 'admin');

        [$page, $tab] = $this->open($userId);

        $this->assertStringContainsString('href="?tab=wallet_logs"', $page, 'the ledger tab button');
        $this->assertStringContainsString('123.45', $page, 'the dollar balance chip on the profile itself');
        $this->assertStringContainsString('wallet-logs-tab', $tab, 'the ledger body');
        $this->assertStringContainsString('123.45', $tab, 'the ledger row');

        $chip = PanelSlots::get('profile.chip', 'balance');
        $this->assertNotNull($chip, 'the wallet registers the available-dollars chip');
        $this->assertSame('Available dollars', $chip['label'], 'the chip says which balance it is: the dollars the user can withdraw');
    }

    public function test_opening_the_profile_of_a_user_with_no_wallet_creates_no_row_and_shows_zero(): void
    {
        $user = $this->makeUser();
        $this->userIds[] = $user->id;
        $this->actingAs($this->admin(['browse-users', 'show-users', 'browse-core-wallet-transactions']), 'admin');
        $this->assertSame(0, DB::table('users_wallets')->where('user_id', $user->id)->count());

        $page = $this->get('/admin/users/' . $user->id)->assertOk()->getContent();

        $this->assertSame(0, DB::table('users_wallets')->where('user_id', $user->id)->count(), 'a GET wrote a wallet row');
        $this->assertStringContainsString('0.00', $page, 'the chip says zero');
    }

    public function test_the_super_administrator_sees_both(): void
    {
        $userId = $this->userWithMoney();
        $this->actingAs($this->admin(['*']), 'admin');

        [$page, $tab] = $this->open($userId);

        $this->assertStringContainsString('href="?tab=wallet_logs"', $page);
        $this->assertStringContainsString('123.45', $page);
        $this->assertStringContainsString('wallet-logs-tab', $tab);
    }

    public function test_an_account_that_may_only_browse_users_sees_neither_and_the_wallet_is_not_touched(): void
    {
        $userId = $this->userWithMoney();
        $this->actingAs($this->admin(['browse-users', 'show-users']), 'admin');

        [$page, $tab, $sql] = $this->open($userId);

        $this->assertStringNotContainsString('href="?tab=wallet_logs"', $page, 'no ledger tab');
        $this->assertStringNotContainsString('123.45', $page, 'no dollar balance chip');
        $this->assertStringNotContainsString('wallet-logs-tab', $tab, 'the ledger body is never rendered for the account');
        $this->assertStringNotContainsString('123.45', $tab);
        $this->assertSame([], $sql, 'no query on the wallet tables at all (the chip value is not even asked for)');
    }
}
