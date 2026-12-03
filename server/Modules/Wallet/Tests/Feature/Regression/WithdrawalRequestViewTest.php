<?php

namespace Modules\Wallet\Tests\Feature\Regression;

use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

use App\Models\Admin;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Wallet\Entities\UserWithdrawal;

/**
 * Owner 2026-08-31: admins approving a withdrawal had no way to see WHICH
 * payout method the user picked or what they typed into it (account number,
 * USDT address, PayPal email, Vodafone Cash number...) before clicking
 * approve. Adds a "View" link next to Approve/Reject
 * (Modules/UsersWallet/Http/Controllers/Web/UserWithdrawalController::grid)
 * that opens the existing resource `show` action, rewritten to read the
 * ACTUAL shape WalletHelper::createWithdrawal writes today
 * (meta.method_name(_en) + meta.fields[]{name,name_en,value}), not the old
 * WalletField-keyed lookup that never matched this data.
 *
 * `show()` reuses MainController::show's own `Permission::check('show-' .
 * $this->permission_name)` gate — the SAME mechanism already protecting
 * index() for this controller. NOTE: Permission::check's failure path
 * (Encore\Admin\Auth\Permission::error() -> Pjax::respond()->send(); exit;)
 * calls a real `exit` mid-request, which would silently truncate this WHOLE
 * PHPUnit run if exercised via a logged-in-but-under-permissioned admin. The
 * safe, equally valid way to prove "unauthorized is rejected" is a guest
 * request, which the `admin` auth middleware intercepts before the
 * controller (and the exact class of hole closed elsewhere today: a page
 * reachable with zero authentication).
 *
 * Runs against real MySQL (see RegressionTestCase).
 */
class WithdrawalRequestViewTest extends AgencyRegressionTestCase
{
    private function loginAsSuperAdmin(): void
    {
        $adminId = DB::table('admin_users')->insertGetId([
            'email'   => 'qa-wv-' . uniqid(),
            'password'   => bcrypt('x'),
            'name'       => 'QA-WithdrawalView',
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

    private function bankTransferMeta(): array
    {
        return [
            'payment_withdraw_type_id' => 99,
            'method_name'    => 'تحويل بنكي',
            'method_name_en' => 'Bank Transfer',
            'fields' => [
                ['field_id' => 1, 'name' => 'رقم الحساب', 'name_en' => 'Account Number', 'type' => 'string', 'value' => '1234567890'],
                ['field_id' => 2, 'name' => 'اسم البنك', 'name_en' => 'Bank Name', 'type' => 'string', 'value' => 'CIB'],
                ['field_id' => 3, 'name' => 'اسم صاحب الحساب', 'name_en' => 'Account Holder Name', 'type' => 'string', 'value' => 'Ahmed Test'],
            ],
        ];
    }

    private function makeWithdrawal(array $overrides = []): UserWithdrawal
    {
        $user = $this->makeUser();

        return UserWithdrawal::create(array_merge([
            'user_id' => $user->id,
            'amount'  => 250,
            'status'  => 'pending',
            'meta'    => $this->bankTransferMeta(),
        ], $overrides));
    }

    // ---- (1) unauthorized is rejected ---------------------------------------

    public function test_guest_cannot_view_withdrawal_details(): void
    {
        $withdrawal = $this->makeWithdrawal();

        $res = $this->get(admin_url('withdrawal-requests/' . $withdrawal->id));

        $res->assertRedirect();
        $this->assertStringContainsString('/admin/login', $res->headers->get('Location'));
    }

    // ---- (2) the page shows the field NAMES with their VALUES ---------------

    public function test_show_page_displays_user_entered_fields_with_names_and_values(): void
    {
        $this->loginAsSuperAdmin();
        $withdrawal = $this->makeWithdrawal();

        // The locale is pinned on the request rather than inherited. The admin
        // panel's own default is Arabic, so meta.method_name would render as
        // "تحويل بنكي" and the English assertions below would fail for a
        // reason that has nothing to do with what this test is about: that the
        // values the user typed appear next to the names of the fields they
        // typed them into.
        $res = $this->get(admin_url('withdrawal-requests/' . $withdrawal->id) . '?locale=en');

        $res->assertOk();
        $res->assertSee('250.00');
        $res->assertSee(__('Personal'));
        $res->assertSee('Bank Transfer'); // meta.method_name_en, selected by the pinned locale
        $res->assertSee('Account Number');
        $res->assertSee('1234567890');
        $res->assertSee('Bank Name');
        $res->assertSee('CIB');
        $res->assertSee('Account Holder Name');
        $res->assertSee('Ahmed Test');
    }

    // ---- (3) agency-sourced withdrawal shows its real source -----------------

    public function test_show_page_displays_agency_source(): void
    {
        $this->loginAsSuperAdmin();
        $agencyId = $this->insertAgency(['name' => 'QA Agency View']);
        $withdrawal = $this->makeWithdrawal(['agency_id' => $agencyId]);

        $res = $this->get(admin_url('withdrawal-requests/' . $withdrawal->id));

        $res->assertOk();
        $res->assertSee(__('Agency'));
        $res->assertSee('QA Agency View');
        $res->assertDontSee(__('Personal'));
    }

    public function test_show_page_displays_personal_source_when_no_agency(): void
    {
        $this->loginAsSuperAdmin();
        $withdrawal = $this->makeWithdrawal();

        $this->get(admin_url('withdrawal-requests/' . $withdrawal->id))
            ->assertOk()
            ->assertSee(__('Personal'));
    }

    // ---- (4) field values are escaped, never raw HTML -------------------------

    public function test_show_page_escapes_field_values(): void
    {
        $this->loginAsSuperAdmin();
        $meta = $this->bankTransferMeta();
        $meta['fields'][0]['value'] = '<script>alert(1)</script>';
        $withdrawal = $this->makeWithdrawal(['meta' => $meta]);

        $res = $this->get(admin_url('withdrawal-requests/' . $withdrawal->id));

        $res->assertOk();
        $res->assertDontSee('<script>alert(1)</script>', false);
        $res->assertSee('<script>alert(1)</script>'); // Laravel escapes the needle too -> matches the escaped output
    }

    // ---- (5) legacy rows (no fields[] snapshot) still render, not blank -------

    public function test_show_page_falls_back_for_legacy_meta_shape(): void
    {
        $this->loginAsSuperAdmin();
        $withdrawal = $this->makeWithdrawal([
            'meta' => ['account_number' => '01000000000', 'bank_name' => 'Legacy Bank'],
        ]);

        $res = $this->get(admin_url('withdrawal-requests/' . $withdrawal->id));

        $res->assertOk();
        $res->assertSee('account_number');
        $res->assertSee('01000000000');
        $res->assertSee('bank_name');
        $res->assertSee('Legacy Bank');
    }

    // ---- (6) approve/reject controls only appear while still pending ---------

    public function test_review_actions_appear_for_pending_and_hide_once_decided(): void
    {
        $this->loginAsSuperAdmin();

        $pending = $this->makeWithdrawal();
        $approveUrl = route('admin.withdrawals.approve', $pending->id);
        $rejectUrl = route('admin.withdrawals.reject', $pending->id);

        $this->get(admin_url('withdrawal-requests/' . $pending->id))
            ->assertOk()
            ->assertSee($approveUrl, false)
            ->assertSee($rejectUrl, false);

        $decided = $this->makeWithdrawal(['status' => 'approved']);
        $decidedApproveUrl = route('admin.withdrawals.approve', $decided->id);

        $this->get(admin_url('withdrawal-requests/' . $decided->id))
            ->assertOk()
            ->assertDontSee($decidedApproveUrl, false);
    }

    // ---- (7) the pending queue grid gets a View link next to Approve/Reject --

    public function test_pending_queue_grid_has_view_link_next_to_approve_and_reject(): void
    {
        $this->loginAsSuperAdmin();
        $withdrawal = $this->makeWithdrawal();
        $showUrl = route('admin.withdrawal-requests.show', $withdrawal->id);

        $res = $this->get(admin_url('withdrawal-requests'));

        $res->assertOk();
        $res->assertSee(__('View'));
        $res->assertSee($showUrl, false);
        $res->assertSee(__('Approved'));
        $res->assertSee(__('Reject'));
    }
}
