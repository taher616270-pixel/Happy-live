<?php

namespace Modules\Profile\PersonalData\Support;

use App\Helpers\Common;

/**
 * The country flags are part of the profile: `countries.flag` is `images/flags/<iso2>.svg`, and getImagePath() turns that into a URL of the
 * disk the deployment serves its media from (Common::webDisk(): the default disk when it has a url, else `public`). The 256 svg files ship
 * in the feature's Resources/public/images/flags (published to public/images/flags with it); this puts a copy on that disk when it is missing, so the URL answers on local and on S3 alike.
 * Idempotent: a file already there is not written again.
 */
final class FlagLibrary
{
    public const DIR = 'images/flags';

    /** @return array{copied:int, present:int, failed:int} */
    public static function syncToStorage(?string $disk = null): array
    {
        $disk ??= Common::webDisk();
        $copied = $present = $failed = 0;

        foreach (glob(module_path('Profile', 'Resources/public/' . self::DIR . '/*.svg')) ?: [] as $localPath) {
            $objectPath = self::DIR . '/' . basename($localPath);
            try {
                self::putIfMissing($objectPath, (string) file_get_contents($localPath), $disk, 'public') ? $copied++ : $present++;
            } catch (\Throwable) {
                $failed++;
            }
        }

        return compact('copied', 'present', 'failed');
    }

    /** putBytes() only when nothing is at the path yet; true when it wrote. */
    private static function putIfMissing(string $path, string $bytes, ?string $disk = null, ?string $visibility = null): bool
    {
        if (\Illuminate\Support\Facades\Storage::disk($disk ?? \App\Services\Media\MediaFileService::webDisk())->exists($path)) {
            return false;
        }
        \App\Services\Media\MediaFileService::putBytes($path, $bytes, $disk, $visibility);

        return true;
    }
}
