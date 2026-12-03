<?php

namespace Modules\Chat\Support;

use Illuminate\Support\Facades\Log;
use Psr\Log\LoggerInterface;

final class ChatLog
{
    public static function logger(): LoggerInterface
    {
        return Log::build([
            'driver' => 'daily',
            'path' => storage_path('logs/chat.log'),
            'level' => config('logging.channels.daily.level', 'debug'),
            'days' => 14,
        ]);
    }
}
