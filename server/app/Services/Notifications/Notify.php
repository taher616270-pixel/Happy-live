<?php

namespace App\Services\Notifications;

/** Short door to the channel: Notify::feature('slug', 'type')->to($ids)->send([...]). */
final class Notify
{
    public static function feature(string $slug, string $type): NotificationChannel
    {
        return NotificationChannel::feature($slug, $type);
    }
}
