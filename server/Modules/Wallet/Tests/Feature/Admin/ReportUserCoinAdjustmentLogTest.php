<?php

namespace Modules\Wallet\Tests\Feature\Admin;

use Modules\Wallet\Enum\UserCoinLogType;
use App\Models\Admin;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * meow-live-backend#300, guard unification: ReportUserController
 * (admin/report_user - a copy of UserSettingController predating both
 * 8641570 and bb8763f2) has the identical applyBalanceAdjustments() gap for
 * `coin_balance` - see UserSettingCoinAdjustmentLogTest for the full reasoning.
 */
class ReportUserCoinAdjustmentLogTest extends TestCase
{
    use \Modules\Wallet\Tests\Support\NeedsOtherFeatures;

    use ProvisionsAdminRbac;
    use DatabaseTransactions;

    private const CRASHERS = [
        'monthly_diamond_received',
        'lang',
        'current_app_version',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->needs([], ['admin/report_user']);

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('The admin form guards need the MySQL schema.');
        }

        Cache::put('host_agency', 1);
    }

    private function loginAsReportOperator(): void
    {
        $adminId = DB::table('admin_users')->insertGetId([
            'email'   => 'qa-reportuser-' . uniqid(),
            'password'   => bcrypt('x'),
            'name'       => 'QA-ReportUser',
            'type'       => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $roleId = $this->adminRoleId('administrator');

        DB::table('admin_role_users')->insert([
            'role_id' => $roleId, 'user_id' => $adminId,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $permissionId = DB::table('admin_permissions')->insertGetId([
            'name' => 'All permission ' . uniqid(), 'slug' => '*-' . uniqid(),
            'http_method' => '', 'http_path' => '*',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        DB::table('admin_role_permissions')->insert([
            'role_id' => $roleId, 'permission_id' => $permissionId,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs(Admin::find($adminId), 'admin');
    }

    private function makeUser(int $coins): User
    {
        return User::factory()->create([
            'uid'              => (string) random_int(10000000, 99999999),
            'type_user'         => 0,
            'agency_id'         => 0,
            'exchange_diamonds' => 0,
            'coin_balance'                => $coins,
        ]);
    }

    private function coins(int $userId): int
    {
        return (int) DB::table('users')->where('id', $userId)->value('coin_balance');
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

            if ($name === '' || in_array($name, ['_token', '_method'], true)) {
                continue;
            }
            if (in_array($type, ['file', 'submit', 'button'], true)) {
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

        return array_diff_key($payload, array_flip(self::CRASHERS));
    }

    private function save(int $userId, array $payload): \Illuminate\Testing\TestResponse
    {
        return $this->put('/admin/report_user/' . $userId, $payload + [
            '_token'  => csrf_token(),
            '_method' => 'PUT',
        ]);
    }

    /** RED before the fix: user_coin_logs has no row for this correction. */
    public function test_a_coin_correction_writes_a_row_to_the_users_own_coin_history(): void
    {
        $this->loginAsReportOperator();

        $user = $this->makeUser(1000);

        $payload = $this->renderedEditPayload($user->id);
        $payload['coin_balance_adjustment'] = '250';
        $payload['coin_balance_adjustment_reason'] = 'QA test correction (1045 reason rule)';

        $this->save($user->id, $payload);

        $this->assertSame(750, $this->coins($user->id), 'sanity: the correction itself must still apply');

        $log = DB::table('user_coin_logs')
            ->where('user_id', $user->id)
            ->where('type', UserCoinLogType::ADMIN_ADJUSTMENT->value)
            ->first();

        $this->assertNotNull($log, 'the correction must be visible in the user\'s own coin history');
        $this->assertSame(-250.0, (float) $log->amount);
        $this->assertSame(1000.0, (float) $log->amount_before);
    }
}
