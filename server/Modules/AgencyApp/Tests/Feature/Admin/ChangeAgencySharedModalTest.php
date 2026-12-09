<?php

namespace Modules\AgencyApp\Tests\Feature\Admin;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * #463: "Change agency" printed one modal per row (identical but for a hidden id). One modal
 * now serves every row; the row is the link's own data-_key, which the handler posts and
 * which authorize() already checks. Proves the user that moves is the clicked row's user.
 */
class ChangeAgencySharedModalTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL admin schema');
        }

        Cache::flush();
        Cache::put('host_agency', 1);
    }

    private function signIn(): Admin
    {
        DB::table('admin_users')->where('id', 1)->delete();
        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'qa463m-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA 463 M',
            'type' => 'employee', 'country_id' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insertOrIgnore([
            'role_id' => $this->adminRoleId('administrator'), 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $admin = Admin::find($adminId);
        $this->actingAs($admin, 'admin');

        return $admin;
    }

    private function agency(): int
    {
        return (int) DB::table('agencies')->insertGetId([
            'name' => 'QA463M-' . uniqid(), 'type' => 1, 'is_frozen' => 0, 'coins' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function member(int $agencyId): int
    {
        return (int) DB::table('users')->insertGetId([
            'name' => 'QA463M user ' . uniqid(), 'uid' => random_int(10000000, 99999999), 'agency_id' => $agencyId,
            'is_super_admin' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_every_row_points_at_one_modal_that_is_printed_once(): void
    {
        $this->signIn();
        $from = $this->agency();
        foreach (range(1, 5) as $i) {
            $this->member($from);
        }

        $html = $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->get('/admin/users')->assertOk()->getContent();
        $modal = 'modules-agencyapp-actions-changeagencyaction-modal';

        $this->assertSame(1, substr_count($html, 'id="' . $modal . '"'), 'the modal is printed once');
        $this->assertGreaterThanOrEqual(5, substr_count($html, 'modal="' . $modal . '"'), 'every row link points at it');
        $this->assertSame(0, substr_count($html, 'row-action-modal-'), 'no per-row modal is left');
        $this->assertStringContainsString('name="agency_ids"', $html, 'the destination picker is in the shared modal');
    }

    public function test_the_handler_moves_the_row_that_was_clicked_not_a_field_in_the_modal(): void
    {
        $this->signIn();
        $from = $this->agency();
        $to = $this->agency();
        $clicked = $this->member($from);
        $bystander = $this->member($from);

        $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->post('/admin/_handle_action_', [
            '_action' => 'Modules_AgencyApp_Actions_ChangeAgencyAction',
            '_model' => 'App_Models_User',
            '_key' => $clicked,
            '_token' => csrf_token(),
            'agency_ids' => $to,
            // a stale hidden field from the old per-row modal must not steer the move
            'id' => $bystander,
        ])->assertOk();

        $this->assertSame($to, (int) DB::table('users')->where('id', $clicked)->value('agency_id'), 'the clicked row did not move');
        $this->assertSame($from, (int) DB::table('users')->where('id', $bystander)->value('agency_id'), 'another user moved');
    }

    public function test_moving_a_host_finishes_his_gift_rows_of_the_agency_he_left_and_only_those(): void
    {
        $this->signIn();
        $from = $this->agency();
        $to = $this->agency();
        $member = $this->member($from);
        $row = fn (int $agency) => DB::table('gift_logs')->insertGetId([
            // every column gift_logs requires (no default in strict mode: giftName and receiver_obtain refused the row)
            'giftId' => 0, 'giftName' => 'QA gift', 'roomowner_id' => 0, 'giftPrice' => 1, 'giftNum' => 1, 'sender_id' => 0, 'receiver_id' => $member, 'receiver_obtain' => 0,
            'agency_id' => $agency, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $left = $row($from);
        $elsewhere = $row($to);

        $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->post('/admin/_handle_action_', [
            '_action' => 'Modules_AgencyApp_Actions_ChangeAgencyAction',
            '_model' => 'App_Models_User',
            '_key' => $member,
            '_token' => csrf_token(),
            'agency_ids' => $to,
        ])->assertOk();

        $finished = fn (int $id) => (int) DB::table('gift_logs')->where('id', $id)->value('is_finished');
        $this->assertSame([1, 0], [$finished($left), $finished($elsewhere)], 'the rows of the agency he left are closed, the others are not');
    }
}
