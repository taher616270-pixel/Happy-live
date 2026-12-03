<?php

// Split from app/helper/helpers.php.
// Queue-pool selection and dispatch routing. Bodies unchanged.

if (!function_exists('dispatchJobToQueue')) {
    function dispatchJobToQueue($job, $queueName = 'database')
    {
        $connection = config('queue.default');
        $queueNames = config('queue.connections.' . $queueName . '.queue');

        // Pick the target queue with a cheap, stateless strategy instead of
        // probing each queue's depth on the hot path. The old depth probe ran
        // Queue::size() per queue — on redis that is LLEN + 2×ZCARD each, i.e.
        // 9 Redis round-trips per dispatch for a 3-queue pool — pure overhead
        // that scaled with dispatch volume and added latency to every producer.
        // A uniform random pick converges to even distribution across many
        // dispatches with zero Redis reads. A single configured queue (string)
        // or empty config falls back to the connection's own default queue.
        if (is_array($queueNames)) {
            // explode(',', '') yields [''] (one empty entry), and a stray comma
            // yields blanks too — pushing onto an empty-string queue silently
            // strands jobs on a queue no worker listens to. Drop blanks; if the
            // override left nothing usable, fall back to the connection's own
            // default queue rather than an empty name.
            $queueNames = array_values(array_filter(
                array_map('trim', $queueNames),
                fn ($name) => $name !== ''
            ));
            $selectedQueue = empty($queueNames) ? null : $queueNames[array_rand($queueNames)];
        } else {
            $selectedQueue = is_string($queueNames) && trim($queueNames) === '' ? null : $queueNames;
        }

        \Illuminate\Support\Facades\Queue::connection($connection)->pushOn($selectedQueue, $job);
    }
}

if (!function_exists('dispatchRealtimeFanOut')) {
    /**
     * Single delivery policy for realtime fan-out jobs (a publish to many users).
     *
     * One seam so every fan-out is routed identically and is isolated from the shared heavyProcessing pool: it dispatches onto the
     * dedicated `realtime` connection (config/queue.php). Under the sync queue (tests/CLI, queue.default='sync') there is no worker,
     * so the job is run INLINE - preserving the send-path tests that assert events fire within the call. Outside sync it never runs
     * on the request worker.
     */
    function dispatchRealtimeFanOut($job): void
    {
        if (config('queue.default') === 'sync') {
            $job->handle();

            return;
        }

        dispatchJobToQueue($job, 'realtime');
    }
}

if (!function_exists('getLeastBusyQueue')) {
    function getLeastBusyQueue($queueConnection = 'database')
    {
        // Was: probe Queue::size() for EVERY queue in the pool on each call —
        // LLEN + 2×ZCARD per queue on redis (~9 round-trips for a 3-queue pool).
        // a hot request calls this 3× inside its DB transaction (~27 redis
        // round-trips per call) — a direct tail-latency source. Workers consume
        // the whole pool, so a stateless uniform-random pick converges to the
        // same distribution with ZERO Redis reads (same strategy as
        // dispatchJobToQueue). Call sites are unchanged: still returns one
        // queue name from the configured pool.
        $queueNames = config("queue.connections.$queueConnection.queue");

        if (is_array($queueNames)) {
            $queueNames = array_values(array_filter(
                array_map('trim', $queueNames),
                fn ($name) => $name !== ''
            ));

            return empty($queueNames) ? 'default' : $queueNames[array_rand($queueNames)];
        }

        return is_string($queueNames) && trim($queueNames) !== '' ? $queueNames : 'default';
    }
}
