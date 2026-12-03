<?php

namespace Modules\VoiceRooms\Tests\Feature\Gifts\Outbox;

use App\Support\Outbox\Outbox;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Modules\VoiceRooms\Gifts\Services\GiftFrameOutbox;
use Modules\VoiceRooms\Tests\Concerns\GiftFrameOutboxRows;
use Tests\TestCase;

/**
 * The room_frame rows are ordered per sender. A test that commits for real (or a run that was killed before its tearDown) leaves a pending row behind, and
 * the next test whose sender has the same user id would find its own row held back ('waiting'). The tests that read the rows start from a table with none.
 */
class GiftFrameRowsStartCleanTest extends TestCase
{
    use GiftFrameOutboxRows;

    private const SENDER = 9000002;

    protected function setUp(): void
    {
        parent::setUp();
        GiftFrameOutbox::register();
        Queue::fake();
        Cache::flush();
        $this->wipe();
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    private function wipe(): void
    {
        $ids = DB::table('effect_outbox')->where('kind', 'room_frame')->pluck('id')->all();
        DB::table('effect_outbox_steps')->whereIn('outbox_id', $ids)->delete();
        DB::table('effect_outbox')->whereIn('id', $ids)->delete();
    }

    private function enqueue(string $frameId): int
    {
        DB::transaction(fn () => GiftFrameOutbox::enqueue($frameId, 778, self::SENDER, 'room', ['{"messageContent":{"frame_id":"' . $frameId . '"}}'], null));

        return (int) DB::table('effect_outbox')->where('kind', 'room_frame')->where('batch_key', $frameId)->value('id');
    }

    public function test_a_row_left_by_an_earlier_test_for_the_same_sender_does_not_hold_the_next_test_back(): void
    {
        $this->enqueue('left-by-a-test-that-committed-' . uniqid());
        $this->assertSame(1, DB::table('effect_outbox')->where('kind', 'room_frame')->where('subject_id', self::SENDER)->where('status', 'pending')->count());

        $this->rememberFrameRowFloor();
        $this->assertSame(0, DB::table('effect_outbox')->where('kind', 'room_frame')->count(), 'the leftover row is still there');

        $id = $this->enqueue('mine-' . uniqid());
        $this->assertNotSame('waiting', Outbox::run($id), 'the row of an earlier test held this one back');
        $this->assertSame(1, $this->frameRowCount(), 'only the rows this test wrote are counted');
    }

    public function test_only_room_frame_rows_are_cleared(): void
    {
        $other = DB::table('effect_outbox')->insertGetId([
            'kind' => 'some_other_kind', 'batch_key' => 'keep-' . uniqid(), 'queue' => 'default', 'steps' => '[]', 'payload' => '{}', 'status' => 'pending', 'attempts' => 0,
            'created_at' => now(),
        ]);

        try {
            $this->rememberFrameRowFloor();
            $this->assertSame(1, DB::table('effect_outbox')->where('id', $other)->count());
        } finally {
            DB::table('effect_outbox')->where('id', $other)->delete();
        }
    }
}
