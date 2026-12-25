<?php

namespace Modules\VoiceRooms\Tests\Feature\Gifts\Idempotency;

use App\Facades\CustomNotification;
use App\Http\Middleware\CheckLatestToken;
use App\Http\Middleware\UpdateLastSeen;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Laravel\Sanctum\Sanctum;
use Modules\Gifts\Entities\Gift;
use Modules\VoiceRooms\Gifts\Events\RoomGiftCounted;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * A deadlock on the REAL room gift route (full middleware stack, real controller, real wallet), once, with the idempotency guard's transaction around the
 * gift's own: the gift must go through, be charged once, and credit the room's charisma once.
 *
 * Two places the deadlock lands, because they fail differently:
 *  - INSIDE the gift's own transaction, nested in the guard's: Laravel cannot retry it, throws a DeadlockException, and the controller used to answer that
 *    as "something went wrong" (a refusal of a gift nothing was wrong with) instead of letting the guard run the request again;
 *  - AFTER the charisma was counted (the guard's last statement): the charisma counter is a Redis increment the rollback does not undo, so the run
 *    again must not add the same gift to it a second time.
 *
 * The charisma counter's Redis is an in-memory hash here (the real one is the `fairluck` connection); every other Redis call goes to the real thing.
 */
class InlineIdempotencyDeadlockOnTheRealRouteTest extends RegressionTestCase
{
    private const START = 1000000;

    private const PRICE = 500;

    private User $sender;

    private User $receiver;

    private int $roomId;

    private object $charismaRedis;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Http::fake();
        CustomNotification::spy();

        foreach (['room_boom' => '0', 'close_open_gifts' => '0', 'timezone' => 'UTC', 'total_gift_price' => '1000000'] as $key => $value) {
            DB::table('settings')->updateOrInsert(['key' => $key], ['value' => $value]);
        }
        DB::table('app_features')->update(['status' => 1]);
        $this->withoutMiddleware([CheckLatestToken::class, UpdateLastSeen::class]);

        $this->charismaRedis = new class {
            public array $hashes = [];

            public function pipeline(\Closure $callback): array
            {
                $pipe = new class($this) {
                    public array $results = [];

                    public function __construct(private object $redis)
                    {
                    }

                    public function hincrby(string $key, string $field, int $by): static
                    {
                        $this->redis->hashes[$key][$field] = ($this->redis->hashes[$key][$field] ?? 0) + $by;
                        $this->results[] = $this->redis->hashes[$key][$field];

                        return $this;
                    }

                    public function expire(string $key, int $seconds): static
                    {
                        $this->results[] = 1;

                        return $this;
                    }
                };
                $callback($pipe);

                return $pipe->results;
            }

            public function hmget(string $key, array $fields): array
            {
                return array_map(fn ($field) => $this->hashes[$key][$field] ?? false, $fields);
            }
        };
        Redis::partialMock()->shouldReceive('connection')->with('fairluck')->andReturn($this->charismaRedis);

        $this->sender = $this->makeUser(['coin_balance' => self::START, 'type_user' => 0]);
        $owner = $this->makeUser();
        $this->receiver = $this->makeUser();
        $this->roomId = (int) DB::table('rooms')->insertGetId([
            'numid' => (string) random_int(100000, 999999), 'uid' => $owner->id, 'room_name' => 'QA-DEADLOCK',
            'type' => 'audio', 'room_status' => 1, 'created_at' => now(), 'updated_at' => now(),
            // the charisma add-on adds this column: a server without it has none to plant (only the charisma test reads it)
        ] + (\App\Support\SchemaProbe::hasColumn('rooms', 'charizma_status') ? ['charizma_status' => 1] : []));
        Sanctum::actingAs($this->sender);
    }

    private function deadlock(): QueryException
    {
        $e = new QueryException('mysql', 'update users', [], new \PDOException('Deadlock found when trying to get lock'));
        $e->errorInfo = ['40001', 1213, 'Deadlock found when trying to get lock; try restarting transaction'];

        return $e;
    }

    private function send(string $key)
    {
        $gift = Gift::factory()->create(['name' => 'QA-DEADLOCK-GIFT', 'price' => self::PRICE, 'type' => 1, 'vip_level' => 0]);

        return $this->withHeaders(['Idempotency-Key' => $key])->postJson('/api/gifts/send', [
            'place_id' => $this->roomId, 'id' => $gift->id, 'num' => 1, 'toUid' => (string) $this->receiver->id,
        ]);
    }

    private function balance(): int
    {
        return (int) DB::table('users')->where('id', $this->sender->id)->value('coin_balance');
    }

    /** the counter keeps hundredths of a coin */
    private function charisma(): int
    {
        return (int) ($this->charismaRedis->hashes["room:{$this->roomId}:charisma"][(string) $this->receiver->id] ?? 0);
    }

    public function test_a_deadlock_inside_the_gifts_own_transaction_runs_the_gift_again_instead_of_refusing_it(): void
    {
        $deadlocks = 0;
        Event::listen(RoomGiftCounted::class, function () use (&$deadlocks) {
            if ($deadlocks++ === 0) {
                throw $this->deadlock();
            }
        });

        $response = $this->send('dl-1');

        $this->assertTrue((bool) $response->json('success'), 'the gift of a deadlock victim was refused (runs=' . $deadlocks . ', level=' . DB::transactionLevel() . '): ' . substr((string) $response->getContent(), 0, 300));
        $this->assertSame(2, $deadlocks, 'the request was not run again');
        $this->assertSame(self::START - self::PRICE, $this->balance(), 'the gift must be charged exactly once');
        $this->assertSame(1, DB::table('gift_logs')->where('sender_id', $this->sender->id)->count(), 'the gift must be logged exactly once');
        $this->assertSame(1, DB::table('idempotency_keys')->where('user_id', $this->sender->id)->where('idempotency_key', 'dl-1')->where('status', 'completed')->count());
    }

    public function test_a_deadlock_after_the_charisma_was_counted_credits_the_charisma_once(): void
    {
        $deadlocks = 0;
        // the guard's last statement, after the controller returned: the charisma was already added to the counter by then
        DB::listen(function ($query) use (&$deadlocks) {
            if (str_starts_with(strtolower(ltrim($query->sql)), 'update `idempotency_keys`') && $deadlocks++ === 0) {
                throw $this->deadlock();
            }
        });

        $response = $this->send('dl-2');

        $this->assertTrue((bool) $response->json('success'), substr((string) $response->getContent(), 0, 300));
        $this->assertSame(2, $deadlocks, 'the request was not run again');
        $this->assertSame(self::START - self::PRICE, $this->balance());
        $this->assertSame(self::PRICE * 100, $this->charisma(), 'the room charisma of one gift was counted twice: a Redis increment is not undone by the rollback');
    }
}
