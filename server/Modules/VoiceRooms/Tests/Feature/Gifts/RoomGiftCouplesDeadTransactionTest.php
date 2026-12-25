<?php

namespace Modules\VoiceRooms\Tests\Feature\Gifts;

use App\Models\User;
use App\Support\FeatureCalls;
use App\Support\UserPayload;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\Gifts\Entities\Gift;
use Modules\Gifts\Entities\GiftCategory;
use Tests\TestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * The room door (POST /api/gifts/send) swallowed a fault of the couples credit when the database had
 * ended the gift's transaction under it. The catch rethrew only when PDO::inTransaction() said false, and after a dead connection, or
 * a real deadlock (Laravel's DeadlockException, the server rolled back and sent no OK packet), it still says true: the debit was gone,
 * the receivers were credited and the gift logged in autocommit, and the sender read success.
 *
 * Every case: what the sender paid is what the receiver got, and a gift row exists only for coins paid.
 *
 * No DatabaseTransactions: the send commits for real; the trait puts back what it wrote.
 */
#[Group('needs:VoiceRooms')]
class RoomGiftCouplesDeadTransactionTest extends TestCase
{
    use \Modules\Gifts\Tests\Support\CleansCommittedGiftRows;
    use \Modules\VoiceRooms\Tests\Support\RequiresFeatures;

    private const PRICE = 300;

    private const COINS = 2000;

    /** @var array<string, mixed> */
    private array $calls = [];

    /** @var array<string, mixed> */
    private array $parts = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->requireFeatures('VoiceRooms');
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->fail('The send commits for real: it needs a real DB connection.');
        }
        $this->calls = (new \ReflectionProperty(FeatureCalls::class, 'calls'))->getValue();
        $this->parts = (new \ReflectionProperty(UserPayload::class, 'parts'))->getValue();
        foreach (['room_boom' => '0', 'close_open_gifts' => '0', 'timezone' => 'UTC', 'total_gift_price' => '1000000'] as $key => $value) {
            DB::table('settings')->updateOrInsert(['key' => $key], ['value' => $value]);
        }
        \Illuminate\Support\Facades\Cache::flush();
        $calls = $this->calls;
        unset($calls['levels.award_exp'], $calls['diamonds.credit_gift'], $calls['couples.credit_sent_gift']);
        (new \ReflectionProperty(FeatureCalls::class, 'calls'))->setValue(null, $calls);
        FeatureCalls::register('diamonds.credit_gift', 'gifts', function (array $userIds, int $coins): void {
            DB::table('users')->whereIn('id', $userIds)->increment('exchange_diamonds', $coins);
        });
    }

    protected function tearDown(): void
    {
        (new \ReflectionProperty(FeatureCalls::class, 'calls'))->setValue(null, $this->calls);
        (new \ReflectionProperty(UserPayload::class, 'parts'))->setValue(null, $this->parts);
        parent::tearDown();
    }

    /** @return array{0: User, 1: User, 2: Gift, 3: int} */
    private function scene(): array
    {
        $sender = User::factory()->create(['notification_id' => null, 'coin_balance' => self::COINS]);
        $owner = User::factory()->create(['notification_id' => null]);
        $receiver = User::factory()->create(['notification_id' => null]);
        DB::table('users')->whereIn('id', [$sender->id, $receiver->id])->update(['exchange_diamonds' => 0]);
        $category = GiftCategory::query()->create(['title' => 'DeadTxn ' . uniqid(), 'type' => 'normal', 'sort' => 1]);
        $gift = Gift::factory()->create([
            'name' => 'DEADTXN-' . uniqid(), 'price' => self::PRICE, 'type' => 1, 'vip_level' => 0, 'gift_category_id' => $category->id,
            'img' => 'files/gift.png', 'show_img' => 'files/gift.svga', 'image_type' => 'svga',
        ]);
        $room = (int) DB::table('rooms')->insertGetId([
            'numid' => (string) random_int(100000, 999999), 'uid' => $owner->id, 'room_name' => 'DEADTXN-ROOM',
            'type' => 'audio', 'target_lifetime_diamonds' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return [$sender, $receiver, $gift, $room];
    }

    private function send(User $sender, Gift $gift, User $receiver, int $room)
    {
        Sanctum::actingAs($sender);

        return $this->withHeaders(['Accept' => 'application/json', 'Idempotency-Key' => uniqid('k', true)])
            ->post('/api/gifts/send', ['id' => (string) $gift->id, 'num' => '1', 'toUid' => (string) $receiver->id, 'place_id' => (string) $room]);
    }

    private function couplesDo(\Closure $what): void
    {
        FeatureCalls::register('couples.credit_sent_gift', 'gifts', function () use ($what) {
            $what();

            return [];
        });
    }

    /** a failover, a proxy restart, a KILL: the server rolls the gift's transaction back and the next statement finds no connection */
    private function killTheConnection(): void
    {
        $id = (int) DB::selectOne('SELECT CONNECTION_ID() AS id')->id;
        try {
            DB::getPdo()->exec('KILL ' . $id);
        } catch (\Throwable) {
        }
        DB::table('users')->where('id', 0)->lockForUpdate()->value('id');
    }

    private function assertNothingFree(User $sender, User $receiver, $answer): void
    {
        $paid = self::COINS - (int) DB::table('users')->where('id', $sender->id)->value('coin_balance');
        $credited = (int) DB::table('users')->where('id', $receiver->id)->value('exchange_diamonds');
        $logged = DB::table('gift_logs')->where('sender_id', $sender->id)->count();
        $said = 'paid ' . $paid . ', credited ' . $credited . ', gift rows ' . $logged . '; answer ' . $answer->getStatusCode() . ' ' . substr((string) $answer->getContent(), 0, 200);
        $this->assertSame($paid, $credited, 'diamonds without coins: ' . $said);
        $this->assertSame($paid, $logged * self::PRICE, 'a gift row without coins: ' . $said);
        $this->assertSame(0, $paid, 'the send was charged although it failed: ' . $said);
        $this->assertFalse((bool) $answer->json('success'), 'a send the database killed answered success: ' . $said);
    }

    public function test_a_lost_connection_inside_the_couples_credit_fails_the_send_whole(): void
    {
        [$sender, $receiver, $gift, $room] = $this->scene();
        $this->couplesDo(fn () => $this->killTheConnection());

        $answer = $this->send($sender, $gift, $receiver, $room);

        $this->assertNothingFree($sender, $receiver, $answer);
    }

    public function test_a_deadlock_victim_inside_the_couples_credit_fails_the_send_whole(): void
    {
        [$sender, $receiver, $gift, $room] = $this->scene();
        $this->couplesDo(function () {
            // What InnoDB does to a deadlock victim: the WHOLE transaction is rolled back server side, then the statement fails with 1213.
            // The error packet carries no server status, so PDO::inTransaction() keeps answering true; the START TRANSACTION puts that
            // flag back after the ROLLBACK (whose own OK packet would clear it), so the client sees what it sees after a real deadlock.
            DB::getPdo()->exec('ROLLBACK');
            DB::getPdo()->exec('START TRANSACTION');

            throw new QueryException('mysql', 'select * from users where id = ? for update', [0], new \PDOException('SQLSTATE[40001]: Serialization failure: 1213 Deadlock found when trying to get lock; try restarting transaction'));
        });

        $answer = $this->send($sender, $gift, $receiver, $room);

        $this->assertNothingFree($sender, $receiver, $answer);
    }

    public function test_a_lost_connection_the_couples_wrap_in_their_own_error_fails_the_send_whole(): void
    {
        [$sender, $receiver, $gift, $room] = $this->scene();
        // an add-on that catches the database error of its own transaction and throws its own: not a PDOException, but the failed
        // rollback on the dead connection reset the level to 0 on the way
        $this->couplesDo(function () {
            try {
                DB::transaction(fn () => $this->killTheConnection());
            } catch (\Throwable $e) {
                throw new \RuntimeException('the couples could not write', 0, $e);
            }
        });

        $answer = $this->send($sender, $gift, $receiver, $room);

        $this->assertNothingFree($sender, $receiver, $answer);
    }

    public function test_a_plain_fault_after_the_server_rolled_back_still_fails_the_send_whole(): void
    {
        [$sender, $receiver, $gift, $room] = $this->scene();
        // a fault that is no database error, after a rollback the client saw (the case of the guard that was there before,
        // PDO::inTransaction()): the savepoint the couples' call opened is gone with the transaction, so rolling back to it fails too
        $this->couplesDo(function () {
            DB::getPdo()->exec('ROLLBACK');

            throw new \RuntimeException('the couples broke after a rollback');
        });

        $answer = $this->send($sender, $gift, $receiver, $room);

        $this->assertNothingFree($sender, $receiver, $answer);
    }

    public function test_control_a_plain_fault_of_the_couples_never_stops_a_paid_gift(): void
    {
        [$sender, $receiver, $gift, $room] = $this->scene();
        $this->couplesDo(function () {
            throw new \RuntimeException('the couples broke');
        });

        $answer = $this->send($sender, $gift, $receiver, $room);

        $this->assertTrue((bool) $answer->json('success'), (string) $answer->getContent());
        $this->assertSame(self::PRICE, self::COINS - (int) DB::table('users')->where('id', $sender->id)->value('coin_balance'));
        $this->assertSame(self::PRICE, (int) DB::table('users')->where('id', $receiver->id)->value('exchange_diamonds'));
        $this->assertSame(1, DB::table('gift_logs')->where('sender_id', $sender->id)->count());
    }
}
