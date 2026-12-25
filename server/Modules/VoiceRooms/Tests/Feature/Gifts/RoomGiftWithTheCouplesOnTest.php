<?php

namespace Modules\VoiceRooms\Tests\Feature\Gifts;

use App\Models\User;
use App\Support\FeatureCalls;
use App\Support\UserPayload;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\Gifts\Entities\Gift;
use Modules\Gifts\Entities\GiftCategory;
use Tests\TestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * Every send of POST /api/gifts/send answered 500 once the couples were installed. The app sends the gift id as text (a form),
 * the couples' port takes an int, and the TypeError that PHP raises is not an Exception: the send's catch did not see it, nothing reached the log,
 * the owner read "something went wrong" on a gift of a plain category (the romance one, type normal). The send now hands the port a number, a
 * fault of the couples never stops a paid gift (and credits no receiver at all: one savepoint for the call), a fault that killed the transaction
 * itself (a deadlock victim) fails the send whole, and any other fault leaves as the fixed message with the coins back.
 *
 * No DatabaseTransactions: the send commits for real; the trait puts back what it wrote.
 */
#[\PHPUnit\Framework\Attributes\Group('needs:CP')]
#[Group('needs:VoiceRooms')]
class RoomGiftWithTheCouplesOnTest extends TestCase
{
    use \Modules\Gifts\Tests\Support\CleansCommittedGiftRows;
    use \Modules\VoiceRooms\Tests\Support\RequiresFeatures;
    use \Modules\Gifts\Tests\Support\FakesLevelsAward;

    private const PRICE = 300;

    private const MARKER = 'room_gift_cp_marker';

    /** @var array<string, mixed> */
    private array $calls = [];

    /** @var array<string, mixed> */
    private array $parts = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->requireFeatures('VoiceRooms', 'CP');
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->fail('The send commits for real: it needs a real DB connection.');
        }
        $this->calls = (new \ReflectionProperty(FeatureCalls::class, 'calls'))->getValue();
        $this->parts = (new \ReflectionProperty(UserPayload::class, 'parts'))->getValue();
        foreach (['room_boom' => '0', 'close_open_gifts' => '0', 'timezone' => 'UTC', 'total_gift_price' => '1000000'] as $key => $value) {
            DB::table('settings')->updateOrInsert(['key' => $key], ['value' => $value]);
        }
        \Illuminate\Support\Facades\Cache::flush();
    }

    protected function tearDown(): void
    {
        DB::table('settings')->where('key', self::MARKER)->delete();
        (new \ReflectionProperty(FeatureCalls::class, 'calls'))->setValue(null, $this->calls);
        (new \ReflectionProperty(UserPayload::class, 'parts'))->setValue(null, $this->parts);
        parent::tearDown();
    }

    /** @return array{0: User, 1: list<User>, 2: Gift, 3: int} */
    private function scene(int $receivers = 1): array
    {
        $sender = User::factory()->create(['notification_id' => null, 'coin_balance' => 2000]);
        $owner = User::factory()->create(['notification_id' => null]);
        $to = [];
        for ($i = 0; $i < $receivers; $i++) {
            $to[] = User::factory()->create(['notification_id' => null]);
        }
        $category = GiftCategory::query()->create(['title' => 'Romance ' . uniqid(), 'type' => 'normal', 'sort' => 1]);
        $gift = Gift::factory()->create([
            'name' => 'ROMANCE-' . uniqid(), 'price' => self::PRICE, 'type' => 1, 'vip_level' => 0, 'gift_category_id' => $category->id,
            'img' => 'files/gift.png', 'show_img' => 'files/gift.svga', 'image_type' => 'svga',
        ]);
        $room = (int) DB::table('rooms')->insertGetId([
            'numid' => (string) random_int(100000, 999999), 'uid' => $owner->id, 'room_name' => 'ROMANCE-ROOM',
            'type' => 'audio', 'target_lifetime_diamonds' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return [$sender, $to, $gift, $room];
    }

    /** the app's own shape: a form, so every value reaches the server as text */
    private function sendAsTheAppDoes(User $sender, mixed $giftId, array $receivers, int $room)
    {
        Sanctum::actingAs($sender);

        return $this->withHeaders(['Accept' => 'application/json', 'Idempotency-Key' => uniqid('k', true)])
            ->post('/api/gifts/send', ['id' => $giftId, 'num' => '1', 'toUid' => implode(',', array_map(fn (User $r) => $r->id, $receivers)), 'place_id' => (string) $room]);
    }

    /** @return array<int, array<string, mixed>> the log lines written while $fn runs, by message */
    private function logged(callable $fn): array
    {
        $lines = [];
        \Illuminate\Support\Facades\Log::listen(function ($m) use (&$lines) {
            $lines[$m->message][] = $m->context;
        });
        $fn();

        return $lines;
    }

    private function coins(User $user): int
    {
        return (int) DB::table('users')->where('id', $user->id)->value('coin_balance');
    }

    private function logs(User $sender): int
    {
        return DB::table('gift_logs')->where('sender_id', $sender->id)->count();
    }

    public function test_a_plain_category_gift_sent_as_text_passes_with_the_couples_on(): void
    {
        [$sender, $to, $gift, $room] = $this->scene();
        $this->assertTrue(FeatureCalls::has('couples.credit_sent_gift'), 'the couples are installed in this run');

        $answer = null;
        $lines = $this->logged(function () use (&$answer, $sender, $gift, $to, $room) {
            $answer = $this->sendAsTheAppDoes($sender, (string) $gift->id, $to, $room);
        });

        $answer->assertOk();
        $this->assertTrue((bool) $answer->json('success'), 'the send was refused: ' . $answer->getContent());
        $this->assertArrayNotHasKey('couples.credit_sent_gift failed during a room gift', $lines, 'the couples got a number, not the text of the request');
        $this->assertSame(2000 - self::PRICE, $this->coins($sender));
        $this->assertSame(1, DB::table('gift_logs')->where('sender_id', $sender->id)->where('giftId', $gift->id)->count());
    }

    public function test_a_fault_of_the_couples_never_stops_a_paid_gift_and_is_written_down_with_who_and_how_much(): void
    {
        [$sender, $to, $gift, $room] = $this->scene(2);
        FeatureCalls::register('couples.credit_sent_gift', 'cp', function () {
            throw new \TypeError('the couples broke');
        });

        $answer = null;
        $lines = $this->logged(function () use (&$answer, $sender, $gift, $to, $room) {
            $answer = $this->sendAsTheAppDoes($sender, (string) $gift->id, $to, $room);
        });

        $this->assertTrue((bool) $answer->json('success'), $answer->getContent());
        $this->assertSame(2, $this->logs($sender));
        $this->assertSame(2000 - self::PRICE * 2, $this->coins($sender));
        $context = $lines['couples.credit_sent_gift failed during a room gift'][0] ?? null;
        $this->assertNotNull($context, 'the fault is written down');
        $this->assertSame($sender->id, $context['sender_id']);
        $this->assertEqualsCanonicalizing(array_map(fn (User $r) => $r->id, $to), $context['receiver_ids']);
        $this->assertSame(self::PRICE, (int) $context['price_per_receiver']);
    }

    public function test_a_fault_on_the_second_receiver_credits_no_receiver_at_all(): void
    {
        [$sender, $to, $gift, $room] = $this->scene(2);
        FeatureCalls::register('couples.credit_sent_gift', 'cp', function ($s, $receivers) {
            foreach ($receivers as $i => $receiver) {
                if ($i === 1) {
                    throw new \RuntimeException('the second receiver broke');
                }
                DB::transaction(fn () => DB::table('settings')->updateOrInsert(['key' => self::MARKER], ['value' => 'receiver ' . $receiver->id . ' credited']));
            }

            return [];
        });

        $answer = $this->sendAsTheAppDoes($sender, (string) $gift->id, $to, $room);

        $this->assertTrue((bool) $answer->json('success'), $answer->getContent());
        $this->assertNull(DB::table('settings')->where('key', self::MARKER)->value('value'), 'the first receiver kept a couple credit the second never got');
        $this->assertSame(2, $this->logs($sender));
    }

    public function test_a_fault_that_killed_the_transaction_fails_the_send_whole(): void
    {
        [$sender, $to, $gift, $room] = $this->scene();
        FeatureCalls::register('couples.credit_sent_gift', 'cp', function () {
            // what a deadlock victim looks like: the server already rolled the transaction back
            DB::connection()->getPdo()->exec('ROLLBACK');
            throw new \Exception('Deadlock found when trying to get lock');
        });

        $answer = $this->sendAsTheAppDoes($sender, (string) $gift->id, $to, $room);

        $this->assertFalse((bool) $answer->json('success'), $answer->getContent());
        $this->assertSame(0, $this->logs($sender), 'a gift was logged for a send that was not charged');
        $this->assertSame(2000, $this->coins($sender));
    }

    public function test_any_other_fault_leaves_as_the_fixed_message_and_the_coins_stay(): void
    {
        [$sender, $to, $gift, $room] = $this->scene();
        $parts = $this->parts;
        $parts['pk_battle_for_gift'] = ['owner' => 'test', 'fn' => function () {
            throw new \TypeError('a port broke');
        }, 'preload' => null];
        (new \ReflectionProperty(UserPayload::class, 'parts'))->setValue(null, $parts);

        $answer = null;
        $lines = $this->logged(function () use (&$answer, $sender, $gift, $to, $room) {
            $answer = $this->sendAsTheAppDoes($sender, (string) $gift->id, $to, $room);
        });

        $answer->assertStatus(422);
        $this->assertFalse((bool) $answer->json('success'));
        $this->assertSame(__('api_responses.something_went_wrong'), $answer->json('message'));
        $this->assertArrayHasKey('GiftLogController::sendGift failed', $lines, 'a TypeError is written to the log');
        $this->assertSame(2000, $this->coins($sender), 'no coin left without a gift');
        $this->assertSame(0, $this->logs($sender));
    }

    public function test_an_id_that_is_not_a_whole_number_is_refused_and_charges_nothing(): void
    {
        [$sender, $to, $gift, $room] = $this->scene();

        foreach ([$gift->id . 'abc', $gift->id . '.9', [(string) $gift->id], '0', '-' . $gift->id] as $odd) {
            $answer = $this->sendAsTheAppDoes($sender, $odd, $to, $room);
            $this->assertFalse((bool) $answer->json('success'), json_encode($odd) . ' was taken: ' . $answer->getContent());
        }

        $this->assertSame(0, $this->logs($sender), 'an odd id was read as another gift');
        $this->assertSame(2000, $this->coins($sender));
    }
}
