<?php

declare(strict_types=1);

namespace App\Support;

use App\Helpers\Common;
use App\Services\Media\MediaFileService;
use App\Services\SettingsService;
use Illuminate\Http\UploadedFile;

/**
 * The login screen's background video. One mp4 the panel uploads on the app-appearance page; the app reads
 * `login_background_video` (full URL or null) and `login_background_video_version` from the public app-check
 * answer, downloads the file once and downloads it again only when the version changes.
 *
 * Stored in `settings`: login_background_video (disk path) + login_background_video_version (unix time of the
 * last change). No migration.
 *
 * Contract: every upload is stored under a NEW random file name (Common::upload: 32 hex chars), so a replaced
 * video always has a new URL; an app cache keyed by URL can never serve the old file for the new one.
 */
final class LoginBackgroundVideo
{
    public const PATH_KEY = 'login_background_video';
    public const VERSION_KEY = 'login_background_video_version';
    public const FOLDER = 'login-video';
    public const MAX_MB = 10;
    public const MIMES = ['video/mp4'];

    /** @return array{login_background_video:?string,login_background_video_version:?int} */
    public static function payload(): array
    {
        $path = self::path();
        if ($path === null) {
            return ['login_background_video' => null, 'login_background_video_version' => null];
        }

        $url = (string) getImagePath($path);
        if (! preg_match('#^https?://#i', $url)) {
            $url = url($url); // a local-disk client without a disk url: the app needs an absolute address
        }

        return [
            'login_background_video' => $url,
            'login_background_video_version' => (int) SettingsService::getSettingValue(self::VERSION_KEY),
        ];
    }

    public static function path(): ?string
    {
        $path = trim((string) SettingsService::getSettingValue(self::PATH_KEY));

        return $path === '' ? null : $path;
    }

    /** Stores the new file, points the setting at it, then drops the previous file. */
    public static function replace(UploadedFile $file): void
    {
        $old = self::path();
        $new = str_replace(chr(92), '/', Common::upload(self::FOLDER, $file, null, self::MIMES, self::MAX_MB));

        $settings = new SettingsService();
        $settings->set(self::PATH_KEY, $new);
        $settings->set(self::VERSION_KEY, (string) now()->timestamp);

        self::dropFile($old);
    }

    public static function remove(): void
    {
        $old = self::path();

        $settings = new SettingsService();
        $settings->set(self::PATH_KEY, '');
        $settings->set(self::VERSION_KEY, (string) now()->timestamp);

        self::dropFile($old);
    }

    /** Only a file this feature's own upload put under its folder; never a path from anywhere else. */
    private static function dropFile(?string $path): void
    {
        if ($path === null) {
            return;
        }
        $normalized = str_replace(chr(92), '/', $path);
        if (! str_starts_with($normalized, self::FOLDER . '/') || str_contains($normalized, '..')) {
            return;
        }

        MediaFileService::deleteImage($normalized);
    }
}
