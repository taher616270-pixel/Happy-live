<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Filesystem Disk
    |--------------------------------------------------------------------------
    |
    | Here you may specify the default filesystem disk that should be used
    | by the framework. The "local" disk, as well as a variety of cloud
    | based disks are available to your application. Just store away!
    |
    */

    'default' => env('FILESYSTEM_DRIVER', 'durable'),

    // Optional absolute base for media URLs; when unset the active disk's URL
    // is used (a feature's admin controller).
    'media_base_url' => env('MEDIA_BASE_URL'),

    /*
    |--------------------------------------------------------------------------
    | Filesystem Disks
    |--------------------------------------------------------------------------
    |
    | Here you may configure as many filesystem "disks" as you wish, and you
    | may even configure multiple disks of the same driver. Defaults have
    | been setup for each driver as an example of the required options.
    |
    | Supported Drivers: "local", "ftp", "sftp", "s3"
    |
    */

    'disks' => [

        'local' => [
            'driver' => 'durable',
            'prefix' => '',
            'url' => env('APP_URL').'/storage',
            'visibility' => 'public',
        ],

        // Uploads kept in the database: the container disk is replaced on
        // every redeploy, so panel/app uploads written to it disappeared
        // from the panel and the app (see App\Support\DurableUploads).
        'durable' => [
            'driver' => 'durable',
            'prefix' => '',
            'url' => env('APP_URL').'/storage',
            'visibility' => 'public',
        ],

        'public' => [
            'driver' => 'durable',
            'prefix' => '',
            'url' => env('APP_URL').'/storage',
            'visibility' => 'public',
            'path' => ''
        ],


        'conversation' => [
            'driver' => 'durable',
            'prefix' => 'conversation',
            'url' => env('APP_URL').'/storage',
            'visibility' => 'public',
            'path' => 'conversation',
        ],

        'admin' => [
            'driver' => 'durable',
            'prefix' => '',
            'url' => env('APP_URL').'/storage',
            'visibility' => 'public',
            'path' => '',
        ],


        'custom' => [
            'driver' => 'durable',
            'prefix' => '',
            'url' => env('APP_URL').'/storage',
            'visibility' => 'public',
        ],

        'unions' => [
            'driver' => 'durable',
            'prefix' => 'unions',
            'url' => env('APP_URL').'/storage',
            'visibility' => 'public',
            'path' => 'unions'
        ],

        'images' => [
            'driver' => 'durable',
            'prefix' => 'images',
            'url' => env('APP_URL').'/storage',
            'visibility' => 'public',
            'path' => 'images'
        ],

        'videos' => [
            'driver' => 'durable',
            'prefix' => 'videos',
            'url' => env('APP_URL').'/storage',
            'visibility' => 'public',
            'path' => 'videos'
        ],

        's3' => [
            'driver' => 's3',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION'),
            'bucket' => env('AWS_BUCKET'),
            'url' => env('AWS_URL'),
            'endpoint' => env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
        ],


    ],

    /*
    |--------------------------------------------------------------------------
    | Symbolic Links
    |--------------------------------------------------------------------------
    |
    | Here you may configure the symbolic links that will be created when the
    | `storage:link` Artisan command is executed. The array keys should be
    | the locations of the links and the values should be their targets.

    |
    */

    'links' => [
        public_path('storage') => storage_path('app/public'),
    ],

];
