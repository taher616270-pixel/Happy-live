<?php

// merged into filesystems.disks by the feature provider (the base config/filesystems.php names no feature)
return [
    'rooms' => [
        'driver' => 'local',
        'root' => storage_path('app/public/rooms'),
        'url' => env('APP_URL') . '/storage',
        'visibility' => 'public',
        'path' => 'rooms',
    ],
];
