<?php

namespace Modules\Chat\Support\LinkPreview;

use App\Services\Media\MediaFileService;
use Illuminate\Support\Facades\Storage;

final class PreviewImage
{
    public const MAX_BYTES = 2 * 1024 * 1024;

    public const MAX_PIXELS = 4_000_000;

    public const REFRESH_AFTER_SECONDS = 86400;

    public const WIDTH = 640;

    public const FOLDER = 'chat/link-previews';

    public const TYPES = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];

    public function __construct(private SafeFetcher $fetcher)
    {
    }

    public function store(string $url, float $seconds = SafeFetcher::BUDGET_SECONDS): ?string
    {
        $path = self::FOLDER . '/' . substr(sha1($url), 0, 2) . '/' . sha1($url) . '.jpg';
        $disk = Storage::disk(MediaFileService::webDisk());
        if ($disk->exists($path)) {
            if (time() - (int) $disk->lastModified($path) > self::REFRESH_AFTER_SECONDS) {
                $disk->put($path, (string) $disk->get($path));
            }

            return $path;
        }

        $answer = $this->fetcher->get($url, 'image/webp,image/png,image/jpeg,image/gif;q=0.8', self::TYPES, self::MAX_BYTES, $seconds);
        if ($answer === null || $answer['truncated']) {
            return null;
        }
        $jpeg = self::asJpeg($answer['body']);
        if ($jpeg === null) {
            return null;
        }
        $disk->put($path, $jpeg);

        return $path;
    }

    public static function fitsInMemory(int $width, int $height, int $limit, int $used): bool
    {
        if ($limit < 0) {
            return true;
        }

        return $width * $height * 5 + 16 * 1024 * 1024 < $limit - $used;
    }

    private static function memoryLimit(): int
    {
        $raw = trim((string) ini_get('memory_limit'));
        if ($raw === '' || $raw === '-1') {
            return -1;
        }
        $number = (int) $raw;

        return match (strtolower(substr($raw, -1))) {
            'g' => $number * 1024 ** 3,
            'm' => $number * 1024 ** 2,
            'k' => $number * 1024,
            default => $number,
        };
    }

    public static function asJpeg(string $bytes): ?string
    {
        if (! function_exists('imagecreatefromstring')) {
            return null;
        }
        $info = @getimagesizefromstring($bytes);
        if ($info === false || $info[0] < 1 || $info[1] < 1 || $info[0] * $info[1] > self::MAX_PIXELS || ! in_array($info['mime'] ?? '', self::TYPES, true)
            || ! self::fitsInMemory($info[0], $info[1], self::memoryLimit(), memory_get_usage())) {
            return null;
        }
        $source = @imagecreatefromstring($bytes);
        if ($source === false) {
            return null;
        }

        $width = imagesx($source);
        $height = imagesy($source);
        $newWidth = min($width, self::WIDTH);
        $newHeight = max(1, (int) round($height * $newWidth / $width));
        $canvas = imagecreatetruecolor($newWidth, $newHeight);
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

        ob_start();
        $ok = imagejpeg($canvas, null, 82);
        $jpeg = (string) ob_get_clean();
        imagedestroy($source);
        imagedestroy($canvas);

        return $ok && $jpeg !== '' ? $jpeg : null;
    }
}
