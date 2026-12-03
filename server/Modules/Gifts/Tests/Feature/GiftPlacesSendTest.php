<?php

declare(strict_types=1);

namespace Modules\Gifts\Tests\Feature;

use App\Models\User;
use App\Support\FeatureCalls;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Modules\Gifts\Entities\Gift;
use Modules\Gifts\Enums\GiftSourceType;
use Modules\Gifts\Events\GiftCredited;
use Modules\Gifts\Events\GiftSent;
use Modules\Gifts\Exceptions\GiftNotSendableException;
use Modules\Gifts\Services\GiftContext;
use Modules\Gifts\Services\SendGiftService;
use Modules\Gifts\Support\GiftLedger\LedgerNames;
use Modules\Gifts\Tests\Support\CleansCommittedGiftRows;
use Tests\TestCase;

/**
 * A gift is sent at a place, and the gifts know it as a kind and an id: what the ledger row books comes from what the place registered
 * (gift_place.<kind>), the place's own extra columns travel with the send, and a place nobody owns is refused. Two general events tell
 * the rest of the product about it.
 */
class GiftPlacesSendTest extends TestCase
{
    use CleansCommittedGiftRows;

    private function register(array $declared): void
    {
        FeatureCalls::register('gift_place.qa_place', 'gifts', fn () => $declared);
    }

    private function send(GiftContext $context, int $receivers = 2): array
    {
        $gift = Gift::factory()->create(['name' => 'QA-PLACE-GIFT', 'price' => 50, 'type' => 2]);
        $sender = User::factory()->create();
        $got = new EloquentCollection(User::factory()->count($receivers)->create()->all());

        $batch = DB::transaction(fn () => (new SendGiftService())->send($context, $gift, 3, $sender, $got));

        return [$batch, $sender, $got, DB::table('gift_logs')->where('giftId', $gift->id)->orderBy('receiver_id')->get()];
    }

    public function test_the_row_is_what_the_place_registered(): void
    {
        $this->register(['id_column' => 'real_id', 'batch_key_column' => LedgerNames::BATCH_KEY_COLUMN]);

        [$batch, , $got, $rows] = $this->send(GiftContext::at('qa_place', 41, []));

        $this->assertCount(2, $rows);
        foreach ($rows as $row) {
            $this->assertSame(41, (int) $row->real_id);
            $this->assertSame($batch, $row->{LedgerNames::BATCH_KEY_COLUMN});
            $this->assertSame(150.0, (float) $row->giftPrice);
            $this->assertNull($row->agency_id, 'a place that did not ask for attribution books none');
            $this->assertNull($row->moent_id);
        }
        $this->assertEqualsCanonicalizing($got->pluck('id')->all(), $rows->pluck('receiver_id')->map(fn ($id) => (int) $id)->all());
    }

    public function test_a_place_that_asks_for_attribution_gets_the_unit_price_and_the_receivers_agency(): void
    {
        $this->register(['id_column' => 'real_id', 'attribution' => true]);

        [, , , $rows] = $this->send(GiftContext::at('qa_place', 5, []));

        $this->assertCount(2, $rows);
        foreach ($rows as $row) {
            $this->assertSame(50.0, (float) $row->total);
            $this->assertSame(150.0, (float) $row->receiver_obtain);
        }
    }

    public function test_a_place_cannot_overwrite_a_money_column(): void
    {
        $this->register(['id_column' => 'real_id']);

        [, , , $rows] = $this->send(GiftContext::at('qa_place', 5, ['giftPrice' => 1, 'sender_id' => 99999]));

        $this->assertCount(2, $rows, 'both rows are written under the real sender');
        foreach ($rows as $row) {
            $this->assertSame(150.0, (float) $row->giftPrice);
            $this->assertNotSame(99999, (int) $row->sender_id);
        }
    }

    public function test_two_general_events_tell_what_was_sent_after_it_was_credited(): void
    {
        $this->register(['id_column' => 'real_id']);
        Event::fake([GiftCredited::class, GiftSent::class]);

        [$batch, $sender, $got] = $this->send(GiftContext::at('qa_place', 9, []));

        Event::assertDispatched(GiftCredited::class, fn (GiftCredited $e) => $e->kind === 'qa_place' && $e->placeId === 9 && (float) $e->total === 300.0);
        Event::assertDispatched(GiftSent::class, fn (GiftSent $e) => $e->kind === 'qa_place'
            && $e->placeId === 9
            && $e->senderId === $sender->id
            && $e->receiverIds === $got->pluck('id')->map(fn ($id) => (int) $id)->all()
            && $e->number === 3
            && (float) $e->total === 150.0
            && $e->batchKey === $batch);
    }

    public function test_a_gift_out_of_the_bag_credits_nothing_to_the_place(): void
    {
        $this->register(['id_column' => 'real_id']);
        Event::fake([GiftCredited::class, GiftSent::class]);

        $this->send(GiftContext::at('qa_place', 9, [], coinSource: GiftSourceType::GIFT));

        Event::assertNotDispatched(GiftCredited::class);
        Event::assertDispatched(GiftSent::class);
    }

    public function test_a_place_nobody_owns_is_refused_before_any_row_is_written(): void
    {
        $this->expectException(GiftNotSendableException::class);

        GiftContext::at('a_place_nobody_registered', 1);
    }

    public function test_a_kind_that_is_not_a_plain_word_is_refused(): void
    {
        $this->expectException(GiftNotSendableException::class);

        GiftContext::at('Bad Kind; DROP', 1);
    }
}
