<?php

declare(strict_types=1);

namespace Modules\Gifts\Tests\Feature;

use App\Models\AppFeature;
use App\Models\User;
use App\Support\FeatureCalls;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\DB;
use Modules\Gifts\Entities\Gift;
use Modules\Gifts\Services\GiftContext;
use Modules\Gifts\Services\SendGiftService;
use Modules\Gifts\Services\UpdateUserWhenSendGift;
use Modules\Gifts\Support\GiftLedger\LedgerNames;
use Modules\Gifts\Support\Gifts\GiftCatalogue;
use Modules\Gifts\Tests\Support\CleansCommittedGiftRows;
use Tests\TestCase;

/**
 * What the gifts tell the medals, with the medals' side faked (their own tests cover what they book): a sender's coins are told WITH the gift
 * they were spent on (a gift medal is about one gift), and a gift sent in a place, to anybody, is told with the place and the value its rows
 * carry (the place board's value), once, after the commit, never twice for a retried batch. The gifts also list the gifts a medal can be about.
 */
class GiftMedalsAreToldPerGiftAndPerPlaceTest extends TestCase
{
    use CleansCommittedGiftRows;

    /** @var list<array{0:int,1:float}> */
    private array $place = [];

    /** @var list<array{0:int,1:int,2:int}> */
    private array $sent = [];

    /** @var array<string, mixed> the registry as it was before the fakes replaced answers */
    private array $calls = [];

    private string $placeMedalsOwner = 'gifts';

    /** @var array<string, ?int> the status each switch row had before (null: no row) */
    private array $switches = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->place = [];
        $this->sent = [];
        // the fakes answer for the medals' own owners (a name has one owner), and an owner answers only while its switch is on
        $this->calls = (new \ReflectionProperty(FeatureCalls::class, 'calls'))->getValue();
        $this->placeMedalsOwner = FeatureCalls::registered()['place_medals.add_received'] ?? 'gifts';
        foreach (['gifts', $this->placeMedalsOwner, 'gift_medals'] as $slug) {
            $row = AppFeature::query()->where('slug', $slug)->first();
            $this->switches[$slug] = $row === null ? null : (int) $row->status;
            AppFeature::query()->updateOrCreate(['slug' => $slug], ['name' => $row->name ?? ucfirst($slug), 'status' => 1]);
        }
        FeatureCalls::register('place_medals.add_received', $this->placeMedalsOwner, function (int $placeId, int|float|string $coins): void {
            $this->place[] = [$placeId, (float) $coins];
        });
        FeatureCalls::register('gift_medals.add_sent', 'gift_medals', function (int $senderId, int|float|string $coins, ?int $giftId = null): void {
            $this->sent[] = [$senderId, (int) $coins, (int) $giftId];
        });
        FeatureCalls::register('gift_place.qa_place', 'gifts', fn (): array => ['id_column' => LedgerNames::PLACE_COLUMN, 'batch_key_column' => LedgerNames::BATCH_KEY_COLUMN]);
        FeatureCalls::register('gift_place.qa_other', 'gifts', fn (): array => ['id_column' => 'real_id']);
    }

    protected function tearDown(): void
    {
        // the real answers go back (the fakes replaced them in this process), and the switches as they were
        (new \ReflectionProperty(FeatureCalls::class, 'calls'))->setValue(null, $this->calls);
        if (class_exists(\Modules\GiftMedals\Http\Services\EloquentGiftSentProgress::class)) {
            FeatureCalls::registerObject('gift_medals', 'gift_medals', fn () => app(\Modules\GiftMedals\Http\Services\EloquentGiftSentProgress::class), ['addSent']);
        }
        foreach ($this->switches as $slug => $status) {
            $status === null ? AppFeature::query()->where('slug', $slug)->delete() : AppFeature::query()->where('slug', $slug)->update(['status' => $status]);
        }
        \App\Support\FeatureSwitch::flush();
        parent::tearDown();
    }

    private function gift(array $attrs = []): Gift
    {
        return Gift::factory()->create($attrs + ['name' => 'QA-MEDAL-' . uniqid(), 'price' => 50, 'type' => 2, 'enable' => 1]);
    }

    private function send(GiftContext $context, int $receivers = 2): void
    {
        $gift = $this->gift();
        $sender = User::factory()->create();
        $got = new EloquentCollection(User::factory()->count($receivers)->create()->all());
        DB::transaction(fn () => (new SendGiftService())->send($context, $gift, 3, $sender, $got));
    }

    public function test_a_gift_sent_at_a_place_is_told_once_with_the_value_of_all_its_rows_after_the_commit(): void
    {
        $gift = $this->gift();
        $sender = User::factory()->create();
        $got = new EloquentCollection(User::factory()->count(2)->create()->all());
        $during = null;

        DB::transaction(function () use ($gift, $sender, $got, &$during) {
            (new SendGiftService())->send(GiftContext::at('qa_place', 77), $gift, 3, $sender, $got);
            $during = count($this->place);
        });

        $this->assertSame(0, $during, 'nothing is told while the send can still roll back');
        $this->assertSame([[77, 300.0]], $this->place, '2 receivers x (50 x 3): the rows the place board adds up');
    }

    public function test_a_send_outside_a_place_tells_the_place_medals_nothing(): void
    {
        $this->send(GiftContext::at('qa_other', 9));

        $this->assertSame([], $this->place);
    }

    public function test_a_send_that_rolls_back_tells_nothing(): void
    {
        $gift = $this->gift();
        $sender = User::factory()->create();
        $got = new EloquentCollection(User::factory()->count(2)->create()->all());

        try {
            DB::transaction(function () use ($gift, $sender, $got) {
                (new SendGiftService())->send(GiftContext::at('qa_place', 78), $gift, 1, $sender, $got);
                throw new \RuntimeException('the payment failed after the rows');
            });
        } catch (\RuntimeException) {
        }

        $this->assertSame([], $this->place);
    }

    public function test_a_retried_batch_counts_once(): void
    {
        $gift = $this->gift();
        $sender = User::factory()->create();
        $got = new EloquentCollection(User::factory()->count(2)->create()->all());
        $key = 'qa-retry-' . uniqid();

        DB::transaction(fn () => (new SendGiftService())->send(GiftContext::at('qa_place', 79, batchKey: $key), $gift, 2, $sender, $got));
        DB::transaction(fn () => (new SendGiftService())->send(GiftContext::at('qa_place', 79, batchKey: $key), $gift, 2, $sender, $got));

        $this->assertSame([[79, 200.0]], $this->place, 'the second run wrote no row, so it told nothing');
    }

    public function test_a_failing_place_medal_never_fails_a_paid_gift(): void
    {
        FeatureCalls::register('place_medals.add_received', $this->placeMedalsOwner, function (): void {
            throw new \RuntimeException('the medals are down');
        });
        $gift = $this->gift();
        $sender = User::factory()->create();
        $got = new EloquentCollection(User::factory()->count(2)->create()->all());

        $batch = DB::transaction(fn () => (new SendGiftService())->send(GiftContext::at('qa_place', 80), $gift, 1, $sender, $got));

        $this->assertSame(2, DB::table('gift_logs')->where('giftId', $gift->id)->where(LedgerNames::PLACE_COLUMN, 80)->count());
        $this->assertNotSame('', $batch);
    }

    public function test_the_senders_coins_are_told_with_the_gift_they_were_spent_on(): void
    {
        $sender = User::factory()->create();

        DB::transaction(function () use ($sender) {
            (new UpdateUserWhenSendGift())->recordSentMedal($sender, 120, 41);
            (new UpdateUserWhenSendGift())->recordSentMedal((int) $sender->id, 30, 42);
            (new UpdateUserWhenSendGift())->recordSentMedal($sender, 0, 41);
            (new UpdateUserWhenSendGift())->recordSentMedal($sender, 500, 0);
        });

        $this->assertSame([[(int) $sender->id, 120, 41], [(int) $sender->id, 30, 42]], $this->sent);
    }

    public function test_the_catalogue_lists_the_gifts_a_medal_can_be_about_with_their_pictures(): void
    {
        $a = $this->gift(['img' => 'gifts/a.png', 'sort' => 900001]);
        $b = $this->gift(['img' => 'https://cdn.example.test/b.png', 'sort' => 900002]);
        $off = $this->gift(['img' => 'gifts/off.png', 'enable' => 0, 'sort' => 900003]);
        $bare = $this->gift(['img' => '', 'sort' => 900004]);

        $catalogue = app(GiftCatalogue::class);
        $options = $catalogue->options();
        $images = $catalogue->images();

        $this->assertSame($a->name, $options[$a->id]);
        $this->assertSame($b->name, $options[$b->id]);
        $this->assertArrayNotHasKey($off->id, $options, 'a gift switched off is not offered');
        $this->assertArrayNotHasKey($off->id, $images);
        $this->assertSame('https://cdn.example.test/b.png', $images[$b->id], 'an absolute url stays as it is');
        $this->assertSame(getImagePath('gifts/a.png'), $images[$a->id], 'a stored path becomes the url the product serves it from');
        $this->assertNotSame('gifts/a.png', $images[$a->id]);
        $this->assertArrayNotHasKey($bare->id, $images, 'a gift with no picture has no entry');
        $ids = array_keys($options);
        $this->assertTrue(array_search($a->id, $ids, true) < array_search($b->id, $ids, true), 'the panel order');
        $this->assertSame($options, (array) FeatureCalls::call('gift_catalogue.options', []));
        $this->assertSame($images, (array) FeatureCalls::call('gift_catalogue.images', []));
    }
}
