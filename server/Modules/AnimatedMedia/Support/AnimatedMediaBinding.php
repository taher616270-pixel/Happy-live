<?php

declare(strict_types=1);

namespace Modules\AnimatedMedia\Support;

use App\Contracts\AnimatedMediaPort;
use Illuminate\Http\UploadedFile;

/** The feature's answer to the base's AnimatedMediaPort (bound in the provider over the base's NullAnimatedMedia). */
final class AnimatedMediaBinding implements AnimatedMediaPort
{
    public function types(): array
    {
        return AnimatedMedia::types();
    }

    public function detect(UploadedFile|string $file): string
    {
        return AnimatedMedia::detect($file) ?? 'unknown';
    }

    public function formOptions(?array $only = null, string $imageKey = 'png'): array
    {
        return AnimatedMedia::formOptions($only, $imageKey);
    }

    public function preview(string $field, ?string $url = null, ?string $type = null): string
    {
        return AnimatedMedia::preview($field, $url, $type);
    }
}
