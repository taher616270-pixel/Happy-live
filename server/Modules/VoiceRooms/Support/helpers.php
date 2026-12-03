<?php

if (!function_exists('dispatchRoomFrame')) {
    /**
     * Single delivery policy for the USER-VISIBLE in-room frame
     * (SendRoomDataJob: gift animation, expensive-gift banner, room comment,
     * lucky-box win banner, room-boom countdown / explosion / next bomb).
     *
     * One seam so every visible frame is routed identically and is isolated
     * from heavyProcessing, where it used to queue behind the three invisible
     * post-gift arithmetic jobs on a single-process worker that slept the 3s
     * default before it even looked (measured 1708 ms mean queue wait).
     *
     * Deliberately NOT inlined under the sync queue the way dispatchRealtimeFanOut
     * is: the room-boom / gift tests assert Queue::assertPushed(SendRoomDataJob)
     * and running handle() directly would bypass the fake — and, off the fake,
     * would put a 6s blocking engine call back on the gift request path.
     *
     * @param  object  $job
     */
    function dispatchRoomFrame($job): void
    {
        dispatchJobToQueue($job, 'roomFrames');
    }
}
