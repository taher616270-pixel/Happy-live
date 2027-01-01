<?php

declare(strict_types=1);

namespace Modules\Vip\Support;

/**
 * The files a level's two picture columns (img, background_img) may hold on the panel's upload disk. A column is plain text and the disk the
 * panel uploads to also holds what other features keep there (chat media, avatars), so a delete removes only what the panel's own upload could
 * have written: a plain path under its image or file folder (admin.upload.directory, images/ and files/). Any other value is not a file of the
 * level and is left where it is. The same rule the store keeps for the pictures of a product (Mall WarePictures), written here because the VIP
 * feature stands without the store.
 */
final class LevelPictures
{
    /**
     * @param array<int, mixed> $values what the two columns hold
     *
     * @return list<string> the values that are a file of the panel's own upload, once each
     */
    public static function uploadsAmong(array $values): array
    {
        return array_values(array_unique(array_filter($values, fn ($value) => is_string($value) && self::isAnUpload($value))));
    }

    /**
     * Could the panel's upload have written this path: under the image or the file folder, and every part after it a plain name.
     */
    public static function isAnUpload(string $path): bool
    {
        // the disk reads a backslash as a slash (images/..\chat\x is chat/x) and refuses a control character, so neither is in a name the panel gave
        if (str_contains($path, '\\') || preg_match('/\p{C}/u', $path) !== 0) {
            return false;
        }

        foreach (['image', 'file'] as $kind) {
            $folder = trim((string) config("admin.upload.directory.{$kind}"), '/');
            if ($folder === '' || ! str_starts_with($path, $folder . '/')) {
                continue;
            }
            foreach (explode('/', substr($path, strlen($folder) + 1)) as $name) {
                // an empty part (images/, images//x), "." and ".." climbing out of the folder, and a hidden name are not names the panel gives
                if ($name === '' || $name[0] === '.') {
                    return false;
                }
            }

            return true;
        }

        return false;
    }
}
