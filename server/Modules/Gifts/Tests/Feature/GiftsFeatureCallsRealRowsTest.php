<?php

declare(strict_types=1);

namespace Modules\Gifts\Tests\Feature;

use Modules\Gifts\Repositories\GiftLogRepository;
use Modules\Gifts\Entities\Gift;
use Modules\Gifts\Entities\GiftLog;
use App\Models\User;
use Modules\Gifts\Providers\GiftsServiceProvider;
use App\Support\FeatureCalls;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Gifts\Support\GiftLedger\LedgerNames;
use Tests\TestCase;

/**
 * #1270 (W6 U1): "gifts.supporters" (a receiver's top senders) through FeatureCalls. These run the REAL registrations of
 * GiftsServiceProvider (no fakes, no flush) on real gift_logs rows and compare with what UserService::supporter used to compute inline.
 */
final class GiftsFeatureCallsRealRowsTest extends TestCase
{
    use DatabaseTransactions;

    private Gift $gift;
    private User $s1;
    private User $s2;
    private User $s3;
    private User $receiver;
    private int $place;

    protected function setUp(): void
    {
        parent::setUp();
        // the provider's own registration (same owner re-registers freely): no fakes, no flush
        GiftsServiceProvider::registerFeatureCalls();
        [$this->s1, $this->s2, $this->s3, $this->receiver] = User::factory()->count(4)->create()->all();
        $this->gift = Gift::create(['name' => 'rs', 'e_name' => 'rs', 'price' => 10, 'type' => 1]);
        $this->place = random_int(800_000_000, 900_000_000);
    }

    private function log(array $o): void
    {
        GiftLog::create($o + [
            'giftId' => $this->gift->id, 'giftName' => 'rs', 'giftNum' => 1, 'giftPrice' => 10, 'sender_id' => $this->s1->id, 'receiver_id' => $this->receiver->id,
            LedgerNames::OWNER_COLUMN => 900, LedgerNames::PLACE_COLUMN => $this->place, 'agency_id' => null, 'app_profit_coins' => 0,
            'created_at' => '2026-03-10 10:00:00', 'updated_at' => '2026-03-10 10:00:00',
        ]);
    }

    public function test_the_registrations_are_the_gifts_features(): void
    {
        $this->assertTrue(\App\Support\UserPayload::has('top_supporters'));
    }

    public function test_supporters_are_the_receivers_top_senders_with_users_loaded(): void
    {
        $this->log(['giftPrice' => 10, 'sender_id' => $this->s1->id]);
        $this->log(['giftPrice' => 15, 'sender_id' => $this->s1->id]);
        $this->log(['giftPrice' => 20, 'sender_id' => $this->s2->id]);
        $this->log(['giftPrice' => 500, 'sender_id' => $this->s3->id, 'receiver_id' => $this->s2->id]); // another receiver

        $rows = \App\Support\UserPayload::value(null, 'top_supporters', $this->receiver->id, collect());

        $this->assertSame([$this->s1->id, $this->s2->id], $rows->pluck('sender_id')->all());
        $this->assertEquals([25, 20], $rows->pluck('total')->all());
        $this->assertTrue($rows->first()->relationLoaded('sender'));
        $this->assertTrue($rows->first()->sender->relationLoaded('profile'));
        $this->assertTrue($rows->first()->relationLoaded('receiver'));
        $old = app(GiftLogRepository::class)->getByUserId($this->receiver->id);
        $this->assertEquals($old->pluck('total', 'sender_id')->all(), $rows->pluck('total', 'sender_id')->all());
        $this->assertCount(0, \App\Support\UserPayload::value(null, 'top_supporters', 987654321, collect()));
    }

    public function test_supporters_keep_the_top_twenty_only(): void
    {
        foreach (User::factory()->count(22)->create() as $i => $sender) {
            $this->log(['giftPrice' => 100 + $i, 'sender_id' => $sender->id]);
        }

        $rows = \App\Support\UserPayload::value(null, 'top_supporters', $this->receiver->id, collect());

        $this->assertCount(20, $rows);
        $this->assertEquals(range(121, 102), $rows->pluck('total')->map(fn ($t) => (int) $t)->all());
    }
}
