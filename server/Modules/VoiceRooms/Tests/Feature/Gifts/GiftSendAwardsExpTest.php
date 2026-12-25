<?php

namespace Modules\VoiceRooms\Tests\Feature\Gifts;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\Gifts\Entities\Gift;
use Modules\Gifts\Services\UpdateUserWhenSendGift;
use Tests\TestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * The exp of a gift goes through ONE call, levels.award_exp, and is counted once: the sender is awarded WEALTH exp for what he paid
 * (source gifts.sent) and each receiver CHARM exp for what he was credited (gifts.received), each keyed by the send's batch key. A send
 * to two receivers pays the sender the whole price once (not once per receiver), and a receiver who is also the sender of the same gift
 * is awarded on each ladder separately. With the levels feature absent the same send passes and earns nothing.
 *
 * No DatabaseTransactions: the send commits for real (its after-commit work only runs on a real commit); the trait puts back what it wrote.
 */
#[Group('needs:VoiceRooms')]
#[Group('needs:Levels')]
class GiftSendAwardsExpTest extends TestCase
{
    use \Modules\Gifts\Tests\Support\CleansCommittedGiftRows;
    use \Modules\Gifts\Tests\Support\FakesLevelsAward;
    use \Modules\VoiceRooms\Tests\Support\RequiresFeatures;

    private const PRICE = 500;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requireFeatures('VoiceRooms', 'Levels');

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->fail('The send commits for real: it needs a real DB connection.');
        }

        DB::table('settings')->updateOrInsert(['key' => 'room_boom'], ['value' => '0']);
        DB::table('settings')->updateOrInsert(['key' => 'close_open_gifts'], ['value' => '0']);
        DB::table('settings')->updateOrInsert(['key' => 'timezone'], ['value' => 'UTC']);
        DB::table('settings')->updateOrInsert(['key' => 'total_gift_price'], ['value' => '1000000']);
        \Illuminate\Support\Facades\Cache::flush();
    }

    /** @return array{0: User, 1: list<User>, 2: Gift, 3: int} sender, receivers, gift, room */
    private function scene(int $receivers = 1): array
    {
        $sender = User::factory()->create(['notification_id' => null, 'coin_balance' => 10000, 'total_diamond_send' => 0, 'total_diamond_received' => 0]);
        $owner = User::factory()->create(['notification_id' => null]);
        $to = [];
        for ($i = 0; $i < $receivers; $i++) {
            $to[] = User::factory()->create(['notification_id' => null, 'total_diamond_send' => 0, 'total_diamond_received' => 0]);
        }
        $gift = Gift::factory()->create([
            'name' => 'EXP-SEND-' . uniqid(), 'price' => self::PRICE, 'type' => 1, 'vip_level' => 0,
            'img' => 'files/gift.png', 'show_img' => 'files/gift.svga', 'image_type' => 'svga',
        ]);
        $room = (int) DB::table('rooms')->insertGetId([
            'numid' => (string) random_int(100000, 999999), 'uid' => $owner->id, 'room_name' => 'EXP-SEND-ROOM',
            'type' => 'audio', 'target_lifetime_diamonds' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return [$sender, $to, $gift, $room];
    }

    private function send(User $sender, array $receivers, Gift $gift, int $room, int $num): void
    {
        Sanctum::actingAs($sender);
        $answer = $this->postJson('/api/gifts/send', [
            'id' => $gift->id, 'num' => $num, 'toUid' => implode(',', array_map(fn (User $u) => $u->id, $receivers)), 'place_id' => $room,
        ], ['Idempotency-Key' => uniqid('k', true)]);
        $this->assertTrue((bool) $answer->json('success'), 'the send was refused: ' . $answer->getContent());
    }

    public function test_the_sender_gets_wealth_exp_and_the_receiver_charm_exp_once_each(): void
    {
        [$sender, $receivers, $gift, $room] = $this->scene();
        $this->send($sender, $receivers, $gift, $room, 2);
        $paid = self::PRICE * 2;

        $wealth = $this->expAwardsOf($sender->id, 'wealth');
        $this->assertCount(1, $wealth, 'the sender is awarded once for the send');
        $this->assertSame(['gifts.sent', $paid], [$wealth[0]['source'], $wealth[0]['amount']]);

        $charm = $this->expAwardsOf($receivers[0]->id, 'charm');
        $this->assertCount(1, $charm, 'the receiver is awarded once for the send');
        $this->assertSame(['gifts.received', $paid], [$charm[0]['source'], $charm[0]['amount']]);

        $this->assertSame([], $this->expAwardsOf($sender->id, 'charm'), 'the sender earns no charm from his own gift');
        $this->assertSame([], $this->expAwardsOf($receivers[0]->id, 'wealth'), 'the receiver earns no wealth from the gift');
        $this->assertCount(2, $this->expAwards, 'two awards in all, nothing counted twice');
        $this->assertSame($paid, (int) DB::table('users')->where('id', $sender->id)->value('total_diamond_send'));
        $this->assertSame($paid, (int) DB::table('users')->where('id', $receivers[0]->id)->value('total_diamond_received'));
    }

    public function test_a_send_to_two_receivers_pays_the_sender_the_whole_price_once_and_each_receiver_his_own(): void
    {
        [$sender, $receivers, $gift, $room] = $this->scene(2);
        $this->send($sender, $receivers, $gift, $room, 1);

        $wealth = $this->expAwardsOf($sender->id, 'wealth');
        $this->assertCount(1, $wealth);
        $this->assertSame(self::PRICE * 2, $wealth[0]['amount'], 'the sender paid the price for both receivers');
        foreach ($receivers as $receiver) {
            $charm = $this->expAwardsOf($receiver->id, 'charm');
            $this->assertCount(1, $charm);
            $this->assertSame(self::PRICE, $charm[0]['amount']);
        }
        $this->assertNotSame(
            $this->expAwardsOf($receivers[0]->id, 'charm')[0]['key'],
            $this->expAwardsOf($receivers[1]->id, 'charm')[0]['key'],
            'each receiver has a key of his own'
        );
    }

    public function test_the_same_send_counted_again_earns_nothing_more(): void
    {
        [$sender, $receivers] = $this->scene();
        $updater = new UpdateUserWhenSendGift();

        $updater->awardSent($sender, 700, 'batch-x');
        $updater->awardSent($sender, 700, 'batch-x');
        $updater->updateUsers(700, [$receivers[0]->id], null, 'batch-x');
        $updater->updateUsers(700, [$receivers[0]->id], null, 'batch-x');

        $this->assertCount(1, $this->expAwardsOf($sender->id, 'wealth'));
        $this->assertCount(1, $this->expAwardsOf($receivers[0]->id, 'charm'));
        $this->assertSame(700, (int) DB::table('users')->where('id', $sender->id)->value('total_diamond_send'));
    }

    public function test_the_gift_passes_and_earns_no_exp_when_the_levels_are_not_installed(): void
    {
        $this->removeLevelsAward();
        [$sender, $receivers, $gift, $room] = $this->scene();
        $this->send($sender, $receivers, $gift, $room, 1);

        $this->assertSame(10000 - self::PRICE, (int) DB::table('users')->where('id', $sender->id)->value('coin_balance'), 'the sender still pays');
        $this->assertSame(1, DB::table('gift_logs')->where('sender_id', $sender->id)->count(), 'the log row is written');
        $this->assertSame(0, (int) DB::table('users')->where('id', $sender->id)->value('total_diamond_send'));
        $this->assertSame(0, (int) DB::table('users')->where('id', $receivers[0]->id)->value('total_diamond_received'));
    }

    public function test_an_award_that_fails_does_not_undo_the_gift_but_a_database_error_does_reach_the_transaction(): void
    {
        $this->removeLevelsAward();
        $user = User::factory()->create(['total_diamond_send' => 0]);
        $updater = new UpdateUserWhenSendGift();

        \App\Support\FeatureCalls::register('levels.award_exp', 'levels', fn () => throw new \RuntimeException('levels is down'));
        $updater->awardSent($user->id, 100, 'batch-fail');
        $this->addToAssertionCount(1);

        \App\Support\FeatureCalls::register('levels.award_exp', 'levels', fn () => throw new \Illuminate\Database\QueryException('mysql', 'select 1', [], new \Exception('deadlock')));
        $this->expectException(\Illuminate\Database\QueryException::class);
        DB::transaction(fn () => $updater->awardSent($user->id, 100, 'batch-db'));
    }
}
