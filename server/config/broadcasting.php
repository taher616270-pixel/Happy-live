<?php
return [

    /*
    |--------------------------------------------------------------------------
    | Default Broadcaster
    |--------------------------------------------------------------------------
    |
    | The realtime channel is the hosted Pusher service. In normal app/web
    | requests the BroadcastServiceProvider promotes the default to "pusher";
    | the inert default is kept for test/CLI environments (BROADCAST_DRIVER=null/log).
    |
    */

    'default' => env('BROADCAST_DRIVER', 'null'),

    /*
    |--------------------------------------------------------------------------
    | Broadcast Connections
    |--------------------------------------------------------------------------
    |
    | The Pusher keys are the panel's Third Party Settings > Pusher tab (settings table);
    | the env values below are only the fallback while a row is blank
    | (App\Services\RealtimeGate::credentials()).
    |
    */

    'connections' => [

        'pusher' => [
            'driver' => 'pusher',
            'app_id' => env('PUSHER_APP_ID'),
            'key' => env('PUSHER_APP_KEY'),
            'secret' => env('PUSHER_APP_SECRET'),
            'cluster' => env('PUSHER_APP_CLUSTER'),
            // 32 random bytes, base64: the master key of the end-to-end encrypted channels (private-encrypted-*); the settings row
            // pusher_encryption_master_key wins, this is the fallback (RealtimeGate::encryptionMasterKey())
            'encryption_master_key_base64' => env('PUSHER_ENCRYPTION_MASTER_KEY_BASE64'),
            // Keep the synchronous publish fast so a slow Pusher never stalls
            // the request that triggered the broadcast.
            'timeout' => env('PUSHER_HTTP_TIMEOUT', 3),
        ],

        'log' => [
            'driver' => 'log',
        ],

        'null' => [
            'driver' => 'null',
        ],

    ],

];
