<?php
namespace App\Helpers;


class WebPHelper
{

    /** @var array<string, int> the qualities features registered; any other type is encoded at 80 */
    private static array $qualities = [];

    /** A feature gives one of its picture types its own WebP quality (from its provider), as OptimizeMediaJob::registerContext does. */
    public static function registerQuality(string $type, int $quality): void
    {
        self::$qualities[$type] = $quality;
    }

    public static function imageQuality(string $type): int
    {
        return self::$qualities[$type] ?? 80;
    }



}
