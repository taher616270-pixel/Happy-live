<?php

// The dedicated durable Redis connection of the FairLuck money vault: noeviction + AOF everysec + persistent volume (swarm service: redis-fairluck).
// Isolated from the allkeys-lru cache so vault balance keys are never evicted or lost. Merged into database.redis by the provider.
return [
    'fairluck' => [
        'url' => env('REDIS_FAIRLUCK_URL'),
        'host' => env('REDIS_FAIRLUCK_HOST', 'redis-fairluck'),
        'password' => env('REDIS_FAIRLUCK_PASSWORD', null),
        'port' => env('REDIS_FAIRLUCK_PORT', '6379'),
        'database' => env('REDIS_FAIRLUCK_DB', '0'),
        'read_timeout' => 2.0,
        'timeout' => 2.0,
    ],
];
