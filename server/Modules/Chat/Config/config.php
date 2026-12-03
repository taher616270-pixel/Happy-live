<?php

return [
    'name' => 'Chat',

    'rooms_queue' => env('CHAT_ROOMS_QUEUE'),

    'seq' => [
        'driver' => env('CHAT_SEQ_DRIVER', 'db'),

        'redis_key_prefix' => env('CHAT_SEQ_REDIS_PREFIX', 'chat:room:'),

        'redis_connection' => env('CHAT_SEQ_REDIS_CONNECTION', 'default'),
    ],
];
