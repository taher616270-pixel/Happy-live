<?php

namespace Modules\AgencyApp\Tests\Feature\Admin;

use App\Models\Admin;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Yousef (11-12): the user report's balance correction (ReportUserController::applyBalanceAdjustments) locked the row with no
 * deleted_at in the read and updated it with none in the WHERE, so an account deleted after the admin opened its form had its
 * balances changed by hand. The same rule as the user settings screen: a deleted account keeps its balances through its restore
 * period and nothing is added to or taken from it by an admin; the deletion is seen under the row lock and the save is refused
 * with a sentence.
 */
class ReportUserDeletedAccountCorrectionTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    /** the edit form's own payload minus the inputs the update path never round-trips */
    private const CRASHERS = ['monthly_diamond_received', 'lang', 'current_app_version'];

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('The admin form guards need the MySQL schema.');
        }
        Cache::put('host_agency', 1);

        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'qa-rudel-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA-ReportUserDeleted', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId('administrator');
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        $permissionId = DB::table('admin_permissions')->insertGetId([
            'name' => 'All permission ' . uniqid(), 'slug' => '*-' . uniqid(), 'http_method' => '', 'http_path' => '*',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs(Admin::find($adminId), 'admin');
    }

    /** RED on agencies 1.7.1: the coins of the account deleted meanwhile went from 1000 to 1250. */
    public function test_a_correction_of_an_account_deleted_after_its_form_was_opened_changes_nothing(): void
    {
        $user = $this->makeUser(1000, 40);
        $payload = $this->renderedEditPayload($user->id);
        $payload['coin_balance_adjustment'] = '250';
        $payload['points_adjustment'] = '-5';
        $payload['coin_balance_adjustment_reason'] = 'QA correction of a deleted account';

        // the account is deleted between the form's own save and the correction (the form found it alive)
        User::saved(function (User $saved) use ($user) {
            if ((int) $saved->id === (int) $user->id) {
                DB::table('users')->where('id', $user->id)->update(['deleted_at' => now()]);
            }
        });

        $response = $this->put('/admin/report_user/' . $user->id, $payload + ['_token' => csrf_token(), '_method' => 'PUT']);

        // no check of deleted_at: the form's save is atomic (John), so the refusal rolls back the simulated delete above, written on the
        // same connection; a real deletion comes from another connection and stays
        $row = DB::table('users')->where('id', $user->id)->first(['coin_balance', 'points']);
        $this->assertSame(1000, (int) $row->coin_balance, 'the coins of a deleted account were corrected');
        $this->assertSame(40, (int) $row->points, 'the points of a deleted account were corrected');
        $response->assertSessionHasErrors(['coin_balance_adjustment' => __('report_user_account_deleted_no_correction')]);
    }

    /** the control: the same correction of a live account lands */
    public function test_a_correction_of_a_live_account_lands(): void
    {
        $user = $this->makeUser(1000, 40);
        $payload = $this->renderedEditPayload($user->id);
        $payload['coin_balance_adjustment'] = '250';
        $payload['points_adjustment'] = '-5';
        $payload['coin_balance_adjustment_reason'] = 'QA correction of a live account';

        $this->put('/admin/report_user/' . $user->id, $payload + ['_token' => csrf_token(), '_method' => 'PUT'])->assertSessionHasNoErrors();

        $row = DB::table('users')->where('id', $user->id)->first(['coin_balance', 'points']);
        $this->assertSame(750, (int) $row->coin_balance, 'the coin field is a deduction: 250 takes 250 (Wallet 1.22.8)');
        $this->assertSame(35, (int) $row->points);
    }

    private function makeUser(int $coins, int $points): User
    {
        return User::factory()->create([
            'uid' => (string) random_int(10000000, 99999999), 'type_user' => 0, 'agency_id' => 0, 'exchange_diamonds' => 0,
            'coin_balance' => $coins, 'points' => $points,
        ]);
    }

    private function renderedEditPayload(int $userId): array
    {
        $response = $this->get('/admin/report_user/' . $userId . '/edit');
        $response->assertOk();

        $dom = new \DOMDocument();
        @$dom->loadHTML($response->getContent());
        $xpath = new \DOMXPath($dom);
        $payload = [];

        foreach ($xpath->query('//form//input') as $input) {
            $name = $input->getAttribute('name');
            $type = strtolower($input->getAttribute('type'));
            if ($name === '' || in_array($name, ['_token', '_method'], true) || in_array($type, ['file', 'submit', 'button'], true)) {
                continue;
            }
            if (in_array($type, ['checkbox', 'radio'], true) && ! $input->hasAttribute('checked')) {
                continue;
            }
            $payload[$name] = $input->getAttribute('value');
        }
        foreach ($xpath->query('//form//select') as $select) {
            if ($select->getAttribute('name') === '') {
                continue;
            }
            $value = '';
            foreach ($xpath->query('.//option', $select) as $option) {
                if ($option->hasAttribute('selected')) {
                    $value = $option->getAttribute('value');
                    break;
                }
            }
            $payload[$select->getAttribute('name')] = $value;
        }

        // The form still declares columns of features that are not installed here (phone, the login ids, vip, the levels...):
        // posted back they are written and the save dies on "Unknown column" before the correction is reached. A browser on
        // such a server hits the same 500 - reported apart; this test measures the correction, so they are not posted.
        $columns = array_flip(\Illuminate\Support\Facades\Schema::getColumnListing('users'));
        $payload = array_filter(
            $payload,
            fn ($name) => isset($columns[$name]) || str_ends_with($name, '_adjustment') || in_array($name, ['coin_balance_adjustment_reason', 'confirm_amount'], true),
            ARRAY_FILTER_USE_KEY
        );

        return array_diff_key($payload, array_flip(self::CRASHERS));
    }
}
