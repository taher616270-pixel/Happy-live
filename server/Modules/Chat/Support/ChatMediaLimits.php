<?php

namespace Modules\Chat\Support;

use App\Services\SettingsService;

final class ChatMediaLimits
{
    public const TYPES_KEY = 'feature.chat.media_types';

    public const FILE_MB_KEY = 'feature.chat.max_file_mb';

    public const VIDEO_MB_KEY = 'feature.chat.max_video_mb';

    public const DEFAULT_FILE_MB = 10;

    public const DEFAULT_VIDEO_MB = 200;

    public const MAX_MB = 500;

    public const KINDS = [
        'image' => ['jpeg', 'jpg', 'png'],
        'gif' => ['gif'],
        'video' => ['mp4'],
        'audio' => ['mp3', 'wav', 'm4a'],
        'pdf' => ['pdf'],
    ];

    public static function allowedKinds(): array
    {
        $stored = (new SettingsService())->get(self::TYPES_KEY);
        if (! is_string($stored)) {
            return array_keys(self::KINDS);
        }
        $chosen = array_filter(array_map('trim', explode(',', $stored)));

        return array_values(array_filter(array_keys(self::KINDS), fn (string $kind) => in_array($kind, $chosen, true)));
    }

    public static function allows(string $kind): bool
    {
        return in_array($kind, self::allowedKinds(), true);
    }

    public static function allExtensions(): array
    {
        return array_merge([], ...array_values(self::KINDS));
    }

    public static function extensions(): array
    {
        return array_merge([], ...array_map(fn (string $kind) => self::KINDS[$kind], self::allowedKinds()));
    }

    public static function fileMb(): int
    {
        return self::mb(self::FILE_MB_KEY, self::DEFAULT_FILE_MB);
    }

    public static function videoMb(): int
    {
        return self::mb(self::VIDEO_MB_KEY, self::DEFAULT_VIDEO_MB);
    }

    private static function mb(string $key, int $default): int
    {
        $value = (new SettingsService())->get($key);

        return is_numeric($value) && (int) $value >= 1 && (int) $value <= self::MAX_MB ? (int) $value : $default;
    }
}
