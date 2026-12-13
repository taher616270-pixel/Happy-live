<?php

namespace Modules\AgencyApp\Tests\Feature\Admin;

use App\Models\Admin;
use App\Models\User;
use App\Support\UserColumns;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The user report's form (admin/report_user) declared fields of `users` columns other features add (phone and the login ids, vip,
 * is_gold_id, the levels, online_time, unread_count_message, the diamond counters). On a server without those features an unmodified
 * repost of the edit page died on SQLSTATE[42S22] Unknown column 'phone', and the Wallet's ReportUserCoinAdjustmentLogTest was red for
 * the same reason. A column is the feature's (its guarded migration and its Database/users-columns.json): the field is drawn, shown and
 * written only where this server has it.
 *
 * The broken shape is the server's own: these tests need a test database without at least one of those columns and say so when it has
 * them all (a DDL here would commit and outlive the test).
 */
class ReportUserFormDrawsOnlyThisServersColumnsTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    /** columns of other features this form names; label is the one the form and the detail page print */
    private const OTHER_FEATURES = [
        'phone' => 'Phone',
        'google_id' => 'Google id',
        'facebook_id' => 'Facebook id',
        'apple_id' => 'Apple id',
        'vip' => 'Vip',
        'is_gold_id' => 'Is gold id',
        'online_time' => 'Online time',
        'unread_count_message' => 'Unread count message',
        'sender_level' => 'Sender level',
        'monthly_diamond_send' => 'Monthly diamond send',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('The admin form guards need the MySQL schema.');
        }
        UserColumns::flush();
        if (array_filter(array_keys(self::OTHER_FEATURES), fn (string $c) => ! UserColumns::has($c)) === []) {
            $this->markTestSkipped('needs a users table without at least one other feature\'s column (every one is present here)');
        }
        Cache::put('host_agency', 1);

        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'qa-rucols-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA-ReportUserColumns', 'type' => 'employee',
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

    /** RED on agencies 1.7.2: HTTP 500, Unknown column 'phone' (or the first other absent column the form declares) */
    public function test_an_unmodified_repost_of_the_edit_page_saves(): void
    {
        $user = $this->makeUser();

        $response = $this->put('/admin/report_user/' . $user->id, $this->renderedEditPayload($user->id) + ['_token' => csrf_token(), '_method' => 'PUT']);

        $response->assertStatus(302);
        $response->assertSessionHasNoErrors();
        $this->assertSame('before', DB::table('users')->where('id', $user->id)->value('bio'), 'an untouched repost leaves the row as it was');
    }

    /** RED on agencies 1.7.2: the inputs of the absent columns were drawn */
    public function test_the_edit_page_draws_a_field_only_for_a_column_this_server_has(): void
    {
        $user = $this->makeUser();
        $names = array_keys($this->renderedEditPayload($user->id));

        foreach (array_keys(self::OTHER_FEATURES) as $column) {
            $input = in_array($column, ['monthly_diamond_send'], true) ? $column . '_adjustment' : $column;
            $this->assertSame(UserColumns::has($column), in_array($input, $names, true), "the input {$input} follows the presence of users.{$column}");
        }
        // the control: the base's and the agencies' own fields stay
        // (agency_id, is_host and type_user are shown, not inputs: the membership and the roles change on their own screens, owner 11-14)
        foreach (['name', 'bio', 'coin_balance_adjustment', 'coin_balance_adjustment_reason'] as $own) {
            $this->assertContains($own, $names, "the form's own field {$own} is drawn");
        }
    }

    /** RED on agencies 1.7.2: the detail page printed a row for every absent column */
    public function test_the_detail_page_shows_a_row_only_for_a_column_this_server_has(): void
    {
        $user = $this->makeUser();
        $response = $this->get('/admin/report_user/' . $user->id);
        $response->assertOk();

        $dom = new \DOMDocument();
        @$dom->loadHTML('<?xml encoding="utf-8"?>' . $response->getContent());
        $xpath = new \DOMXPath($dom);
        $labels = array_map(fn ($n) => trim($n->textContent), iterator_to_array($xpath->query('//dl//dt')));

        foreach (self::OTHER_FEATURES as $column => $label) {
            $this->assertSame(UserColumns::has($column), in_array(__($label), $labels, true), "the row {$label} follows the presence of users.{$column}");
        }
        $this->assertContains(__('Bio'), $labels, 'the control: a base column is shown');
    }

    /** RED on agencies 1.7.2: a hand-made POST naming an absent balance was spliced into the lock read - HTTP 500, nothing about money */
    public function test_a_hand_posted_correction_of_an_absent_balance_is_dropped_and_the_rest_lands(): void
    {
        $absent = array_values(array_filter(['monthly_diamond_send', 'total_diamond_send', 'total_diamond_received'], fn ($c) => ! UserColumns::has($c)));
        if ($absent === []) {
            $this->markTestSkipped('needs a users table without one of the diamond counters');
        }
        $user = $this->makeUser();

        $response = $this->put('/admin/report_user/' . $user->id, [
            // a deduction: a raise of a diamond counter is refused before anything is read (agencies 1.7.50), and this test is about the absent column
            $absent[0] . '_adjustment' => '-5',
            'coin_balance_adjustment' => '250',
            'coin_balance_adjustment_reason' => 'QA correction next to an absent column',
            '_token' => csrf_token(), '_method' => 'PUT',
        ]);

        $response->assertStatus(302);
        $response->assertSessionHasNoErrors();
        $this->assertSame(750, (int) DB::table('users')->where('id', $user->id)->value('coin_balance'), 'the present balance is corrected (the coin field is a deduction: 250 takes 250)');
    }

    private function makeUser(): User
    {
        return User::factory()->create([
            'uid' => (string) random_int(10000000, 99999999), 'type_user' => 0, 'agency_id' => 0, 'exchange_diamonds' => 0,
            'coin_balance' => 1000, 'bio' => 'before',
        ]);
    }

    /** every input, textarea and select the edit page renders, at the value it renders (what the browser posts back) */
    private function renderedEditPayload(int $userId): array
    {
        $response = $this->get('/admin/report_user/' . $userId . '/edit');
        $response->assertOk();

        $dom = new \DOMDocument();
        @$dom->loadHTML('<?xml encoding="utf-8"?>' . $response->getContent());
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
        foreach ($xpath->query('//form//textarea') as $textarea) {
            if ($textarea->getAttribute('name') !== '') {
                $payload[$textarea->getAttribute('name')] = $textarea->textContent;
            }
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

        return $payload;
    }
}
