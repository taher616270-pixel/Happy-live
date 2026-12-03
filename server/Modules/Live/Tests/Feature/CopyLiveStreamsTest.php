<?php

namespace Modules\Live\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Modules\Live\Models\LiveStream;
use Tests\TestCase;

/**
 * live:copy-streams: the live rows of rooms become f_live__streams rows with the SAME id; a dry run writes nothing; a second apply copies only what is
 * new; undo removes exactly what the copy inserted (never a stream created afterwards); the rooms are never touched.
 */
class CopyLiveStreamsTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        if (! Schema::hasTable('f_live__streams')) {
            $this->markTestSkipped('migrate the test database: f_live__streams is missing');
        }
        File::deleteDirectory(storage_path('app/live-copy'));
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(storage_path('app/live-copy'));
        parent::tearDown();
    }

    private function room(string $type, array $extra = []): int
    {
        $owner = User::factory()->create(['uid' => (string) random_int(10000000, 99999999)]);

        return (int) DB::table('rooms')->insertGetId($extra + [
            'uid' => $owner->id, 'numid' => random_int(1000000, 9000000), 'room_name' => 'qa-' . uniqid(),
            'room_status' => 1, 'room_class' => 1, 'room_type' => 1, 'room_cover' => 'room/qa.png',
            'room_description' => 'QA', 'room_welcome' => 'QA', 'muted_users' => '[]', 'type' => $type,
            'is_live' => 1, 'is_broadcasting' => 1, 'live_viewers_total' => 7, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_a_dry_run_writes_nothing_and_apply_copies_the_live_rows_with_their_ids(): void
    {
        $live = $this->room('live', ['room_name' => 'qa-live-title']);
        $audio = $this->room('audio');

        $this->artisan('live:copy-streams')->assertExitCode(0);
        $this->assertFalse(LiveStream::query()->whereKey($live)->exists(), 'a dry run copies nothing');

        $this->artisan('live:copy-streams', ['--apply' => true])->assertExitCode(0);

        $stream = LiveStream::query()->findOrFail($live);
        $this->assertSame('qa-live-title', $stream->title);
        $this->assertTrue($stream->is_broadcasting);
        $this->assertSame(7, $stream->live_viewers_total);
        $this->assertFalse(LiveStream::query()->whereKey($audio)->exists(), 'an audio room is not a stream');
        $this->assertTrue(DB::table('rooms')->where('id', $live)->exists(), 'the room row stays: its clean-up is a later step');
    }

    public function test_a_second_apply_copies_only_the_new_and_undo_removes_only_what_a_copy_inserted(): void
    {
        $first = $this->room('live');
        $this->artisan('live:copy-streams', ['--apply' => true])->assertExitCode(0);
        $second = $this->room('live');
        $made = LiveStream::query()->create(['id' => 900000001, 'owner_id' => 1, 'title' => 'made by the new routes']);

        $this->artisan('live:copy-streams', ['--apply' => true])->assertExitCode(0);
        $this->assertTrue(LiveStream::query()->whereKey($second)->exists());

        $this->artisan('live:copy-streams', ['--undo' => true])->assertExitCode(0);
        $this->assertFalse(LiveStream::query()->whereKey($second)->exists(), 'the last copy is undone');
        $this->assertTrue(LiveStream::query()->whereKey($first)->exists(), 'the first copy is another file');
        $this->assertTrue(LiveStream::query()->whereKey($made->id)->exists(), 'a stream the new routes made is never removed');
    }

    public function test_the_next_stream_id_is_a_million_above_every_room_and_stream(): void
    {
        $room = $this->room('live');

        $this->assertGreaterThanOrEqual($room + \Modules\Live\Console\CopyLiveStreams::GAP, \Modules\Live\Console\CopyLiveStreams::nextId());
    }
}
