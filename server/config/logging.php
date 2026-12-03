<?php

use Monolog\Handler\NullHandler;
use Monolog\Handler\StreamHandler;
use Monolog\Handler\SyslogUdpHandler;

return [

    /*
    |--------------------------------------------------------------------------
    | Default Log Channel
    |--------------------------------------------------------------------------
    |
    | This option defines the default log channel that gets used when writing
    | messages to the logs. The name specified in this option should match
    | one of the channels defined in the "channels" configuration array.
    |
    */

    'default' => env('LOG_CHANNEL', 'stack'),

    /*
    |--------------------------------------------------------------------------
    | Deprecations Log Channel
    |--------------------------------------------------------------------------
    |
    | This option controls the log channel that should be used to log warnings
    | regarding deprecated PHP and library features. This allows you to get
    | your application ready for upcoming major versions of dependencies.
    |
    | env()'s default stands in only for a variable that is not set. A server .env that has the line with nothing after the = gives '',
    | Laravel looks for a channel with that name, finds none and writes every deprecation to its emergency log; an empty value means "null".
    |
    */

    'deprecations' => env('LOG_DEPRECATIONS_CHANNEL') ?: 'null',

    /*
    |--------------------------------------------------------------------------
    | Log Channels
    |--------------------------------------------------------------------------
    |
    | Here you may configure the log channels for your application. Out of
    | the box, Laravel uses the Monolog PHP logging library. This gives
    | you a variety of powerful log handlers / formatters to utilize.
    |
    | Available Drivers: "single", "daily", "slack", "syslog",
    |                    "errorlog", "monolog",
    |                    "custom", "stack"
    |
    */

    'channels' => [
        'stack' => [
            'driver' => 'stack',
            'channels' => ['daily'],
            'ignore_exceptions' => false,
        ],

        'single' => [
            'driver' => 'single',
            'path' => storage_path('logs/laravel.log'),
            'level' => env('LOG_LEVEL', 'debug'),
        ],

        'daily' => [
            'driver' => 'daily',
            'path' => storage_path('logs/laravel.log'),
            'level' => env('LOG_LEVEL', 'debug'),

            // Configurable, and lower by default. A hardcoded 14 is 14 days of
            // whatever the app happens to write, and one noisy day can be a
            // single file of hundreds of MB (a dropped Redis connection logged
            // the same line over a hundred thousand times). Seven days is enough to investigate yesterday;
            // a client that needs longer sets LOG_DAILY_DAYS.
            'days' => (int) env('LOG_DAILY_DAYS', 7),
        ],

        'slack' => [
            'driver' => 'slack',
            'url' => env('LOG_SLACK_WEBHOOK_URL'),
            'username' => 'Laravel Log',
            'emoji' => ':boom:',
            'level' => env('LOG_LEVEL', 'critical'),
        ],

        'papertrail' => [
            'driver' => 'monolog',
            'level' => env('LOG_LEVEL', 'debug'),
            'handler' => SyslogUdpHandler::class,
            'handler_with' => [
                'host' => env('PAPERTRAIL_URL'),
                'port' => env('PAPERTRAIL_PORT'),
            ],
        ],

        'stderr' => [
            'driver' => 'monolog',
            'level' => env('LOG_LEVEL', 'debug'),
            'handler' => StreamHandler::class,
            'formatter' => env('LOG_STDERR_FORMATTER'),
            'with' => [
                'stream' => 'php://stderr',
            ],
        ],
        'syslog' => [
            'driver' => 'syslog',
            'level' => env('LOG_LEVEL', 'debug'),
        ],

        'errorlog' => [
            'driver' => 'errorlog',
            'level' => env('LOG_LEVEL', 'debug'),
        ],

        'null' => [
            'driver' => 'monolog',
            'handler' => NullHandler::class,
        ],

        // The channel Laravel writes every PHP deprecation to. It is defined here, always: when the framework finds it undefined it
        // answers each deprecation with an EMERGENCY line "Log [deprecations] is not defined" (10 000 lines from two panel pages).
        // It is a black hole unless LOG_DEPRECATIONS_CHANNEL names one of the channels of this file; a name that is not one is a black hole too.
        'deprecations' => (static function (): array {
            $own = ['stack', 'single', 'daily', 'slack', 'papertrail', 'stderr', 'syslog', 'errorlog'];
            $wanted = (string) env('LOG_DEPRECATIONS_CHANNEL', '');

            return in_array($wanted, $own, true)
                ? ['driver' => 'stack', 'channels' => [$wanted], 'ignore_exceptions' => true]
                : ['driver' => 'monolog', 'handler' => NullHandler::class];
        })(),

        'emergency' => [
            'path' => storage_path('logs/laravel.log'),
        ],

        'custom_log' => [
            'driver' => 'daily',
            'path' => storage_path('logs/custom.log'),
            'level' => 'debug',
            'days' => 14,
        ],

    ],

];
