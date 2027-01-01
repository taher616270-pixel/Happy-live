<?php

namespace Modules\Vip\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Modules\Vip\Http\Controllers\Api\VipController;
use Modules\Vip\Services\Api\VipService;

/**
 * voice-room/meow-live-backend#806: the exp a VIP purchase gives (users.total_diamond_send, the "wealth" level) was added to the
 * user model the auth middleware read at the top of the request and save()d AFTER the purchase committed. A gift the same user
 * sent in between had its exp written over, a request that died after the commit kept the VIP without the exp, and a purchase
 * of qty > 1 paid price x qty but got the exp of one unit. The counter now moves with one atomic UPDATE for price x qty, asked of the
 * levels feature (levels.award_exp, in its own transaction) once the purchase has committed: a purchase that rolls back asks for
 * nothing, and an exp that fails never undoes a purchase that was paid.
 *
 * The "gift in between" is a committed write from a second connection after the request's user model was read (what a real
 * gift from another device does: UpdateUserWhenSendGift::send() is the same atomic UPDATE).
 */
class VipPurchaseExpIsAtomicTest extends RegressionTestCase
{
    use \Modules\Vip\Tests\Support\NeedsTables;

    protected function setUp(): void
    {
        parent::setUp();
        $this->needsTheWallet();
        $this->needsTables('users.total_diamond_send');
    }

    private function oVip(int $price): int
    {
        return (int) DB::table('o_vips')->insertGetId([
            'name' => 'QA-806-vip', 'level' => random_int(100000, 999999), 'price' => $price, 'expire' => 30,
            'img' => 'qa/vip.png', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function request(array $payload, User $actor): Request
    {
        $request = Request::create('/', 'POST', $payload);
        $request->setUserResolver(fn () => $actor);

        return $request;
    }

    private function buy(User $staleUser, int $vipId, int $qty)
    {
        return (new VipController(app(VipService::class)))
            ->buyVip($this->request(['vip_id' => $vipId, 'qty' => $qty, 'type' => 0], $staleUser));
    }

    private function total(int $userId): int
    {
        return (int) DB::table('users')->where('id', $userId)->value('total_diamond_send');
    }

    public function test_a_gift_sent_between_the_request_read_and_the_purchase_keeps_its_exp(): void
    {
        Http::fake();
        $user = $this->makeUser(['coin_balance' => 100000, 'total_diamond_send' => 5000, 'notification_id' => null]);
        $stale = User::find($user->id);                                  // what the auth middleware read at the top of the request
        DB::table('users')->where('id', $user->id)->update(['total_diamond_send' => 6000]);   // a gift of 1000 committed meanwhile

        $body = json_decode($this->buy($stale, $this->oVip(100), 1)->getContent(), true);

        $this->assertTrue($body['success'] ?? false, json_encode($body));
        $this->assertSame(6100, $this->total($user->id), '5000 + 1000 gift + 100 bought; the gift must not be written over');
    }

    public function test_the_exp_is_the_price_paid_times_the_quantity(): void
    {
        Http::fake();
        $user = $this->makeUser(['coin_balance' => 100000, 'total_diamond_send' => 0, 'notification_id' => null]);

        $this->buy(User::find($user->id), $this->oVip(100), 3);

        $this->assertSame(99700, (int) DB::table('users')->where('id', $user->id)->value('coin_balance'), 'charged 100 x 3');
        $this->assertSame(300, $this->total($user->id), 'the exp follows what was paid');
    }

    public function test_the_caller_model_is_brought_in_line_so_a_later_save_cannot_write_the_old_number_back(): void
    {
        Http::fake();
        $user = $this->makeUser(['coin_balance' => 100000, 'total_diamond_send' => 5000, 'notification_id' => null]);
        $stale = User::find($user->id);
        DB::table('users')->where('id', $user->id)->update(['total_diamond_send' => 6000]);

        $this->buy($stale, $this->oVip(100), 1);
        $stale->name = 'changed-after-purchase';
        $stale->save();

        $this->assertSame(6100, $this->total($user->id), 'saving the request user after the purchase writes only what changed');
    }

    public function test_a_purchase_that_rolls_back_leaves_no_exp(): void
    {
        Http::fake();
        $user = $this->makeUser(['coin_balance' => 100000, 'total_diamond_send' => 5000, 'notification_id' => null]);
        $vipId = $this->oVip(100);
        $level = DB::transactionLevel();   // DatabaseTransactions holds one open

        // the grant is the last write of the purchase transaction and it fails after the coins were taken: the charge, its ledger line and
        // the VIP row go down together, and the exp (asked only after a commit) is never asked for a purchase that did not happen
        $armed = true;
        DB::listen(function ($query) use (&$armed) {
            if ($armed && str_starts_with(strtolower($query->sql), 'insert into `users_vips`')) {
                throw new \RuntimeException('injected failure while the VIP row is written');
            }
        });

        $body = json_decode($this->buy(User::find($user->id), $vipId, 1)->getContent(), true);
        $armed = false;   // the listener stays on the connection: disarm it for the assertions below

        $this->assertFalse($body['success'] ?? true, json_encode($body));
        $this->assertSame(5000, $this->total($user->id), 'no purchase, no exp');
        $this->assertSame(100000, (int) DB::table('users')->where('id', $user->id)->value('coin_balance'), 'the charge went down with the grant');
        $this->assertSame(0, DB::table('users_vips')->where('user_id', $user->id)->count());
        $this->assertSame(0, DB::table('user_coin_logs')->where('user_id', $user->id)->count(), 'and so did its ledger line');
        $this->assertSame($level, DB::transactionLevel(), 'no transaction of the purchase was left open');
    }

    public function test_an_exp_that_fails_after_the_commit_leaves_the_paid_purchase_and_no_half_credit(): void
    {
        Http::fake();
        $user = $this->makeUser(['coin_balance' => 100000, 'total_diamond_send' => 5000, 'notification_id' => null]);
        $vipId = $this->oVip(100);

        // the first statement after the exp credit UPDATE fails: the levels feature's own transaction takes its credit back, and the purchase,
        // which committed before the exp was asked, stands (the buyer paid and got the VIP: the exp is never the reason to undo them)
        $credited = false;
        DB::listen(function ($query) use (&$credited) {
            if ($credited === true) {
                $credited = null;   // one failure only: the rest of the request (and the assertions below) run on a healthy connection
                throw new \RuntimeException('injected failure after the exp was credited');
            }
            if ($credited === false) {
                $credited = str_contains(strtolower($query->sql), 'set `total_diamond_send`');
            }
        });

        $body = json_decode($this->buy(User::find($user->id), $vipId, 1)->getContent(), true);

        $this->assertNull($credited, 'the failure was injected right after the credit');
        $this->assertTrue($body['success'] ?? false, json_encode($body));
        $this->assertSame(99900, (int) DB::table('users')->where('id', $user->id)->value('coin_balance'), 'the charge stands');
        $this->assertSame(1, DB::table('users_vips')->where('user_id', $user->id)->count(), 'and so does the VIP');
        $this->assertSame(5000, $this->total($user->id), 'the exp that failed left nothing behind');
    }

    public function test_a_notification_timeout_still_credits_the_exp_once(): void
    {
        Http::fake(function () {
            throw new ConnectionException('cURL error 28: Operation timed out');
        });
        $user = $this->makeUser(['coin_balance' => 100000, 'total_diamond_send' => 0, 'notification_id' => 'qa-fcm-token']);

        $this->buy(User::find($user->id), $this->oVip(100), 1);

        $this->assertSame(100, $this->total($user->id));
    }
}
