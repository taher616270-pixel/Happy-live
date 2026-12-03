<?php

namespace Modules\Gifts\Tests\Feature\Admin;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\Support\FillsRows;
use Tests\TestCase;

class AdamGsOrderTest extends TestCase
{
    use ProvisionsAdminRbac, DatabaseTransactions, FillsRows;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Cache::put('host_agency', 1);
        DB::table('admin_users')->where('id', 1)->delete();
        $id = (int) DB::table('admin_users')->insertGetId(['email' => 'adam-ord-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'ADAM', 'type' => 'employee', 'country_id' => 0, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_users')->insertOrIgnore(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs(Admin::find($id), 'admin');
    }

    private function positions(string $html, array $names): array
    {
        $out = [];
        foreach ($names as $n) { $p = strpos($html, $n); $out[$n] = $p === false ? null : $p; }

        return $out;
    }

    private function assertInOrder(string $html, array $names, string $why): void
    {
        $pos = $this->positions($html, $names);
        $this->assertNotContains(null, $pos, "$why: a name is missing from the page");
        $sorted = $pos; asort($sorted);
        $this->assertSame($names, array_keys($sorted), $why);
    }

    public function test_agencies_and_users_without_agency_tabs_come_back_in_ascending_key_order_on_every_page(): void
    {
        // agencies.country_id is a foreign key: a real country, not 0
        $country = $this->fillRow('countries', ['name' => 'ORD-C-' . uniqid(), 'e_name' => 'ORD-CE-' . uniqid(), 'status' => '1']);
        $agencies = [];
        for ($i = 1; $i <= 6; $i++) {
            $agencies[] = $a = (int) DB::table('agencies')->insertGetId(['name' => "ORD-AG-$i", 'app_owner_id' => null, 'type' => 1, 'country_id' => $country, 'is_frozen' => 0, 'coins' => 0, 'created_at' => now(), 'updated_at' => now()]);
            $this->fillRow('gift_logs', ['agency_id' => $a, 'giftPrice' => 500 - $i * 10]);   // descending totals: key order is NOT total order
        }
        $users = [];
        for ($i = 1; $i <= 6; $i++) {
            $users[] = $u = $this->fillRow('users', ['name' => "ORD-USER-$i"]);
            $this->fillRow('gift_logs', ['receiver_id' => $u, 'agency_id' => null, 'giftPrice' => 500 - $i * 10]);
        }

        $ag = $this->get('/admin/gift-summary?filter=agencies&per_page=100')->assertOk()->getContent();
        $this->assertInOrder($ag, array_map(fn ($i) => "ORD-AG-$i", range(1, 6)), 'agencies tab: ascending agency id');
        $us = $this->get('/admin/gift-summary?filter=users_no_agency&per_page=100')->assertOk()->getContent();
        $this->assertInOrder($us, array_map(fn ($i) => "ORD-USER-$i", range(1, 6)), 'users-without-agency tab: ascending receiver id');
    }

    public function test_monthly_ranking_is_by_total_and_ties_go_by_id(): void
    {
        $bigger = $this->fillRow('users', ['name' => 'RANK-BIG']);
        $tieA = $this->fillRow('users', ['name' => 'RANK-TIE-A']);
        $tieB = $this->fillRow('users', ['name' => 'RANK-TIE-B']);
        $tieC = $this->fillRow('users', ['name' => 'RANK-TIE-C']);
        $small = $this->fillRow('users', ['name' => 'RANK-SMALL']);
        // inserted in an order that is neither by total nor by id
        foreach ([[$tieC, 100], [$small, 10], [$tieA, 100], [$bigger, 900], [$tieB, 100]] as [$u, $p]) {
            $this->fillRow('gift_logs', ['receiver_id' => $u, 'giftPrice' => $p]);
        }

        $html = $this->get('/admin/gift-summary?filter=monthly_ranking&per_page=100')->assertOk()->getContent();
        $this->assertInOrder($html, ['RANK-BIG', 'RANK-TIE-A', 'RANK-TIE-B', 'RANK-TIE-C', 'RANK-SMALL'], 'by total desc, ties by ascending id');

        $asc = $this->get('/admin/gift-summary?filter=monthly_ranking&sort_dir=asc&per_page=100')->assertOk()->getContent();
        $this->assertInOrder($asc, ['RANK-SMALL', 'RANK-TIE-A', 'RANK-TIE-B', 'RANK-TIE-C', 'RANK-BIG'], 'by total asc, ties still by ascending id');
    }
}
