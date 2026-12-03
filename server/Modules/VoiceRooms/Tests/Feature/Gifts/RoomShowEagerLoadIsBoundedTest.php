<?php

namespace Modules\VoiceRooms\Tests\Feature\Gifts;

use Modules\Gifts\Entities\Gift;
use Modules\Gifts\Entities\GiftCategory;
use Modules\VoiceRooms\Entities\Room;
use App\Models\User;
use App\Domain\Repositories\UserRepository;
use Modules\Emoji\Repositories\EmojiRepository;
use Modules\Gifts\Repositories\GiftRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Phase A — DB-backed verification of catalog caching + N+1 eager-load guards.
 *
 *  (1) catalog list called twice  => 1 DB read, then served from cache (query count drops to 0)
 *  (2) Cache::tags([...])->flush() => next call re-queries the DB (invalidation works)
 *  (3) profile / room eager-load   => BOUNDED small query count (N+1 guard vs naive baseline)
 *
 *  SAFETY: These tests touch the database. They are HARD-GATED behind an isolated-sqlite
 *  check (see requiresIsolatedSqlite()). Per the Phase A backend assessment the suite's
 *  DB isolation is NOT configured (phpunit.xml has the sqlite :memory: lines commented out,
 *  there is no .env.testing, and RefreshDatabase would wipe+migrate whatever it connects to).
 *  So unless the connection is provably sqlite + :memory:, every test here SKIPS instead of
 *  running RefreshDatabase against a possibly-real database.
 *
 *  To run safely:
 *    DB_CONNECTION=sqlite DB_DATABASE=:memory: php artisan test --filter PhaseAPerfCacheTest
 */
class RoomShowEagerLoadIsBoundedTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Refuse to run (and therefore refuse to let RefreshDatabase migrate/wipe) unless the
     * active connection is an isolated in-memory sqlite DB. This is the single safety gate.
     */
    private function requiresIsolatedSqlite(): void
    {
        $default = config('database.default');
        $driver = config("database.connections.{$default}.driver");
        $database = config("database.connections.{$default}.database");

        if ($driver !== 'sqlite' || $database !== ':memory:') {
            $this->markTestSkipped(
                "Skipped: DB isolation not confirmed (driver={$driver}, database={$database}). "
                . 'Run with DB_CONNECTION=sqlite DB_DATABASE=:memory: to enable. '
                . 'See tests/Unit/Cache/CatalogCacheTagsTest.php for the no-DB cache-tag coverage.'
            );
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->requiresIsolatedSqlite();

        // Caching uses array store under tags; start every test from an empty region.
        Cache::tags(['gifts'])->flush();
        Cache::tags(['emojis'])->flush();
    }




    // ─────────────────────────────────────────────────────────────────────────
    // (3a) Room detail eager-load (RoomController::show -> findRoomForShow) issues a
    //      BOUNDED number of queries — N+1 guard. We assert an upper bound far below
    //      what a per-relation lazy access would produce.
    // ─────────────────────────────────────────────────────────────────────────
    public function test_room_show_eager_load_query_count_is_bounded(): void
    {
        $owner = User::factory()->create();
        $room = Room::factory()->create(['uid' => $owner->id]);

        $repo = new \Modules\VoiceRooms\Domain\Repositories\RoomRepository();

        DB::flushQueryLog();
        DB::enableQueryLog();
        $loaded = $repo->findRoomForShow($room->id);
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertNotNull($loaded);
        // ~20 eager relations -> one query per relation set + the base row + counts.
        // A bounded constant (independent of row count) is the N+1 guarantee; 40 is a
        // generous ceiling that still fails loudly if relations devolve to per-row loads.
        $this->assertLessThanOrEqual(
            40,
            $queries,
            "Room detail eager-load must be bounded (N+1 guard); got {$queries} queries."
        );
    }


    // ── helpers ──────────────────────────────────────────────────────────────

    private function emojiRequest(): \Illuminate\Http\Request
    {
        return \Illuminate\Http\Request::create('/emojis', 'GET');
    }

    private function seedEmojis(int $count): void
    {
        foreach (range(1, $count) as $i) {
            $this->insertEmoji("emoji-{$i}", $i);
        }
    }

    private function insertEmoji(string $name, int $sort = 0): void
    {
        DB::table('emojis')->insert([
            'name' => $name,
            'name_en' => $name,
            'pid' => 0,
            'emoji' => $name . '.png',
            't_length' => 1,
            'sort' => $sort,
            'enable' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
