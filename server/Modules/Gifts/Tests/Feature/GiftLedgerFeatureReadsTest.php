<?php

namespace Modules\Gifts\Tests\Feature;

use App\Models\User;
use Modules\Gifts\Support\GiftLedger\GiftLedger;
use Modules\Gifts\Support\Gifts\DemoGifts;
use Modules\Gifts\Support\Gifts\Rows;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Gifts\Entities\Gift;
use Modules\Gifts\Entities\GiftLog;
use Modules\Gifts\Repositories\GiftLogRepository;
use Modules\Gifts\Services\EloquentDemoGifts;
use Modules\Gifts\Tests\Support\CleansCommittedGiftRows;
use Tests\TestCase;
use Modules\Gifts\Support\GiftLedger\LedgerNames;

/**
 * The agencies, the host cards and the places read the gift ledger through GiftLedger (what GiftLogRepository answered to them before) and
 * the demo seeder sends through DemoGifts; every feature reaches the gift rows through Rows. Real answers equal the repository's, and with
 * the gifts switched off the calls answer the caller's default.
 */
class GiftLedgerFeatureReadsTest extends TestCase
{
    use CleansCommittedGiftRows;

    /** @var list<int> */
    private array $users = [];

    protected function tearDown(): void
    {
        DB::table('users')->whereIn('id', $this->users)->delete();
        parent::tearDown();
    }

    private function user(array $attrs = []): User
    {
        $u = User::factory()->create($attrs + ['notification_id' => null]);
        $this->users[] = $u->id;

        return $u;
    }

    private function log(int $sender, int $receiver, int $price, array $extra = []): void
    {
        DB::table('gift_logs')->insert($extra + [
            'giftId' => 0, 'giftName' => '_', LedgerNames::OWNER_COLUMN => 7, 'giftNum' => 1, 'giftPrice' => $price, 'receiver_obtain' => $price / 2, 'sender_id' => $sender,
            'receiver_id' => $receiver, 'agency_id' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_the_ledger_answers_the_reads_the_repository_answered_before(): void
    {
        $a = $this->user();
        $b = $this->user();
        $c = $this->user();
        $this->log($a->id, $c->id, 100, [LedgerNames::OWNER_COLUMN => 991122]);
        $this->log($b->id, $c->id, 300, [LedgerNames::OWNER_COLUMN => 991122]);
        $this->log($b->id, $c->id, 50, ['agency_id' => 55, LedgerNames::OWNER_COLUMN => 991122]);
        $ledger = app(GiftLedger::class);
        $repo = new GiftLogRepository();
        $from = Carbon::now()->startOfDay();
        $to = Carbon::now()->endOfDay();

        $this->assertSame(225.0, $ledger->receivedObtainToday($c->id), 'half of 450');
        $this->assertSame((float) $repo->sumGiftPriceByReceiver($c->id, $from, $to, $from->toDateString()), $ledger->receivedPriceOnDay($c->id, $from, $to, $from->toDateString()));
        $this->assertSame(450.0, $ledger->receivedPriceOnDay($c->id, $from, $to, $from->toDateString()));
        $this->assertSame(450.0, $ledger->receivedPriceThisMonth([$c->id]));
        $this->assertSame(0.0, $ledger->receivedPriceThisMonth([]));
        $this->assertSame((int) $c->id, (int) $ledger->receivedOnDay($c->id, now()->toDateString())->receiver_id);
        $this->assertSame(450.0, (float) $ledger->receivedOnDay($c->id, now()->toDateString())->total);
        $this->assertSame(50.0, (float) $ledger->receivedPerDay($c->id, 55, $from, $to)->sum('diamonds'), 'only the rows of that agency');

        $board = $ledger->agencyBoard('sender', $from, $to, 55, 10, 1);
        $this->assertSame(1, $board->total());
        $this->assertSame((int) $b->id, (int) $board->items()[0]->sender_id);
        $this->assertSame(50.0, (float) $board->items()[0]->exp);
        $this->assertSame((int) $repo->getByAgency('receiver', $from, $to, 55, 'receiver_id', 10, 1)->total(), $ledger->agencyBoard('receiver', $from, $to, 55, 10, 1)->total());
    }

    public function test_an_unknown_side_of_the_agency_board_is_refused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        app(GiftLedger::class)->agencyBoard('owner; drop table users', now(), now(), 1, 10, 1);
    }

    public function test_with_the_gifts_switched_off_the_ledger_calls_answer_the_callers_default(): void
    {
        $this->assertTrue(\App\Support\FeatureCalls::has('gift_ledger.logs'));
        \App\Models\AppFeature::query()->updateOrCreate(['slug' => 'gifts'], ['status' => 0, 'name' => 'gifts']);
        \Illuminate\Support\Facades\Cache::forget('app_feature_status_gifts');
        try {
            $this->assertFalse(\App\Support\FeatureCalls::has('gift_ledger.logs'));
            $this->assertSame('default', \App\Support\FeatureCalls::call('gift_ledger.logs', 'default'));
        } finally {
            \App\Models\AppFeature::query()->updateOrCreate(['slug' => 'gifts'], ['status' => 1, 'name' => 'gifts']);
            \Illuminate\Support\Facades\Cache::forget('app_feature_status_gifts');
        }
    }

    public function test_rows_are_the_real_queries_with_the_gifts(): void
    {
        $this->assertSame(GiftLog::class, Rows::logModel());
        $this->assertSame(Gift::class, Rows::giftModel());
        $this->assertTrue(Rows::installed());
        $this->assertInstanceOf(\Illuminate\Database\Eloquent\Builder::class, Rows::logs());
        $this->assertInstanceOf(\Illuminate\Database\Eloquent\Builder::class, Rows::gifts());
    }

    public function test_the_rows_queries_read_and_refuse_every_write(): void
    {
        $a = $this->user();
        $b = $this->user();
        $this->log($a->id, $b->id, 10, [LedgerNames::OWNER_COLUMN => 991133]);

        $read = Rows::logs()->where('receiver_id', $b->id)->where(LedgerNames::OWNER_COLUMN, 991133);
        $this->assertInstanceOf(\Modules\Gifts\Support\Gifts\ReadOnlyBuilder::class, $read, 'a chain stays read-only');
        $this->assertSame(1, $read->count());
        $this->assertSame(10.0, (float) $read->sum('giftPrice'));
        $this->assertInstanceOf(\Illuminate\Database\Eloquent\Builder::class, $read, 'a typed Builder parameter still takes it');

        foreach ([
            'create' => fn ($q) => $q->create(['giftId' => 0]),
            'update' => fn ($q) => $q->update(['is_finished' => 1]),
            'delete' => fn ($q) => $q->delete(),
            'insert' => fn ($q) => $q->insert(['giftId' => 0]),
            'increment' => fn ($q) => $q->increment('giftNum'),
            'updateOrCreate' => fn ($q) => $q->updateOrCreate(['giftId' => 0], ['giftNum' => 1]),
            'forceDelete' => fn ($q) => $q->forceDelete(),
            'gifts update' => fn ($q) => Rows::gifts()->where('id', 1)->update(['price' => 0]),
        ] as $name => $write) {
            try {
                $write(Rows::logs()->where('receiver_id', $b->id));
                $this->fail("{$name} went through a read-only query");
            } catch (\LogicException $e) {
                $this->assertStringContainsString('read-only', $e->getMessage(), $name);
            }
        }

        $this->assertSame(1, DB::table('gift_logs')->where('receiver_id', $b->id)->where(LedgerNames::OWNER_COLUMN, 991133)->count(), 'nothing was written or deleted');
    }

    public function test_the_demo_port_has_a_real_answer(): void
    {
        $this->assertInstanceOf(EloquentDemoGifts::class, app(DemoGifts::class));
    }
}
