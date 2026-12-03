<?php

declare(strict_types=1);

namespace App\Support\NullPorts;

use App\Contracts\AnimatedMediaPort;
use App\Services\Media\MediaTypeDetector;
use Illuminate\Http\UploadedFile;

/** Without the animated_media feature: the only kind is a still picture, and a picture is shown as one. */
final class NullAnimatedMedia implements AnimatedMediaPort
{
    public function types(): array
    {
        return ['image'];
    }

    public function detect(UploadedFile|string $file): string
    {
        $type = $file instanceof UploadedFile ? MediaTypeDetector::detect($file) : MediaTypeDetector::detectPath($file);

        return $type === MediaTypeDetector::IMAGE ? 'image' : 'unknown';
    }

    public function formOptions(?array $only = null, string $imageKey = MediaTypeDetector::IMAGE): array
    {
        return $only !== null && ! in_array('image', $only, true) ? [] : [$imageKey => __('image:(jpg, jpeg, png,gif, bmp, tiff, svg, webp, mov, avi, wmv, flv, mkv, webm)')];
    }

    public function preview(string $field, ?string $url = null, ?string $type = null): string
    {
        $url = trim((string) $url);

        return $url === '' ? '' : '<div class="pnl-pi"><img src="' . e($url) . '" alt="" loading="lazy"></div>';
    }
}
