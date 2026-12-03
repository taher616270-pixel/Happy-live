<?php

namespace Modules\Chat\Support;

use Closure;
use Illuminate\Http\UploadedFile;

class UploadedFiles
{
    public static function rule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (! self::valid($value)) {
                $fail(__('The file could not be read'));
            }
        };
    }

    public static function valid(mixed $value): bool
    {
        if ($value === null || is_string($value) || $value instanceof UploadedFile) {
            return true;
        }

        return is_array($value) && array_is_list($value) && $value !== []
            && count(array_filter($value, fn ($item) => $item instanceof UploadedFile)) === count($value);
    }

    public static function list(mixed $files): array
    {
        if ($files instanceof UploadedFile) {
            return [$files];
        }

        return is_array($files) ? array_values(array_filter($files, fn ($f) => $f instanceof UploadedFile)) : [];
    }
}
