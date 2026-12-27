<?php

namespace Modules\AgencyApp\Tests\Feature\Admin;

use App\Models\Admin;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Wallet\Enum\UserCoinLogType;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Mariam and Walid (11-13): the agencies' user report screen (PUT admin/report_user/{id}) still read the coin field with a sign
 * after Wallet 1.22.8 made it a deduction typed as a positive number. A positive number reached AdminBalanceAdjustment::record(),
 * which refuses an increase: 500, the transaction rolled back, nothing moved. And `room_coins +300` raised a coin balance with no
 * ledger line. The owner's rule (11-12): an admin only takes coins; coins come in through a charge at the coin price.
 */
class ReportUserCoinsOnlyGoDownTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private int $adminId = 0;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('The admin form guards need the MySQL schema.');
        }
        Cache::put('host_agency', 1);

        $this->adminId = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-rucoins-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA-ReportUserCoins', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId('administrator');
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $this->adminId, 'created_at' => now(), 'updated_at' => now()]);
        $permissionId = DB::table('admin_permissions')->insertGetId([
            'name' => 'All permission ' . uniqid(), 'slug' => '*-' . uniqid(), 'http_method' => '', 'http_path' => '*',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs(Admin::find($this->adminId), 'admin');
    }

    private function makeUser(array $attributes): User
    {
        return User::factory()->create($attributes + [
            'uid' => (string) random_int(10000000, 99999999), 'type_user' => 0, 'agency_id' => 0, 'exchange_diamonds' => 0,
        ]);
    }

    private function adjust(int $userId, array $body): \Illuminate\Testing\TestResponse
    {
        return $this->putJson('/admin/report_user/' . $userId, $body + [
            'coin_balance_adjustment_reason' => 'QA correction of the report screen', '_token' => csrf_token(),
        ]);
    }

    private function value(int $userId, string $column)
    {
        return DB::table('users')->where('id', $userId)->value($column);
    }

    /** nothing of a correction was written for this user: no coin history line, no charges row, no coin ledger leg */
    private function assertNoCorrectionWritten(int $userId): void
    {
        $this->assertSame(0, DB::table('user_coin_logs')->where('user_id', $userId)->count(), 'a coin history line was written');
        $this->assertSame(0, DB::table('charges')->where('user_id', $userId)->where('charger_type', 'adjustment')->count(), 'a charges row was written');
        $this->assertSame(0, DB::table('f_wallet__coin_ledger')->where('user_id', $userId)->count(), 'a coin ledger leg was written');
    }

    /** RED on int 11f678baca: 500 (record() refuses the +250 the screen read), 1000 coins, no line. */
    public function test_a_positive_number_in_the_coin_field_takes_that_many_coins_with_its_ledger_lines(): void
    {
        $user = $this->makeUser(['coin_balance' => 1000]);

        $this->adjust($user->id, ['coin_balance_adjustment' => '250'])->assertSessionHasNoErrors()->assertStatus(302);

        $this->assertSame(750, (int) $this->value($user->id, 'coin_balance'));

        $log = DB::table('user_coin_logs')->where('user_id', $user->id)->where('type', UserCoinLogType::ADMIN_ADJUSTMENT->value)->get();
        $this->assertCount(1, $log, 'one line in the user\'s own coin history');
        $this->assertSame(-250.0, (float) $log[0]->amount);
        $this->assertSame(1000.0, (float) $log[0]->amount_before);

        $charge = DB::table('charges')->where('user_id', $user->id)->where('charger_type', 'adjustment')->get();
        $this->assertCount(1, $charge);
        $this->assertSame(-250, (int) $charge[0]->amount);
        $this->assertSame($this->adminId, (int) $charge[0]->charger_id);
        $this->assertSame('QA correction of the report screen', $charge[0]->admin_note);

        $leg = DB::table('f_wallet__coin_ledger')->where('user_id', $user->id)->where('account_kind', 'user')->get();
        $this->assertCount(1, $leg, 'one leg on the user\'s coin account');
        $this->assertSame(-250, (int) $leg[0]->amount);
        $this->assertSame(750, (int) $leg[0]->balance_after);
    }

    /**
     * RED on int 11f678baca: '-250' deducted, '+250' was the 500 of an increase, '0' changed nothing quietly. Text and fractions
     * never reach this check: the field's integer rule sends them back first.
     */
    public function test_anything_but_a_positive_whole_number_in_the_coin_field_is_a_422_that_writes_nothing(): void
    {
        $user = $this->makeUser(['coin_balance' => 1000]);

        foreach (['-250', '0', '+250', '-0'] as $typed) {
            $r = $this->adjust($user->id, ['coin_balance_adjustment' => $typed]);

            $r->assertStatus(422);
            $this->assertSame('coin_deduction_invalid', $r->json('code'), "typed $typed");
        }
        $this->assertSame(1000, (int) $this->value($user->id, 'coin_balance'));
        $this->assertNoCorrectionWritten($user->id);
    }

    /** RED on int 11f678baca: room_coins went from 500 to 800 with no line anywhere. */
    public function test_raising_room_coins_is_a_422_and_nothing_moves_not_even_the_coin_deduction_beside_it(): void
    {
        $this->needsColumn('room_coins');
        $user = $this->makeUser(['coin_balance' => 1000, 'room_coins' => 500]);

        $r = $this->adjust($user->id, ['room_coins_adjustment' => '300', 'coin_balance_adjustment' => '100']);

        $r->assertStatus(422);
        $this->assertSame('balance_increase_refused', $r->json('code'));
        $this->assertSame(__('report_user_increase_refused'), $r->json('message'));
        $this->assertArrayHasKey('room_coins_adjustment', $r->json('errors'));
        $this->assertSame(500, (int) $this->value($user->id, 'room_coins'));
        $this->assertSame(1000, (int) $this->value($user->id, 'coin_balance'));
        $this->assertNoCorrectionWritten($user->id);
    }

    /** the control: the admin still takes room coins */
    public function test_a_room_coins_deduction_still_lands(): void
    {
        $this->needsColumn('room_coins');
        $user = $this->makeUser(['coin_balance' => 0, 'room_coins' => 500]);

        $this->adjust($user->id, ['room_coins_adjustment' => '-300'])->assertSessionHasNoErrors();

        $this->assertSame(200, (int) $this->value($user->id, 'room_coins'));
    }

    /** gold is not a balance of this screen: posted by hand, as a number or as an adjustment, it is not written */
    public function test_gold_posted_by_hand_is_not_written(): void
    {
        $this->needsColumn('gold');
        $user = $this->makeUser(['coin_balance' => 0, 'gold' => 25.5]);

        $this->adjust($user->id, ['gold' => '0', 'gold_adjustment' => '10'])->assertSessionHasNoErrors();

        $this->assertSame(25.5, (float) $this->value($user->id, 'gold'));
    }

    private function needsColumn(string $column): void
    {
        if (! Schema::hasColumn('users', $column)) {
            $this->markTestSkipped("needs users.{$column} (a feature that is not installed here)");
        }
    }
}
