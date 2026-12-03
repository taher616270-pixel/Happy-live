<?php

declare(strict_types=1);

namespace App\Support;

use App\Services\Media\MediaFileService;
use App\Services\SettingsService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/**
 * The app's loading icon, set from the panel (General Settings > App Appearance). The app reads it from the public app-check answer as
 * `branding.loader` = {type, url, tint, spin_seconds, version}: type default (the app draws its own; url and tint null), lottie (a JSON file), gif, webp, or png
 * (the app spins it, one turn in spin_seconds: 0.5 to 3, default 1). One file at most, up to 300 KB; every upload is stored under a NEW random name, so a replaced icon always has a new URL.
 *
 * Stored in `settings`: loader_type, loader_path (disk path), loader_tint (#RRGGBB or ''), loader_spin (seconds), loader_version (unix time of the last change).
 * No migration.
 */
final class BrandLoader
{
    public const TYPES = ['default', 'lottie', 'gif', 'webp', 'png'];
    public const FOLDER = 'brand-loader';
    public const MAX_KB = 300;
    public const SPIN_MIN = 0.5;
    public const SPIN_MAX = 3.0;

    /** @return array{branding:array{loader:array{type:string,url:?string,tint:?string,spin_seconds:float,version:int}}} */
    public static function payload(): array
    {
        $type = self::type();
        $path = self::path();
        $url = null;
        if ($type !== 'default' && $path !== null) {
            $url = (string) getImagePath($path);
            if (! preg_match('#^https?://#i', $url)) {
                $url = url($url); // a local-disk client without a disk url: the app needs an absolute address
            }
        }
        $tint = $url === null ? null : self::tint();

        return ['branding' => ['loader' => [
            'type' => $url === null ? 'default' : $type,
            'url' => $url,
            'tint' => $tint,
            'spin_seconds' => self::spin(),
            'version' => (int) SettingsService::getSettingValue('loader_version'),
        ]]];
    }

    /** The same file as one top-level answer key (`loading_animation_url`): an absolute https address of a Lottie, GIF or WebP file; '' = the app's own spinner (a spinning PNG is not an animation file). */
    public static function animationUrl(): string
    {
        $loader = self::payload()['branding']['loader'];

        return in_array($loader['type'], ['lottie', 'gif', 'webp'], true) ? (string) $loader['url'] : '';
    }

    public static function type(): string
    {
        $type = (string) SettingsService::getSettingValue('loader_type');

        return in_array($type, self::TYPES, true) ? $type : 'default';
    }

    public static function path(): ?string
    {
        $path = trim((string) SettingsService::getSettingValue('loader_path'));

        return $path === '' ? null : $path;
    }

    public static function tint(): ?string
    {
        $tint = (string) SettingsService::getSettingValue('loader_tint');

        return self::validTint($tint) && $tint !== '' ? strtoupper($tint) : null;
    }

    /** one turn of the spinning PNG, in seconds */
    public static function spin(): float
    {
        $value = SettingsService::getSettingValue('loader_spin');

        return is_numeric($value) && $value >= self::SPIN_MIN && $value <= self::SPIN_MAX ? round((float) $value, 1) : 1.0;
    }

    public static function validTint(?string $tint): bool
    {
        return $tint === null || $tint === '' || preg_match('/^#[0-9A-Fa-f]{6}$/D', $tint) === 1;
    }

    /**
     * Saves the choice. $type default clears the file. A new $file replaces the stored one; without a file, the stored one stays for
     * the same type and the type may only be one the stored file really is.
     *
     * @throws BrandLoaderRefused with a translation key the screen shows to the admin
     */
    public static function save(string $type, ?UploadedFile $file, ?string $tint, ?float $spinSeconds = null): void
    {
        if (! in_array($type, self::TYPES, true)) {
            throw new BrandLoaderRefused('Choose a loading icon type');
        }
        if (! self::validTint($tint)) {
            throw new BrandLoaderRefused('The tint must be a colour like #1A2B3C');
        }

        if ($spinSeconds !== null && ($spinSeconds < self::SPIN_MIN || $spinSeconds > self::SPIN_MAX)) {
            throw new BrandLoaderRefused('The spin time must be between 0.5 and 3 seconds');
        }

        $old = self::path();
        $new = $old;

        if ($type === 'default') {
            $new = null;
        } elseif ($file !== null) {
            $new = self::store($type, $file);
        } elseif ($old === null || ! str_ends_with($old, '.' . ($type === 'lottie' ? 'json' : $type))) {
            throw new BrandLoaderRefused('Upload a file for this loading icon');
        }

        $settings = new SettingsService();
        $settings->set('loader_type', $type);
        $settings->set('loader_path', $new ?? '');
        $settings->set('loader_tint', $type === 'default' ? '' : strtoupper((string) $tint));
        $settings->set('loader_spin', (string) ($spinSeconds ?? 1.0));
        $settings->set('loader_version', (string) now()->timestamp);

        if ($old !== null && $old !== $new) {
            self::dropFile($old);
        }
    }

    /** Checks the file by what it IS (never by its name), then stores it under a random name; returns the disk path. */
    private static function store(string $type, UploadedFile $file): string
    {
        if (! $file->isValid() || $file->getSize() > self::MAX_KB * 1024) {
            throw new BrandLoaderRefused('The loading icon is larger than 300 KB');
        }

        $name = substr(hash('sha256', Str::random(40) . microtime(true)), 0, 32);
        $disk = MediaFileService::webDisk();

        if ($type === 'lottie') {
            $json = (string) file_get_contents($file->getRealPath());
            if (! self::isLottie($json)) {
                throw new BrandLoaderRefused('This is not a Lottie animation file');
            }
            MediaFileService::putBytes(self::FOLDER . '/' . $name . '.json', $json, $disk);

            return self::FOLDER . '/' . $name . '.json';
        }

        if ($file->getMimeType() !== 'image/' . $type) {
            throw new BrandLoaderRefused(['gif' => 'The file is not a GIF image', 'webp' => 'The file is not a WebP image'][$type] ?? 'The file is not a PNG image');
        }
        $file->storeAs(self::FOLDER, $name . '.' . $type, $disk);

        return self::FOLDER . '/' . $name . '.' . $type;
    }

    /** A Lottie file is a JSON object with version, frame rate, in/out points and layers; one that pulls an image from the network is refused. */
    public static function isLottie(string $json): bool
    {
        $data = json_decode($json, true);
        if (! is_array($data) || ! isset($data['v'], $data['fr'], $data['ip'], $data['op']) || ! is_array($data['layers'] ?? null)) {
            return false;
        }
        foreach ((array) ($data['assets'] ?? []) as $asset) {
            foreach (['u', 'p'] as $key) {
                if (is_array($asset) && isset($asset[$key]) && is_string($asset[$key]) && preg_match('#^\s*(https?:)?//#i', $asset[$key])) {
                    return false;
                }
            }
        }

        return true;
    }

    /** Only a file this feature's own upload put under its folder; never a path from anywhere else. */
    private static function dropFile(string $path): void
    {
        $normalized = str_replace(chr(92), '/', $path);
        if (! str_starts_with($normalized, self::FOLDER . '/') || str_contains($normalized, '..')) {
            return;
        }

        MediaFileService::deleteImage($normalized);
    }
}
