<?php

declare(strict_types=1);

namespace Modules\Profile\Support;

use App\Services\Media\MediaFileService;
use App\Services\SettingsService;

/**
 * The cover a person without cover photos is shown. The admin's own upload (the setting `profile_default_cover`) wins; without one it is the
 * picture the feature ships (BUNDLED, a file of the feature's public folder). A server that ships none answers an empty link and the app draws the
 * one it carries.
 */
final class DefaultCover
{
    public const KEY = 'profile_default_cover';

    /** where the shipped picture lives under public/ (replace the file, not this name) */
    public const BUNDLED = 'images/profile-default-cover.jpg';

    /** the stored path of the admin's upload, or null when there is none */
    public static function uploaded(): ?string
    {
        $path = trim((string) (new SettingsService())->get(self::KEY, ''));

        return $path === '' ? null : $path;
    }

    public static function hasBundled(): bool
    {
        return is_file(public_path(self::BUNDLED));
    }

    /** the stored path the picture comes from now: the upload, else the shipped file, else null */
    public static function path(): ?string
    {
        return self::uploaded() ?? (self::hasBundled() ? self::BUNDLED : null);
    }

    /** the full link the app draws; '' when there is nothing to draw */
    public static function url(): string
    {
        $path = self::path();
        if ($path === null) {
            return '';
        }
        $link = (string) getImagePath($path);

        return preg_match('#^https?://#i', $link) === 1 ? $link : url($link);
    }

    public static function store(\Illuminate\Http\UploadedFile $file): void
    {
        $old = self::uploaded();
        $path = MediaFileService::upload('images', $file, null, ['image/jpeg', 'image/png', 'image/webp'], 5);
        (new SettingsService())->set(self::KEY, $path);
        if ($old !== null && $old !== $path) {
            MediaFileService::deleteImage($old);
        }
    }

    /** back to the shipped picture: the setting goes and so does the upload */
    public static function reset(): void
    {
        $old = self::uploaded();
        (new SettingsService())->set(self::KEY, '');
        if ($old !== null) {
            MediaFileService::deleteImage($old);
        }
    }
}
