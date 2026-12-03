<?php

namespace Modules\Mall\Tests\Feature;

use App\Facades\CustomNotification;
use Modules\Mall\Models\Pack;
use Modules\Mall\Models\Ware;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Modules\Mall\Services\MallService;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * What the store itself decides in a purchase, over the real bag: who is charged and how much, whose bag gets the item and as what (a
 * purchase or a gift from a sender), the one-unit rule of a kind that has it, and that the coin and the ledger line move together.
 */
class MallPurchaseFlowTest extends RegressionTestCase
{
    use \Modules\Mall\Tests\Support\OpensTheWallet;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheWallet();

        Queue::fake();
        Http::fake();
        CustomNotification::spy();
        DB::table('app_features')->updateOrInsert(['slug' => 'mall'], ['status' => 1]);
    }

    private function ware(int $type = 4, int $price = 100, array $extra = []): Ware
    {
        return Ware::query()->create($extra + [
            'name' => 'QA-flow-' . uniqid(), 'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => $type, 'get_type' => 4,
            'price' => $price, 'expire' => 7, 'num' => 1,
        ]);
    }

    private function coinBalance(int $id): int
    {
        return (int) DB::table('users')->where('id', $id)->value('coin_balance');
    }

    public function test_a_purchase_charges_the_buyer_once_writes_one_ledger_line_and_fills_his_own_bag(): void
    {
        $buyer = $this->makeUser(['coin_balance' => 1000]);
        $ware = $this->ware(4, 100);

        $response = app(MallService::class)->buyWares($buyer, $ware->id, 2);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(800, $this->coinBalance($buyer->id));
        $pack = Pack::query()->where('target_id', $ware->id)->sole();
        $this->assertSame($buyer->id, (int) $pack->user_id);
        $this->assertSame('buy-ware', $pack->receive_type);
        $this->assertNull($pack->sender_id);
        $this->assertSame(2, (int) $pack->num);
        $this->assertSame(200, (int) $pack->price);
        $this->assertSame(100, (int) $pack->price_item);
        $this->assertSame(1, DB::table('user_coin_logs')->where('user_id', $buyer->id)->count());
    }

    public function test_a_gift_charges_the_sender_and_fills_the_receivers_bag_with_the_sender_named(): void
    {
        $sender = $this->makeUser(['coin_balance' => 1000]);
        $receiver = $this->makeUser(['coin_balance' => 5]);
        $ware = $this->ware(4, 100);

        $response = app(MallService::class)->sendWare($sender, $ware->id, $receiver->id, 1);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(900, $this->coinBalance($sender->id));
        $this->assertSame(5, $this->coinBalance($receiver->id), 'the receiver pays nothing');
        $this->assertSame(0, Pack::query()->where('user_id', $sender->id)->count());
        $pack = Pack::query()->where('user_id', $receiver->id)->where('target_id', $ware->id)->sole();
        $this->assertSame($sender->id, (int) $pack->sender_id);
        $this->assertSame('send-ware', $pack->receive_type);
        $this->assertNull($pack->expire, 'the clock starts when the receiver first uses it');
    }

    public function test_a_second_purchase_adds_to_the_first_instead_of_writing_a_second_pack(): void
    {
        $buyer = $this->makeUser(['coin_balance' => 1000]);
        $ware = $this->ware(4, 100);

        app(MallService::class)->buyWares($buyer, $ware->id, 1);
        app(MallService::class)->buyWares($buyer, $ware->id, 1);

        $pack = Pack::query()->where('target_id', $ware->id)->sole();
        $this->assertSame(2, (int) $pack->num);
        $this->assertSame(14, (int) $pack->days);
        $this->assertSame(800, $this->coinBalance($buyer->id));
        $this->assertSame(2, DB::table('user_coin_logs')->where('user_id', $buyer->id)->count());
    }

    public function test_the_buyer_who_cannot_pay_is_refused_with_nothing_written(): void
    {
        $buyer = $this->makeUser(['coin_balance' => 50]);
        $ware = $this->ware(4, 100);

        $response = app(MallService::class)->buyWares($buyer, $ware->id, 1);

        $this->assertNotSame(200, $response->getStatusCode());
        $this->assertSame(50, $this->coinBalance($buyer->id));
        $this->assertSame(0, Pack::query()->where('target_id', $ware->id)->count());
        $this->assertSame(0, DB::table('user_coin_logs')->where('user_id', $buyer->id)->count());
    }
}
