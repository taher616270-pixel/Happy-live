<?php

namespace Modules\Emoji\Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Emoji\Repositories\EmojiRepository;
use Tests\TestCase;

/**
 * The emoji list is cached under the tag `emojis`: the second call is served from the cache with no query, and a flush of the tag (what the
 * emoji observer and the admin mutations do) makes the next call read the table again.
 *
 * Moved here from the gifts tests (PhaseAPerfCacheTest), where it only ever ran on sqlite memory and so was skipped on MySQL: it runs on the
 * MySQL test database now, inside a transaction.
 */
class EmojiCachePerfTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        if (! Schema::hasTable('emojis')) {
            $this->markTestSkipped('needs the emojis table (the emoji feature installed and migrated)');
        }
        Cache::tags(['emojis'])->flush();
    }

    protected function tearDown(): void
    {
        Cache::tags(['emojis'])->flush();
        parent::tearDown();
    }

    public function test_emoji_list_second_call_is_served_from_cache_no_db_hit(): void
    {
        $this->seedEmojis(3);
        $repo = new EmojiRepository();
        $request = $this->emojiRequest();

        DB::flushQueryLog();
        DB::enableQueryLog();

        $first = $repo->index($request);
        $queriesFirst = count(DB::getQueryLog());

        DB::flushQueryLog();
        $second = $repo->index($request);
        $queriesSecond = count(DB::getQueryLog());

        DB::disableQueryLog();

        $this->assertGreaterThanOrEqual(1, $queriesFirst, 'First (cold) call must hit the DB.');
        $this->assertSame(0, $queriesSecond, 'Second call must be served from cache with ZERO DB queries.');
        $this->assertGreaterThanOrEqual(3, $first->count());
        $this->assertEquals($first->pluck('id'), $second->pluck('id'), 'Cached payload must equal the cold payload.');
    }

    public function test_emoji_cache_flush_forces_db_requery(): void
    {
        $this->seedEmojis(2);
        $repo = new EmojiRepository();
        $request = $this->emojiRequest();

        $before = $repo->index($request)->count(); // cold -> cached
        $this->insertEmoji('new-after-cache');   // mutate underlying data

        // Without invalidation the new row must be invisible (proves caching is live).
        $this->assertSame($before, $repo->index($request)->count(), 'Stale cache must NOT reflect the new row before flush.');

        Cache::tags(['emojis'])->flush(); // <-- invalidation under test

        DB::flushQueryLog();
        DB::enableQueryLog();
        $fresh = $repo->index($request);
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertGreaterThanOrEqual(1, $queries, 'After flush the next call must re-query the DB.');
        $this->assertSame($before + 1, $fresh->count(), 'After flush the new row must be visible.');
    }

    public function test_the_repository_keeps_only_the_list_the_app_reads(): void
    {
        // all() (a second list under its own cache key) and findById() read nothing: the app's list is index(), and it is the one cached above
        $this->assertFalse(method_exists(EmojiRepository::class, 'all'));
        $this->assertFalse(method_exists(EmojiRepository::class, 'findById'));
        $this->assertTrue(method_exists(EmojiRepository::class, 'index'));
    }

    private function emojiRequest(): Request
    {
        return Request::create('/emojis', 'GET');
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
