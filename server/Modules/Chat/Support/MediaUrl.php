<?php

namespace Modules\Chat\Support;

final class MediaUrl
{
    public static function of(?string $file): ?string
    {
        if ($file === null || trim($file) === '') {
            return null;
        }
        $file = trim($file);
        $disk = rtrim((string) getDriverUrl(), '/');
        if ($disk !== '' && str_starts_with($file, $disk . '/')) {
            return substr($file, strlen($disk) + 1);
        }
        if (preg_match('#^https?://#i', $file) !== 1) {
            return ltrim($file, '/');
        }

        return $file;
    }

    public static function absolute(?string $file): ?string
    {
        if ($file === null || trim($file) === '') {
            return null;
        }
        $file = trim($file);
        if (preg_match('#^https?://\S+$#i', $file) === 1) {
            return $file;
        }
        $disk = rtrim((string) getDriverUrl(), '/');

        return $disk === '' ? null : $disk . '/' . ltrim($file, '/');
    }
}
