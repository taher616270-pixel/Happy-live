<?php

namespace Modules\Gifts\Tests\Feature;

use Modules\Gifts\Exceptions\GiftNotSendableException;
use App\Models\User;
use Modules\Gifts\Support\GiftLedger\GiftLedger;
use Modules\Gifts\Support\Gifts\EmptyQuery;
use Modules\Gifts\Support\Gifts\FeedGifts;
use Modules\Gifts\Support\Gifts\GiftBag;
use Modules\Gifts\Support\Gifts\GiftCatalogue;
use Illuminate\Support\Facades\DB;
use Modules\Gifts\Entities\Gift;
use Modules\Gifts\Entities\GiftLog;
use Modules\Gifts\Entities\UserGift;
use Modules\Gifts\Selectables\Gifts as GiftPicker;
use Modules\Gifts\Services\EloquentFeedGifts;
use Modules\Gifts\Tests\Support\CleansCommittedGiftRows;
use Tests\TestCase;
use Modules\Gifts\Support\GiftLedger\LedgerNames;

/**
 * What the OTHER features ask of the gifts feature goes through four ports and never through a gift class: the catalogue (a gift by
 * id, the model class for a relation, the panel picker), the bag (a prize that is a gift), the feed send (a gift on a moment or a reel)
 * and the ledger's read-only query. Each has a real answer from the gifts feature and a Null answer for a server without it.
 */
class GiftPortsForOtherFeaturesTest extends TestCase
{
    use CleansCommittedGiftRows;

    /** @var list<int> */
    private array $gifts = [];

    /** @var list<int> */
    private array $users = [];

    protected function setUp(): void
    {
        parent::setUp();
        \App\Support\FeatureCalls::register('gift_place.moment', 'moment', fn (): array => ['id_column' => 'moent_id']);
        \App\Support\FeatureCalls::register('gift_place.reel', 'reels', fn (): array => ['id_column' => 'real_id']);
    }

    protected function tearDown(): void
    {
        DB::table('user_gifts')->whereIn('user_id', $this->users)->delete();
        DB::table('users')->whereIn('id', $this->users)->delete();
        DB::table('gifts')->whereIn('id', $this->gifts)->delete();
        parent::tearDown();
    }

    private function gift(array $attrs = []): Gift
    {
        $g = Gift::factory()->create($attrs + ['name' => 'QA-PORTS-' . uniqid(), 'price' => 10, 'type' => 1, 'vip_level' => 0, 'enable' => 1]);
        $this->gifts[] = $g->id;

        return $g;
    }

    private function user(): User
    {
        $u = User::factory()->create(['notification_id' => null]);
        $this->users[] = $u->id;

        return $u;
    }

    public function test_the_gifts_feature_answers_every_port(): void
    {
        $this->assertInstanceOf(\Modules\Gifts\Services\EloquentGiftCatalogue::class, app(GiftCatalogue::class));
        $this->assertInstanceOf(\Modules\Gifts\Services\EloquentGiftBag::class, app(GiftBag::class));
        $this->assertInstanceOf(EloquentFeedGifts::class, app(FeedGifts::class));
        $this->assertInstanceOf(\Modules\Gifts\Services\EloquentGiftLedger::class, app(GiftLedger::class));
    }

    public function test_the_catalogue_finds_a_gift_and_names_the_classes_a_relation_and_a_form_need(): void
    {
        $a = $this->gift();
        $b = $this->gift();
        $catalogue = app(GiftCatalogue::class);

        $this->assertTrue($catalogue->installed());
        $this->assertSame(Gift::class, $catalogue->modelClass());
        $this->assertSame(GiftPicker::class, $catalogue->selectableClass());
        $this->assertSame($a->id, $catalogue->find($a->id)->id);
        $this->assertNull($catalogue->find(99999999));

        $many = $catalogue->findMany([$b->id, $a->id, $a->id, 99999999]);
        $this->assertSame([$a->id, $b->id], $many->keys()->sort()->values()->all(), 'keyed by id, once each, the missing one absent');
        $this->assertTrue($catalogue->query()->where('id', $a->id)->exists());
    }

    public function test_the_bag_port_puts_gifts_in_user_bags_in_one_insert_and_does_nothing_for_nothing(): void
    {
        $gift = $this->gift();
        $u1 = $this->user();
        $u2 = $this->user();
        $now = now();

        app(GiftBag::class)->grant([
            ['user_id' => $u1->id, 'gift_id' => $gift->id, 'quantity' => 3, 'expire' => 0, 'created_at' => $now, 'updated_at' => $now],
            ['user_id' => $u2->id, 'gift_id' => $gift->id, 'quantity' => 1, 'expire' => 7, 'created_at' => $now, 'updated_at' => $now],
        ]);
        app(GiftBag::class)->grant([]);

        $this->assertSame([3, 1], UserGift::whereIn('user_id', [$u1->id, $u2->id])->orderBy('user_id')->pluck('quantity')->map(fn ($q) => (int) $q)->all());
        $this->assertSame(7, (int) UserGift::where('user_id', $u2->id)->value('expire'));
    }

    public function test_the_feed_port_finds_a_gift_on_or_off_and_hands_the_lucky_type_back_for_the_caller_to_refuse(): void
    {
        $on = $this->gift();
        $off = $this->gift(['enable' => 0]);
        $lucky = $this->gift(['type' => 6]);
        $port = app(FeedGifts::class);

        $this->assertSame($on->id, $port->find($on->id)->id);
        $this->assertSame($off->id, $port->find($off->id)->id, 'a switched-off gift is found: its bag units stay sendable, the charge refuses it for coins');
        $this->assertSame(0, (int) $port->find($off->id)->enable);
        $this->assertNull($port->find(99999999));
        $this->assertSame(6, (int) $port->find($lucky->id)->type, 'the lucky type is the caller\'s to refuse, as it always was');
    }

    public function test_the_feed_port_pays_a_moment_gift_in_one_transaction_and_writes_the_post_row_between_the_charge_and_the_ledger(): void
    {
        \Illuminate\Support\Facades\Queue::fake();
        $gift = $this->gift(['price' => 40]);
        $sender = $this->user();
        $author = $this->user();
        DB::table('users')->where('id', $sender->id)->update(['coin_balance' => 1000]);
        $sender->refresh();
        $order = [];
        $momentId = DB::table('moment')->insertGetId(['user_id' => $author->id, 'description' => 'QA-MOMENT', 'created_at' => now(), 'updated_at' => now()]);

        app(FeedGifts::class)->send(
            $sender,
            app(FeedGifts::class)->find($gift->id),
            2,
            null,
            $author,
            'moment',
            $momentId,
            function (?string $source) use (&$order, $sender) {
                $order[] = 'row:' . (int) DB::table('users')->where('id', $sender->id)->value('coin_balance');
            },
            function () use (&$order) {
                $order[] = 'notify';
            },
            'port test notify failed',
        );

        $this->assertSame(920, (int) DB::table('users')->where('id', $sender->id)->value('coin_balance'), '2 x 40 charged');
        $this->assertSame(['row:920', 'notify'], $order, 'the post row runs after the charge, the notification after the commit');
        $row = GiftLog::where('sender_id', $sender->id)->first();
        $this->assertSame($author->id, (int) $row->receiver_id);
        $this->assertSame($momentId, (int) $row->moent_id, 'a moment row carries the moment id');
        $this->assertSame('80.00', (string) $row->giftPrice);

        DB::table('gift_logs')->where('sender_id', $sender->id)->delete();
    }

    public function test_the_feed_port_refuses_what_the_sender_cannot_pay_with_the_base_exception(): void
    {
        \Illuminate\Support\Facades\Queue::fake();
        $gift = $this->gift(['price' => 500]);
        $sender = $this->user();
        DB::table('users')->where('id', $sender->id)->update(['coin_balance' => 10]);
        $sender->refresh();

        $this->expectException(\Modules\Wallet\Exceptions\NotInfMoneyException::class);
        try {
            app(FeedGifts::class)->send($sender, app(FeedGifts::class)->find($gift->id), 1, null, $this->user(), 'reel', 5, fn () => null, fn () => null, 'x');
        } finally {
            $this->assertSame(10, (int) DB::table('users')->where('id', $sender->id)->value('coin_balance'));
        }
    }

    public function test_the_ledger_query_reads_the_ledger_and_the_null_ledger_answers_nothing_without_sql(): void
    {
        $sender = $this->user();
        $receiver = $this->user();
        DB::table('gift_logs')->insert([
            'giftId' => 1, 'giftName' => 'g', 'giftNum' => 1, 'giftPrice' => 25, 'sender_id' => $sender->id, 'receiver_id' => $receiver->id,
            LedgerNames::OWNER_COLUMN => 0, 'app_profit_coins' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $real = app(GiftLedger::class)->logs()->where('receiver_id', $receiver->id);
        $this->assertSame(25, (int) $real->sum('giftPrice'));
        $this->assertSame($sender->id, (int) $real->first()->sender_id);

        $queries = [];
        DB::listen(function ($q) use (&$queries) {
            $queries[] = $q->sql;
        });
        $null = new EmptyQuery();
        $this->assertInstanceOf(EmptyQuery::class, $null);
        $this->assertSame(0, $null->where('receiver_id', 1)->whereBetween('created_at', [now()->subDay(), now()])->sum('giftPrice'));
        $this->assertCount(0, $null->selectRaw('x')->groupBy('y')->get());
        $this->assertNull($null->first());
        $this->assertFalse($null->exists());
        $this->assertSame(0, $null->paginate(10)->total());
        $this->assertSame([], $queries, 'no SQL was sent');

        DB::table('gift_logs')->where('sender_id', $sender->id)->delete();
    }
}
