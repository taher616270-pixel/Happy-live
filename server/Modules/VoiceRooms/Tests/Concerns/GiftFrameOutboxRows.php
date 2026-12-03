<?php

namespace Modules\VoiceRooms\Tests\Concerns;

use App\Support\Outbox\Outbox;
use Illuminate\Support\Facades\DB;

/**
 * A test that sends a gift leaves the room's frames as an outbox row (`room_frame`) for a worker. Queue::fake() holds the worker back, so the test runs the
 * rows it made itself, the way the worker does. The rows are ordered per sender, so a pending row a test that committed for real (or a run that was killed)
 * left behind for the same user id holds this test's rows back ('waiting'); rememberFrameRowFloor() therefore starts from a table with no room_frame row,
 * and counts only the rows written after it.
 */
trait GiftFrameOutboxRows
{
    private int $frameRowFloor = 0;

    protected function rememberFrameRowFloor(): void
    {
        $this->clearLeftoverFrameRows();
        $this->frameRowFloor = (int) DB::table('effect_outbox')->max('id');
    }

    /** the room_frame rows of earlier tests and killed runs: nothing of this test's own exists yet */
    protected function clearLeftoverFrameRows(): void
    {
        $ids = DB::table('effect_outbox')->where('kind', 'room_frame')->pluck('id')->all();
        foreach (array_chunk($ids, 500) as $chunk) {
            DB::table('effect_outbox_steps')->whereIn('outbox_id', $chunk)->delete();
            DB::table('effect_outbox')->whereIn('id', $chunk)->delete();
        }
    }

    protected function frameRowCount(): int
    {
        return DB::table('effect_outbox')->where('kind', 'room_frame')->where('id', '>', $this->frameRowFloor)->count();
    }

    /** @return list<int> the room_frame rows this test wrote and nobody ran yet, in the order they were written */
    protected function pendingFrameRowIds(): array
    {
        return DB::table('effect_outbox')->where('kind', 'room_frame')->where('status', 'pending')->where('id', '>', $this->frameRowFloor)
            ->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    protected function runTheFrameRows(): void
    {
        foreach ($this->pendingFrameRowIds() as $id) {
            Outbox::run($id);
        }
    }

    /** a test that committed for real removes what it left */
    protected function forgetTheFrameRows(): void
    {
        $ids = DB::table('effect_outbox')->where('kind', 'room_frame')->where('id', '>', $this->frameRowFloor)->pluck('id')->all();
        if ($ids !== []) {
            DB::table('effect_outbox_steps')->whereIn('outbox_id', $ids)->delete();
            DB::table('effect_outbox')->whereIn('id', $ids)->delete();
        }
    }
}
