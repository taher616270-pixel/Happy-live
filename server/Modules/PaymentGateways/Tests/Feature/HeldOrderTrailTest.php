<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Feature;

use App\Models\NotificationTemplate;
use App\Models\User;
use App\Services\Notifications\Notifier;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\PaymentGateways\Database\UpgradeTasks\MakeTheHeldOrderNoticeMandatory;
use Modules\PaymentGateways\Services\HeldOrderDelivery;
use Modules\Wallet\Entities\CoinLog;
use Tests\TestCase;

/**
 * Every press of "Deliver" on a held order leaves one permanent row (f_payment_gateways__held_order_log) in the credit's own transaction, and the
 * buyer is told after the commit. The fixtures build the held shape (status 0 + balance_ceiling) and a buyer at the ceiling.
 */
final class HeldOrderTrailTest extends TestCase
{
    use DatabaseTransactions;

    private const CEILING = 9_000_000_000_000_000;

    /** @var list<array{event:string,to:mixed,vars:array}> what the buyer was told (the real notifier, its delivery recorded instead of sent) */
    private array $told = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->told = [];
        $told = &$this->told;
        $this->app->instance(Notifier::class, new class($told) extends Notifier {
            public function __construct(private array &$told) {}

            public function deliver(string $event, mixed $to, array $vars = [], array $opts = []): array
            {
                $this->told[] = ['event' => $event, 'to' => $to, 'vars' => $vars];

                return ['push' => 1, 'in_app' => 1, 'panel' => 0, 'email' => 0, 'skipped' => null];
            }
        });
    }

    private function buyer(int $balance): User
    {
        return User::withoutEvents(fn () => User::create([
            'name' => 'heldlog-' . Str::random(6), 'email' => Str::uuid() . '@example.test', 'uid' => (string) random_int(1_000_000, 9_999_999), 'coin_balance' => $balance,
        ]));
    }

    private function held(User $buyer, int $coins = 5000): CoinLog
    {
        return CoinLog::create([
            'obtained_coins' => $coins, 'user_id' => $buyer->id, 'user_type' => User::class, 'method' => 'stripe', 'donor_id' => 0, 'donor_type' => 0,
            'status' => 0, 'trx' => 'heldlog-' . Str::random(12), 'paid_usd' => 10, 'pending_reason' => HeldOrderDelivery::REASON,
        ]);
    }

    private function balance(User $u): int
    {
        return (int) DB::table('users')->where('id', $u->id)->value('coin_balance');
    }

    private function trail(int $coinLogId): array
    {
        return DB::table(HeldOrderDelivery::LOG_TABLE)->where('coin_log_id', $coinLogId)->orderBy('id')->get()->map(fn ($r) => (array) $r)->all();
    }

    public function test_a_delivered_press_leaves_an_ok_row_with_who_how_much_and_when(): void
    {
        $buyer = $this->buyer(100);
        $row = $this->held($buyer, 5000);

        $this->assertSame(HeldOrderDelivery::DELIVERED, app(HeldOrderDelivery::class)->deliver((int) $row->id, 77));

        $trail = $this->trail((int) $row->id);
        $this->assertCount(1, $trail);
        $this->assertSame(['ok', null, 77, 5000], [$trail[0]['result'], $trail[0]['reason'], (int) $trail[0]['admin_id'], (int) $trail[0]['coins']]);
        $this->assertNotNull($trail[0]['created_at']);
        $this->assertSame(5100, $this->balance($buyer));
    }

    public function test_a_buyer_still_at_the_ceiling_leaves_a_failed_row_and_nothing_else(): void
    {
        $buyer = $this->buyer(self::CEILING - 1);
        $row = $this->held($buyer);

        $this->assertSame(HeldOrderDelivery::STILL_FULL, app(HeldOrderDelivery::class)->deliver((int) $row->id, 77));

        $trail = $this->trail((int) $row->id);
        $this->assertCount(1, $trail);
        $this->assertSame(['failed', 'buyer_at_ceiling', 5000], [$trail[0]['result'], $trail[0]['reason'], (int) $trail[0]['coins']]);
        $this->assertSame(self::CEILING - 1, $this->balance($buyer));
        $this->assertSame([], $this->told, 'nothing was delivered, so nobody is told');
    }

    public function test_two_presses_credit_once_and_leave_two_rows_ok_then_already_released(): void
    {
        $buyer = $this->buyer(0);
        $row = $this->held($buyer);

        $this->assertSame(HeldOrderDelivery::DELIVERED, app(HeldOrderDelivery::class)->deliver((int) $row->id, 1));
        $this->assertSame(HeldOrderDelivery::NOT_HELD, app(HeldOrderDelivery::class)->deliver((int) $row->id, 2));

        $this->assertSame(5000, $this->balance($buyer), 'one credit');
        $this->assertSame(1, DB::table('user_coin_logs')->where('user_id', $buyer->id)->count());
        $trail = $this->trail((int) $row->id);
        $this->assertSame(['ok', 'already_released'], array_column($trail, 'result'));
        $this->assertSame([1, 2], array_map('intval', array_column($trail, 'admin_id')));
        $this->assertSame(0, (int) $trail[1]['coins'], 'the second press moved nothing');
        $this->assertCount(1, $this->told, 'told once, not twice');
    }

    public function test_a_press_on_a_row_that_is_not_there_is_still_a_row_of_the_trail(): void
    {
        $this->assertSame(HeldOrderDelivery::NOT_HELD, app(HeldOrderDelivery::class)->deliver(987654321, 5));

        $trail = $this->trail(987654321);
        $this->assertSame(['already_released', 'no_order'], [$trail[0]['result'], $trail[0]['reason']]);
    }

    public function test_when_the_trail_row_cannot_be_written_the_credit_is_rolled_back_and_a_failed_row_remains(): void
    {
        $buyer = $this->buyer(0);
        $row = $this->held($buyer);
        $service = new class extends HeldOrderDelivery {
            protected function trail(int $coinLogId, ?int $adminId, int $coins, string $logResult, ?string $reason, string $answer): string
            {
                if ($logResult === self::LOG_OK) {
                    throw new \RuntimeException('the trail write failed');
                }

                return parent::trail($coinLogId, $adminId, $coins, $logResult, $reason, $answer);
            }
        };

        $this->assertSame(HeldOrderDelivery::FAILED, $service->deliver((int) $row->id, 9));

        $this->assertSame(0, $this->balance($buyer), 'no coins without their row');
        $this->assertSame(0, DB::table('user_coin_logs')->where('user_id', $buyer->id)->count());
        $fresh = $row->fresh();
        $this->assertSame(0, (int) $fresh->status, 'the order is still held');
        $this->assertSame(HeldOrderDelivery::REASON, $fresh->pending_reason);
        $trail = $this->trail((int) $row->id);
        $this->assertCount(1, $trail);
        $this->assertSame(['failed', 'exception', 9], [$trail[0]['result'], $trail[0]['reason'], (int) $trail[0]['admin_id']]);
        $this->assertSame([], $this->told);
    }

    /** the held-order notice rides the recharge type: a type is mandatory only when EVERY event of it is, so this one must say it, or the user could switch the confirmation off */
    public function test_the_held_order_notice_declares_the_recharge_type_mandatory(): void
    {
        $manifest = json_decode((string) file_get_contents(base_path('Modules/PaymentGateways/feature.json')), true);
        $events = array_values(array_filter($manifest['slots']['notification_types'], fn (array $e) => $e['key'] === 'payment_gateways.held_order_delivered'));

        $this->assertCount(1, $events);
        $this->assertSame('wallet_recharge', $events[0]['type']);
        $this->assertTrue($events[0]['mandatory'] ?? false);
    }

    /** the row planted by 1.10.156 without it is set once; the planter never rewrites a row that exists. A row of another feature or another key stays as it is */
    public function test_the_upgrade_task_makes_the_old_held_order_row_mandatory_and_touches_no_other(): void
    {
        $mk = fn (string $key, string $slug) => NotificationTemplate::query()->create([
            'key' => $key, 'audience' => 'user', 'feature_slug' => $slug, 'channels' => 'in_app', 'title' => 't', 'body' => 'b', 'variables' => '',
            'type_key' => 'wallet_recharge', 'enabled' => true, 'mandatory' => false, 'editable' => true, 'sort' => 0,
        ]);
        NotificationTemplate::query()->where('key', 'payment_gateways.held_order_delivered')->delete();
        $held = $mk('payment_gateways.held_order_delivered', 'payment_gateways');
        $other = $mk('payment_gateways.other_probe', 'payment_gateways');
        $foreign = $mk('wallet.held_order_delivered', 'wallet');

        $this->assertSame(1, (new MakeTheHeldOrderNoticeMandatory)->run());
        $this->assertSame(0, (new MakeTheHeldOrderNoticeMandatory)->run());

        $this->assertTrue((bool) $held->fresh()->mandatory);
        $this->assertFalse((bool) $other->fresh()->mandatory);
        $this->assertFalse((bool) $foreign->fresh()->mandatory);
    }

    public function test_the_buyer_is_told_with_the_coins_of_the_order_and_a_failing_notice_never_undoes_the_credit(): void
    {
        $buyer = $this->buyer(0);
        $row = $this->held($buyer, 12345);
        // the buyer's id and the order's id must differ, or a notice sent to the wrong one would look right
        while ((int) $row->id === (int) $buyer->id) {
            $row = $this->held($buyer, 12345);
        }

        app(HeldOrderDelivery::class)->deliver((int) $row->id, 1);

        $this->assertSame([['event' => 'payment_gateways.held_order_delivered', 'to' => (int) $buyer->id, 'vars' => ['coins' => '12,345']]], $this->told);

        $this->app->instance(Notifier::class, new class extends Notifier {
            public function __construct() {}

            public function deliver(string $event, mixed $to, array $vars = [], array $opts = []): array
            {
                throw new \RuntimeException('push is down');
            }
        });
        $other = $this->buyer(0);
        $second = $this->held($other, 300);

        $this->assertSame(HeldOrderDelivery::DELIVERED, app(HeldOrderDelivery::class)->deliver((int) $second->id, 1));
        $this->assertSame(300, $this->balance($other));
    }

    public function test_a_throw_after_the_commit_is_still_a_delivery_not_a_failure(): void
    {
        $buyer = $this->buyer(0);
        $row = $this->held($buyer, 5000);
        // an unguarded callback of the commit throws once the credit is committed (the case AfterCommit describes)
        CoinLog::updated(function () {
            DB::afterCommit(function () {
                throw new \RuntimeException('some other listener of the commit is down');
            });
        });

        $answer = app(HeldOrderDelivery::class)->deliver((int) $row->id, 7);

        $this->assertSame(5000, $this->balance($buyer), 'the coins were added');
        $this->assertSame(1, (int) $row->fresh()->status);
        $this->assertSame(HeldOrderDelivery::DELIVERED, $answer, 'so the answer is a delivery');
        $this->assertSame(['ok'], array_column($this->trail((int) $row->id), 'result'), 'one row for the press, never ok and failed');
        $this->assertCount(1, $this->told, 'and the buyer is told');
    }

    public function test_an_order_that_is_neither_delivered_nor_held_any_more_is_failed_not_delivered(): void
    {
        // an order whose owner class does not exist cannot be credited: the callback refuses it and logs critical; the row is then read as no longer held
        $buyer = $this->buyer(0);
        $row = $this->held($buyer, 5000);
        DB::table('coin_logs')->where('id', $row->id)->update(['user_type' => 'Nope\\MissingOwner']);
        $armed = false;
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Log\Events\MessageLogged::class, function ($e) use (&$armed) {
            if ($e->level === 'critical' && str_contains((string) $e->message, 'no owner to credit')) {
                $armed = true;
            }
        });
        CoinLog::retrieved(function (CoinLog $m) use (&$armed) {
            if ($armed) {
                $m->pending_reason = null;
            }
        });

        $this->assertSame(HeldOrderDelivery::FAILED, app(HeldOrderDelivery::class)->deliver((int) $row->id, 3));

        $trail = $this->trail((int) $row->id);
        $this->assertSame(['failed', 'not_delivered'], [$trail[0]['result'], $trail[0]['reason']]);
        $this->assertSame(0, $this->balance($buyer));
        $this->assertSame([], $this->told);
    }

    public function test_a_shipping_agency_order_is_delivered_without_telling_the_user_who_has_its_id(): void
    {
        // a user who has the agency's id: a notice that does not check the owner's kind would reach him
        $sameId = $this->buyer(0);
        $agencyId = (int) $sameId->id;
        DB::table('agencies')->where('id', $agencyId)->delete();
        DB::table('agencies')->insert([
            'id' => $agencyId, 'name' => 'HO-' . Str::random(6), 'type' => 2, 'coins' => 100, 'is_frozen' => 0, 'app_owner_id' => null,
            'deleted_at' => null, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $row = CoinLog::create([
            'obtained_coins' => 700, 'user_id' => $agencyId, 'user_type' => \Modules\PaymentGateways\Entities\ShippingAgency::class, 'method' => 'stripe', 'donor_id' => 0, 'donor_type' => 0,
            'status' => 0, 'trx' => 'heldlog-' . Str::random(12), 'paid_usd' => 7, 'pending_reason' => HeldOrderDelivery::REASON,
        ]);

        $this->assertSame(HeldOrderDelivery::DELIVERED, app(HeldOrderDelivery::class)->deliver((int) $row->id, 4));

        $this->assertSame(800, (int) DB::table('agencies')->where('id', $agencyId)->value('coins'));
        $this->assertSame(['ok'], array_column($this->trail((int) $row->id), 'result'));
        $this->assertSame([], $this->told, 'an agency is not a user: nobody is told');
    }

    public function test_the_notice_is_declared_with_arabic_and_english_text_that_say_it_was_held_and_delivered(): void
    {
        $manifest = json_decode((string) file_get_contents(base_path('Modules/PaymentGateways/feature.json')), true, 512, JSON_THROW_ON_ERROR);
        $types = collect($manifest['slots']['notification_types'])->keyBy('key');
        $def = $types[HeldOrderDelivery::NOTICE];

        $this->assertSame('user', $def['audience']);
        $this->assertContains('push', $def['channels']);
        $this->assertSame(['coins'], $def['variables']);
        foreach (['en', 'ar'] as $lang) {
            $this->assertStringContainsString('{coins}', $def['texts'][$lang]['body']);
            $this->assertNotSame('', $def['texts'][$lang]['title']);
        }
        $this->assertStringContainsString('held', $def['texts']['en']['body']);
        $this->assertStringContainsString('محجوز', $def['texts']['ar']['body']);
        $this->assertContains(HeldOrderDelivery::LOG_TABLE, $manifest['slots']['data']['tables']);
    }
}
