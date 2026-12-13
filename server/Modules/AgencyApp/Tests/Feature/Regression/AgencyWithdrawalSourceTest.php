<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Modules\AgencyApp\Tests\AgencyRegressionTestCase;
use Modules\Wallet\Helpers\WalletHelper;
use Modules\Wallet\Support\WithdrawalSources;

use App\Models\Admin;
use Modules\AgencyApp\Entities\AgencyWallet;
use App\Models\User;
use Modules\AgencyApp\Services\AgencyWalletHelper;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Owner 2026-08-31: the agency wallet screen in the app shows the agency's
 * OWN balance (agency_wallets) but its withdraw button used to fall through
 * `WithdrawMethodsScreen` -> `POST wallets/withdraw` ->
 * WalletHelper::createWithdrawal, which ALWAYS debited the caller's personal
 * users_wallets row — the agent saw one number and a different one got cut.
 *
 * Targets:
 *   Modules/UsersWallet/Http/Controllers/Api/UsersWalletController::requestWithdrawal
 *   Modules/UsersWallet/Helpers/WalletHelper::createWithdrawal (agency branch)
 *   Modules/UsersWallet/Http/Controllers/Web/UserWithdrawalController::approve/reject
 *     (agency branch -> AgencyWalletHelper::settleReservation)
 *
 * `source=agency` resolves the agency STRICTLY from the caller's own token
 * (ownAgency or requestManger) — a client-supplied `agency_id` is always
 * ignored, same fix already applied to ChargeDollarForOwner_to_agency.
 *
 * Runs against real MySQL (see RegressionTestCase).
 */
class AgencyWithdrawalSourceTest extends AgencyRegressionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['agency_wallets', 'agency_wallet_logs', 'personal_access_tokens', 'agency_user_jobs'] as $t) {
            if (!Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing in the test DB; run `php artisan migrate --force` first.");
            }
        }
        if (!Schema::hasColumn('user_withdrawals', 'agency_id')) {
            $this->markTestSkipped('user_withdrawals.agency_id missing; run the new migration first.');
        }

        $this->openWindow();
    }

    protected function tearDown(): void
    {
        foreach (['withdraw_from_day', 'withdraw_to_day'] as $k) {
            Cache::forget($k);
        }
        parent::tearDown();
    }

    // ---- fixtures -----------------------------------------------------

    private function hostAgency(array $overrides = []): int
    {
        return $this->insertAgency(array_merge(['type' => 1], $overrides));
    }

    private function agencyWallet(int $agencyId): ?AgencyWallet
    {
        return AgencyWallet::where('agency_id', $agencyId)->first();
    }

    private function agencyAvailable(int $agencyId): float
    {
        $wallet = $this->agencyWallet($agencyId);
        return $wallet ? AgencyWalletHelper::available($wallet) : 0.0;
    }

    private function seedPersonalWallet(int $userId, float $balance): void
    {
        DB::table('users_wallets')->updateOrInsert(
            ['user_id' => $userId],
            ['balance' => $balance, 'cut_amount' => 0, 'pending_amount' => 0, 'updated_at' => now(), 'created_at' => now()]
        );
    }

    private function personalWalletRow(int $userId)
    {
        return DB::table('users_wallets')->where('user_id', $userId)->first();
    }

    private function makeRequestManager(int $agencyId): User
    {
        $manager = $this->makeUser(['agency_id' => $agencyId]);
        DB::table('agency_user_jobs')->insert([
            'agency_id' => $agencyId, 'user_id' => $manager->id, 'type' => 'requestManger',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        return $manager;
    }

    private function actingAsUser(User $user): self
    {
        $token = $user->createToken('qa')->plainTextToken;
        Cache::forget('latest_token_id_' . $user->id); // let CheckLatestToken self-heal from DB
        return $this->withHeader('Authorization', 'Bearer ' . $token);
    }

    private function withdrawTypeId(): int
    {
        return DB::table('payment_withdraw_types')->insertGetId([
            'name' => 'QA-METHOD', 'name_en' => 'QA-METHOD', 'min_value' => 1,
            'exchange_rate' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** what the old door did after its own checks: the agency is the caller's own (never from a body), then the helper that holds the amount makes the request */
    private function withdraw(User $user, int $amount, bool $forAgency): void
    {
        $agencyId = $forAgency ? WithdrawalSources::get('agency')?->requesterSourceId($user) : null;
        $this->assertTrue(! $forAgency || (bool) $agencyId, 'the caller is a requester of an agency');

        WalletHelper::createWithdrawal($user->id, $amount, $this->withdrawTypeId(), [], $agencyId ?: null);
    }

    private function openWindow(): void
    {
        DB::table('settings')->updateOrInsert(['key' => 'withdraw_from_day'], ['value' => '1', 'updated_at' => now(), 'created_at' => now()]);
        DB::table('settings')->updateOrInsert(['key' => 'withdraw_to_day'], ['value' => '31', 'updated_at' => now(), 'created_at' => now()]);
        Cache::forget('withdraw_from_day');
        Cache::forget('withdraw_to_day');
    }

    private function loginAsSuperAdmin(): void
    {
        $adminId = DB::table('admin_users')->insertGetId([
            'email'   => 'qa-awd-' . uniqid(),
            'password'   => bcrypt('x'),
            'name'       => 'QA-AgencyWithdrawal',
            'type'       => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId('administrator');
        DB::table('admin_role_users')->insert([
            'role_id' => $roleId, 'user_id' => $adminId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $permissionId = DB::table('admin_permissions')->where('slug', '*')->value('id')
            ?: DB::table('admin_permissions')->insertGetId([
                'name' => 'All permission', 'slug' => '*', 'http_method' => '', 'http_path' => '*',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        if (!DB::table('admin_role_permissions')
            ->where('role_id', $roleId)->where('permission_id', $permissionId)->exists()) {
            DB::table('admin_role_permissions')->insert([
                'role_id' => $roleId, 'permission_id' => $permissionId,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        if (!DB::table('users')->where('id', $adminId)->exists()) {
            User::factory()->create([
                'id' => $adminId, 'uid' => (string) random_int(10000000, 99999999),
            ]);
        }

        \Encore\Admin\Facades\Admin::guard()->login(Admin::find($adminId));
    }

    // ---- (1) agency owner: reserves on agency_wallets, personal untouched --

    public function test_agency_owner_withdraw_reserves_from_agency_wallet_and_leaves_personal_wallet_untouched(): void
    {
        $owner = $this->makeUser();
        $agencyId = $this->hostAgency(['app_owner_id' => $owner->id]);
        AgencyWalletHelper::addBalance($agencyId, '500.00', 'agency_commission');
        $this->seedPersonalWallet($owner->id, 200.00);

        $this->withdraw($owner, 150, true);


        $withdrawal = DB::table('user_withdrawals')->where('user_id', $owner->id)->where('status', 'pending')->first();
        $this->assertNotNull($withdrawal);
        $this->assertSame($agencyId, (int) $withdrawal->agency_id);

        $wallet = $this->agencyWallet($agencyId);
        $this->assertSame('150.00', number_format((float) $wallet->pending_amount, 2, '.', ''));
        $this->assertSame(350.00, $this->agencyAvailable($agencyId));

        $personal = $this->personalWalletRow($owner->id);
        $this->assertSame('200.00', (string) $personal->balance, "The owner's personal wallet must not lose a single cent.");
        $this->assertSame('0.00', (string) $personal->pending_amount);
    }

    // ---- (2) personal withdraw (no source) is completely unaffected --------

    public function test_personal_withdraw_without_source_param_is_unaffected(): void
    {
        $user = $this->makeUser();
        $this->seedPersonalWallet($user->id, 5000);

        $this->withdraw($user, 1000, false);

        $this->assertSame(1000.00, (float) $this->personalWalletRow($user->id)->pending_amount);

        $withdrawal = DB::table('user_withdrawals')->where('user_id', $user->id)->where('status', 'pending')->first();
        $this->assertNotNull($withdrawal);
        $this->assertNull($withdrawal->agency_id);
    }

    // ---- (3) a requestManger (not the owner) may also withdraw for the agency --

    public function test_request_manager_can_withdraw_for_the_agency(): void
    {
        $agencyId = $this->hostAgency();
        AgencyWalletHelper::addBalance($agencyId, '300.00', 'agency_commission');
        $manager = $this->makeRequestManager($agencyId);

        $this->withdraw($manager, 50, true);


        $withdrawal = DB::table('user_withdrawals')->where('user_id', $manager->id)->where('status', 'pending')->first();
        $this->assertNotNull($withdrawal);
        $this->assertSame($agencyId, (int) $withdrawal->agency_id);
        $this->assertSame(250.00, $this->agencyAvailable($agencyId));
    }

    // ---- (4) a plain member (neither owner nor requestManger) is rejected ---

    public function test_plain_agency_member_source_agency_is_rejected(): void
    {
        $otherOwner = $this->makeUser();
        $agencyId = $this->hostAgency(['app_owner_id' => $otherOwner->id]);
        AgencyWalletHelper::addBalance($agencyId, '300.00', 'agency_commission');

        $member = $this->makeUser(['agency_id' => $agencyId]); // belongs to the agency, no job row

        $this->assertNull(WithdrawalSources::get('agency')?->requesterSourceId($member), 'a member without the job is not a requester of the agency');
        $this->assertSame(0, DB::table('user_withdrawals')->where('user_id', $member->id)->count());
        $this->assertSame(300.00, $this->agencyAvailable($agencyId), 'A rejected member request must not touch the agency wallet.');
    }

    // ---- (6) admin approve settles the hold on the agency wallet -----------

    public function test_admin_approve_agency_withdrawal_moves_hold_to_agency_cut_amount(): void
    {
        $owner = $this->makeUser();
        $agencyId = $this->hostAgency(['app_owner_id' => $owner->id]);
        AgencyWalletHelper::addBalance($agencyId, '500.00', 'agency_commission');
        $this->seedPersonalWallet($owner->id, 200.00);

        $this->withdraw($owner, 150, true);

        $withdrawal = DB::table('user_withdrawals')->where('user_id', $owner->id)->where('status', 'pending')->first();

        $this->loginAsSuperAdmin();
        $this->post(route('admin.withdrawals.approve', $withdrawal->id))
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->assertSame('approved', DB::table('user_withdrawals')->where('id', $withdrawal->id)->value('status'));

        $wallet = $this->agencyWallet($agencyId);
        $this->assertSame('150.00', number_format((float) $wallet->cut_amount, 2, '.', ''));
        $this->assertSame('0.00', number_format((float) $wallet->pending_amount, 2, '.', ''));
        $this->assertSame(350.00, $this->agencyAvailable($agencyId));

        $personal = $this->personalWalletRow($owner->id);
        $this->assertSame('200.00', (string) $personal->balance, "Approving an agency withdrawal must not touch the owner's personal wallet.");
    }

    // ---- (7) admin reject releases the hold on the agency wallet -----------

    public function test_admin_reject_agency_withdrawal_releases_the_agency_hold(): void
    {
        $owner = $this->makeUser();
        $agencyId = $this->hostAgency(['app_owner_id' => $owner->id]);
        AgencyWalletHelper::addBalance($agencyId, '500.00', 'agency_commission');

        $this->withdraw($owner, 150, true);

        $withdrawal = DB::table('user_withdrawals')->where('user_id', $owner->id)->where('status', 'pending')->first();

        $this->loginAsSuperAdmin();
        $this->post(route('admin.withdrawals.reject', $withdrawal->id))
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->assertSame('rejected', DB::table('user_withdrawals')->where('id', $withdrawal->id)->value('status'));

        $wallet = $this->agencyWallet($agencyId);
        $this->assertSame('0.00', number_format((float) $wallet->cut_amount, 2, '.', ''));
        $this->assertSame('0.00', number_format((float) $wallet->pending_amount, 2, '.', ''));
        $this->assertSame(500.00, $this->agencyAvailable($agencyId), 'A rejected agency withdrawal must fully restore availability.');
    }
}
