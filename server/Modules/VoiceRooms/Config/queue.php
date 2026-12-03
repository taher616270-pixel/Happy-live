<?php

// merged into queue.connections by the feature provider (the base config/queue.php names no feature)
return [

    // Dedicated connection for the USER-VISIBLE in-room frame (SendRoomDataJob:
    // the gift animation / expensive-gift banner / room comment the sender is
    // waiting to see). Split off heavyProcessing on purpose:
    //
    //   1) heavy1-3 also carry the invisible post-gift arithmetic
    //      (UpdateFamilyLevelJob / UpdateRoomCoinsJob / UpdateRoomLevelJob) —
    //      3 jobs per gift the frame had to queue behind.
    //   2) heavyProcessing leaves block_for null and its worker ships no
    //      --sleep, so an idle pool sleeps the 3s default before it even looks:
    //      measured 1708 ms mean / 2996 ms worst queue wait against a ~150 ms
    //      end-to-end budget.
    //
    // ONE queue name, never a pool: with block_for set, Worker::getNextJob walks
    // --queue= left to right and RedisQueue::retrieveNextJob blocks the full
    // block_for on the FIRST name before it ever looks at the second, so a
    // multi-name blocking worker starves its own tail. Parallelism here comes
    // from numprocs (several workers blocking on the same list), not from names.
    //
    // block_for is honoured by the REDIS driver only. Redis is already a hard
    // requirement for every deploy (.env.example), and it has to stay one here
    // specifically: on a database-driver deployment block_for is ignored, and
    // the worker's --sleep=0 turns into a ~1k queries/sec/process poll against
    // MySQL. Four processes of that is a self-inflicted outage.
    //
    // block_for turns the idle poll into a server-side BLPOP: a frame is picked
    // up on arrival (no sleep, no busy loop — --sleep=0 alone would burn ~1k
    // empty polls/sec/worker). retry_after (90) > worker --timeout (60) >
    // worst-case job (2 frames x 2 attempts x 6s send-data timeout ~= 25s).
    // 'queue', not 'default': this is the only connection that blocks, and
    // default's 2s read timeout killed every 5s BLPOP it ever issued. See
    // the note on the 'queue' redis connection in config/database.php.
    'roomFrames' => [
        'driver' => env('QUEUE_CONNECTION', 'redis'),
        'connection' => 'queue',
        'queue' => env('ROOM_FRAMES_QUEUE', 'room_frames'),
        'retry_after' => 90,
        // max(1, ...): an env override left blank would cast to 0, and BLPOP 0
        // blocks forever — the worker would stop honouring --max-jobs / restarts.
        'block_for' => max(1, (int) env('ROOM_FRAMES_BLOCK_FOR', 5)),
        'after_commit' => true,
    ],

];
