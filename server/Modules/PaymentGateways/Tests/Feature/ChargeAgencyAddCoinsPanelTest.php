<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Feature;

use App\Contracts\AdminRecordScope;
use App\Models\Admin;
use App\Models\User;
use Illuminate\Foundation\Bus\PendingDispatch;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Queue\CallQueuedClosure;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Modules\PaymentGateways\Admin\Actions\ChargeAction2;
use Modules\PaymentGateways\Entities\ShippingAgency;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The panel's "add coins" to a charge agency (ChargeAction2::handle), from the side of who presses it: a staff member who is not the super admin
 * (`*`) is told on to the super admin for every deduction, for an addition above 10,000 and for a big count split into small presses; the
 * super admin is not. The record scope of the admin decides which agency he may charge (it is asked with the agency's country, null included),
 * and the optional receipt that comes with the press is stored and kept on a charge_invoices row.
 */
final class ChargeAgencyAddCoinsPanelTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
        DB::table('settings')->where('key', 'stop_charge')->delete();
        DB::table('settings')->insert(['key' => 'stop_charge', 'value' => '0', 'created_at' => now(), 'updated_at' => now()]);
    }

    /** an admin who may press the button; $super gives him the '*' of the administrator role, else only the button's own permission (payment_gateways.add-coins-charge-agency) */
    private function admin(bool $super): Admin
    {
        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-add-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA ' . ($super ? 'super' : 'staff'), 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        if ($super) {
            $role = $this->adminRoleId('administrator');
        } else {
            $role = $this->adminRoleId('qa-coins-staff', ['name' => 'QA coins staff']);
            $permission = DB::table('admin_permissions')->where('slug', 'payment_gateways.add-coins-charge-agency')->value('id')
                ?? DB::table('admin_permissions')->insertGetId([
                    'name' => 'Add coins', 'slug' => 'payment_gateways.add-coins-charge-agency', 'http_method' => '', 'http_path' => '',
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            if (! DB::table('admin_role_permissions')->where('role_id', $role)->where('permission_id', $permission)->exists()) {
                DB::table('admin_role_permissions')->insert(['role_id' => $role, 'permission_id' => $permission, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
        DB::table('admin_role_users')->insertOrIgnore(['role_id' => $role, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        $admin = Admin::find($id);
        $this->actingAs($admin, 'admin');

        return $admin;
    }

    private function agency(array $extra = []): ShippingAgency
    {
        $owner = User::forceCreate([
            'name' => 'QA owner', 'uid' => (string) random_int(950000000, 959999999),
            'email' => 'qa-add-' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'coin_balance' => 0,
        ]);

        return ShippingAgency::forceCreate(array_merge(['name' => 'QA agency', 'app_owner_id' => $owner->id, 'status' => 1, 'coins' => 100000], Schema::hasColumn('agencies', 'type') ? ['type' => 2] : [], $extra));
    }

    /** a real countries row (the agencies table holds a foreign key on country_id) */
    private function aCountry(): int
    {
        $row = [];
        foreach (['name' => 'QA-C-' . uniqid(), 'e_name' => 'QA-C', 'status' => 1, 'phone_code' => '000', 'language' => 'en', 'iso' => 'Q-' . uniqid(), 'iso3' => 'Q3-' . uniqid(), 'flag' => '', 'continent_name' => 'QA', 'e_continent_name' => 'QA'] as $col => $val) {
            if (Schema::hasColumn('countries', $col)) {
                $row[$col] = $val;
            }
        }

        return (int) DB::table('countries')->insertGetId($row);
    }

    private function press(ShippingAgency $agency, string $type, int $amount, array $files = []): void
    {
        (new ChargeAction2())->handle(Request::create('/', 'POST', ['agency_id' => $agency->id, 'charge_type' => $type, 'amount' => (string) $amount, 'admin_note' => 'QA probe: a reason long enough'], [], $files));
    }

    /** how many announcements the press queued (the owner's word on an addition is one of them) */
    private function announcements(callable $press): int
    {
        Bus::fake([CallQueuedClosure::class]);
        $press();
        $count = 0;
        Bus::assertDispatched(CallQueuedClosure::class, function () use (&$count) {
            $count++;

            return true;
        });

        return $count;
    }

    private function none(callable $press): void
    {
        Bus::fake([CallQueuedClosure::class]);
        $press();
        Bus::assertNotDispatched(CallQueuedClosure::class);
    }

    public function test_a_staff_member_who_is_not_the_super_admin_is_told_on_for_every_deduction(): void
    {
        $this->admin(false);
        $agency = $this->agency();

        $this->assertSame(1, $this->announcements(fn () => $this->press($agency, 'decrement', 50)), 'a deduction of 50 tells the super admin');
        $this->assertSame(99950, (int) $agency->fresh()->coins, 'and the deduction was made');
    }

    public function test_an_addition_above_ten_thousand_is_told_but_ten_thousand_itself_is_quiet(): void
    {
        $this->admin(false);
        $agency = $this->agency();

        // an addition tells the agency's owner (one announcement); above the threshold it tells the super admin too (a second)
        $this->assertSame(1, $this->announcements(fn () => $this->press($agency, 'increment', 10000)), 'the threshold itself: the owner only');
        $other = $this->agency();
        $this->assertSame(2, $this->announcements(fn () => $this->press($other, 'increment', 10001)), 'one above: the owner and the super admin');
    }

    public function test_a_big_count_split_into_small_presses_is_told_when_the_total_crosses_the_threshold(): void
    {
        $this->admin(false);
        $agency = $this->agency();

        $this->assertSame(1, $this->announcements(fn () => $this->press($agency, 'increment', 4000)), 'press 1: 4,000 (owner only)');
        $this->assertSame(1, $this->announcements(fn () => $this->press($agency, 'increment', 4000)), 'press 2: 8,000 (owner only)');
        $this->assertSame(2, $this->announcements(fn () => $this->press($agency, 'increment', 4000)), 'press 3: 12,000 crosses 10,000: the super admin is told');
        $this->assertSame(1, $this->announcements(fn () => $this->press($agency, 'increment', 4000)), 'press 4: past it already, told once not every press');
    }

    public function test_the_super_admin_is_not_told_on_himself(): void
    {
        $this->admin(true);
        $agency = $this->agency();

        $this->assertSame(1, $this->announcements(fn () => $this->press($agency, 'increment', 5_000_000)), 'a big addition: the owner only');
        $this->none(fn () => $this->press($agency, 'decrement', 50));
    }

    // ---- the two running totals of the last hour: per staff member over all agencies, per agency over all staff ----

    public function test_two_staff_on_two_agencies_with_6000_each_are_not_told(): void
    {
        $a = $this->admin(false);
        $x = $this->agency();
        $this->assertSame(1, $this->announcements(fn () => $this->press($x, 'increment', 6000)), 'staff A on agency X: the owner only');
        $b = $this->admin(false);
        $y = $this->agency();
        $this->assertSame(1, $this->announcements(fn () => $this->press($y, 'increment', 6000)), 'staff B on agency Y: the owner only (A\'s 6,000 is not B\'s and not Y\'s)');
        $this->assertNotSame($a->id, $b->id);
    }

    public function test_one_staff_member_spreading_a_count_over_many_agencies_is_told_when_his_total_crosses(): void
    {
        $this->admin(false);
        $agencies = [$this->agency(), $this->agency(), $this->agency()];

        $this->assertSame(1, $this->announcements(fn () => $this->press($agencies[0], 'increment', 4000)), 'agency 1: 4,000');
        $this->assertSame(1, $this->announcements(fn () => $this->press($agencies[1], 'increment', 4000)), 'agency 2: his total 8,000');
        $this->assertSame(2, $this->announcements(fn () => $this->press($agencies[2], 'increment', 4000)), 'agency 3: his total 12,000 crosses, though each agency got 4,000');
    }

    public function test_many_staff_piling_onto_one_agency_are_told_when_the_agency_total_crosses(): void
    {
        $x = $this->agency();
        foreach ([1, 2] as $n) {
            $this->admin(false);
            $this->assertSame(1, $this->announcements(fn () => $this->press($x, 'increment', 4000)), "staff $n: 4,000 each, the owner only");
        }
        $this->admin(false);
        $this->assertSame(2, $this->announcements(fn () => $this->press($x, 'increment', 4000)), 'staff 3: the agency total 12,000 crosses, though each staff member added 4,000');
    }

    public function test_a_deduction_does_not_count_toward_the_totals(): void
    {
        $this->admin(false);
        $x = $this->agency();
        $this->assertSame(1, $this->announcements(fn () => $this->press($x, 'increment', 6000)), '+6,000: the owner only');
        $this->assertSame(1, $this->announcements(fn () => $this->press($x, 'decrement', 3000)), '-3,000: told (a deduction), no owner word');
        $this->assertSame(2, $this->announcements(fn () => $this->press($x, 'increment', 6000)), '+6,000: the additions are 12,000 whatever was deducted between them');
    }

    public function test_a_charge_older_than_the_window_is_not_counted(): void
    {
        $a = $this->admin(false);
        $x = $this->agency();
        DB::table('charges')->insert([
            'charger_id' => $a->id, 'charger_type' => 'dash', 'user_id' => $x->id, 'user_type' => 'agency', 'agency_id' => $x->id,
            'amount' => 9000, 'usd' => 0, 'balance_before' => 0, 'created_at' => now()->subHours(2), 'updated_at' => now()->subHours(2),
        ]);

        $this->assertSame(1, $this->announcements(fn () => $this->press($x, 'increment', 2000)), 'the 9,000 of two hours ago is out of the window: 2,000 does not cross');
        $row = DB::table('charges')->where('agency_id', $x->id)->where('charger_id', $a->id)->where('created_at', '>=', now()->subMinutes(5))->count();
        $this->assertSame(1, $row, 'the press itself is inside it');
    }

    public function test_the_record_scope_decides_which_agency_a_staff_member_may_charge(): void
    {
        if (! Schema::hasTable('countries')) {
            $this->markTestSkipped('no countries table here');
        }
        $this->admin(false);
        $myCountry = $this->aCountry();
        $theirCountry = $this->aCountry();
        $asked = [];
        $scope = \Mockery::mock(AdminRecordScope::class)->shouldIgnoreMissing();
        $scope->shouldReceive('isIdInScope')->andReturnUsing(function ($id) use (&$asked, $myCountry) {
            $asked[] = $id;

            return $id === $myCountry;
        });
        $this->app->instance(AdminRecordScope::class, $scope);

        $mine = $this->agency(['country_id' => $myCountry]);
        $other = $this->agency(['country_id' => $theirCountry]);
        $none = $this->agency(['country_id' => null]);

        $this->press($mine, 'increment', 100);
        $this->press($other, 'increment', 100);
        $this->press($none, 'increment', 100);

        $this->assertSame(100100, (int) $mine->fresh()->coins, 'the agency of his own country is charged');
        $this->assertSame(100000, (int) $other->fresh()->coins, 'the agency of another country is refused');
        $this->assertSame(100000, (int) $none->fresh()->coins, 'an agency with no country is refused');
        $this->assertContains(null, $asked, 'the scope is asked with the null country too');
    }

    public function test_a_real_png_receipt_is_stored_and_kept_on_a_charge_invoices_row(): void
    {
        $this->admin(true);
        Storage::fake('public');
        $agency = $this->agency();
        $file = UploadedFile::fake()->image('receipt.png', 24, 24);

        $this->press($agency, 'increment', 300, ['receipt' => $file]);

        $row = DB::table('charge_invoices')->where('user_id', $agency->id)->where('type', 'agency')->latest('id')->first();
        $this->assertNotNull($row, 'the receipt has its row');
        $this->assertNotSame('', (string) $row->invoice);
        $this->assertStringEndsWith('.png', (string) $row->invoice, 'stored by its content as a png');
        $this->assertSame(100300, (int) $agency->fresh()->coins);
    }
}
