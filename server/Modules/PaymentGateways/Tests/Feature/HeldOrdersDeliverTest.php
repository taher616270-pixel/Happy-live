<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Feature;

use App\Models\Admin;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\PaymentGateways\Admin\Actions\DeliverHeldOrderAction;
use Modules\PaymentGateways\Services\HeldOrderDelivery;
use Modules\Wallet\Entities\CoinLog;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * "Deliver the held order": a paid order kept pending because its coins would have passed the largest balance (pending_reason = balance_ceiling)
 * is delivered by the staff through the gateway's own idempotent path. Fixtures build the held shape (status 0 + the reason) and a buyer at the
 * ceiling; the press carries no amount.
 */
final class HeldOrdersDeliverTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private const CEILING = 9_000_000_000_000_000;

    private const PERMISSION = 'payment_gateways.deliver-held-orders';

    private function admin(bool $mayDeliver): Admin
    {
        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-held-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA held', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $role = $this->adminRoleId('qa-held-' . ($mayDeliver ? 'yes' : 'no'), ['name' => 'QA held']);
        if ($mayDeliver) {
            $permission = DB::table('admin_permissions')->where('slug', self::PERMISSION)->value('id')
                ?? DB::table('admin_permissions')->insertGetId(['name' => 'Deliver held', 'slug' => self::PERMISSION, 'http_method' => '', 'http_path' => '', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_role_permissions')->insertOrIgnore(['role_id' => $role, 'permission_id' => $permission, 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('admin_role_users')->insertOrIgnore(['role_id' => $role, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        $admin = Admin::find($id);
        $this->actingAs($admin, 'admin');

        return $admin;
    }

    private function buyer(int $balance): User
    {
        return User::withoutEvents(fn () => User::create([
            'name' => 'held-' . Str::random(6), 'email' => Str::uuid() . '@example.test', 'uid' => (string) random_int(1_000_000, 9_999_999), 'coin_balance' => $balance,
        ]));
    }

    private function held(User $buyer, int $coins = 5000, array $extra = []): CoinLog
    {
        return CoinLog::create($extra + [
            'obtained_coins' => $coins, 'user_id' => $buyer->id, 'user_type' => User::class, 'method' => 'stripe', 'donor_id' => 0, 'donor_type' => 0,
            'status' => 0, 'trx' => 'held-' . Str::random(12), 'paid_usd' => 10, 'pending_reason' => 'balance_ceiling',
        ]);
    }

    private function balance(User $u): int
    {
        return (int) DB::table('users')->where('id', $u->id)->value('coin_balance');
    }

    private function press(CoinLog $row, array $post = []): string
    {
        return json_encode((new DeliverHeldOrderAction())->handle($row, Request::create('/', 'POST', $post))->send()->getData(true), JSON_UNESCAPED_UNICODE);
    }

    public function test_a_held_order_is_delivered_once_the_balance_has_space(): void
    {
        $this->admin(true);
        $buyer = $this->buyer(100);
        $row = $this->held($buyer);

        $this->assertStringContainsString(__('paymentgateways::admin.held_orders.delivered'), $this->press($row));

        $fresh = $row->fresh();
        $this->assertSame(1, (int) $fresh->status, 'the order is marked paid');
        $this->assertNull($fresh->pending_reason);
        $this->assertSame(5100, $this->balance($buyer));
        $this->assertSame(1, DB::table('user_coin_logs')->where('user_id', $buyer->id)->count(), 'one ledger line');
    }

    public function test_a_buyer_still_at_the_ceiling_keeps_the_order_held_with_a_clear_message(): void
    {
        $this->admin(true);
        $buyer = $this->buyer(self::CEILING - 1);
        $row = $this->held($buyer);

        $this->assertStringContainsString(__('paymentgateways::admin.held_orders.still_full'), $this->press($row));

        $fresh = $row->fresh();
        $this->assertSame(0, (int) $fresh->status);
        $this->assertSame('balance_ceiling', $fresh->pending_reason);
        $this->assertSame(self::CEILING - 1, $this->balance($buyer));
        $this->assertSame(0, DB::table('user_coin_logs')->where('user_id', $buyer->id)->count());
    }

    public function test_two_presses_add_the_coins_once_even_when_the_second_holds_a_stale_row(): void
    {
        $this->admin(true);
        $buyer = $this->buyer(0);
        $row = $this->held($buyer);
        $stale = CoinLog::find($row->id); // what the second admin's screen still shows: status 0

        $this->press($row);
        $second = $this->press($stale);

        $this->assertSame(5000, $this->balance($buyer), 'one addition');
        $this->assertSame(1, DB::table('user_coin_logs')->where('user_id', $buyer->id)->count());
        $this->assertStringContainsString(__('paymentgateways::admin.held_orders.not_held'), $second);
        $this->assertSame(HeldOrderDelivery::NOT_HELD, app(HeldOrderDelivery::class)->deliver((int) $row->id));
        $this->assertSame(5000, $this->balance($buyer));
    }

    public function test_the_press_cannot_change_the_amount_and_an_unpaid_order_is_never_delivered(): void
    {
        $this->admin(true);
        $buyer = $this->buyer(0);
        $row = $this->held($buyer);
        $this->press($row, ['amount' => '999999', 'obtained_coins' => '999999', 'user_id' => '1']);
        $this->assertSame(5000, $this->balance($buyer), 'the order own coins, whatever the request carries');

        // an order that is pending for any other reason (the buyer never paid) is not a held order
        $other = $this->buyer(0);
        $unpaid = $this->held($other, 7000, ['pending_reason' => null]);
        $this->assertSame(HeldOrderDelivery::NOT_HELD, app(HeldOrderDelivery::class)->deliver((int) $unpaid->id));
        $this->assertStringContainsString(__('paymentgateways::admin.held_orders.not_held'), $this->press($unpaid));
        $this->assertSame(0, (int) $unpaid->fresh()->status);
        $this->assertSame(0, $this->balance($other));
    }

    public function test_a_staff_member_without_the_permission_delivers_nothing(): void
    {
        $this->admin(false);
        $buyer = $this->buyer(0);
        $row = $this->held($buyer);

        $this->assertFalse(DeliverHeldOrderAction::mayDeliver(\Encore\Admin\Facades\Admin::user()));
        $this->assertFalse((new DeliverHeldOrderAction())->authorize(\Encore\Admin\Facades\Admin::user(), $row));
        $this->assertStringContainsString(__('you dont have permission'), $this->press($row));

        $this->assertSame(0, (int) $row->fresh()->status);
        $this->assertSame(0, $this->balance($buyer));
    }

    public function test_the_permission_holder_may_and_the_screen_lists_only_held_orders(): void
    {
        $this->admin(true);
        $this->assertTrue(DeliverHeldOrderAction::mayDeliver(\Encore\Admin\Facades\Admin::user()));
        $held = $this->held($this->buyer(0));
        $plain = CoinLog::create([
            'obtained_coins' => 1, 'user_id' => $held->user_id, 'user_type' => User::class, 'method' => 'stripe', 'donor_id' => 0, 'donor_type' => 0,
            'status' => 0, 'trx' => 'plain-' . Str::random(8), 'paid_usd' => 1,
        ]);

        $ids = HeldOrderDelivery::heldQuery()->pluck('id')->all();

        $this->assertContains($held->id, $ids);
        $this->assertNotContains($plain->id, $ids);
    }

    /** @return array<string, array{0:string}> */
    public static function methods(): array
    {
        return array_combine($m = ['stripe', 'strip', 'card', 'opay', 'cashfree', 'codapay', 'nowpayments', 'paypal'], array_map(fn ($x) => [$x], $m));
    }

    /**
     * Every gateway's held order is delivered by the button, and a row of the same gateway whose trx is the numeric id of the held row (unpaid)
     * is never the one delivered: PayPal is looked up by its trx, the others by the row's id.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('methods')]
    public function test_each_gateways_held_order_is_delivered_and_a_row_whose_trx_equals_its_id_is_not(string $method): void
    {
        $this->admin(true);
        $buyer = $this->buyer(0);
        $row = $this->held($buyer, 5000, ['method' => $method, 'trx' => '5O19' . Str::random(10)]);
        $victim = $this->buyer(0);
        $decoy = CoinLog::create([
            'obtained_coins' => 777, 'user_id' => $victim->id, 'user_type' => User::class, 'method' => $method, 'donor_id' => 0, 'donor_type' => 0,
            'status' => 0, 'trx' => (string) $row->id, 'paid_usd' => 1,
        ]);

        $this->assertSame(HeldOrderDelivery::DELIVERED, app(HeldOrderDelivery::class)->deliver((int) $row->id, 1), $method);

        $this->assertSame(5000, $this->balance($buyer));
        $this->assertSame(1, (int) $row->fresh()->status);
        $this->assertSame(0, (int) $decoy->fresh()->status, 'the unpaid row was not delivered');
        $this->assertSame(0, $this->balance($victim));
    }
}
