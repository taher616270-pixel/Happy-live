<?php

declare(strict_types=1);

namespace Modules\Chat\Support;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

final class MessageLength implements ValidationRule
{
    public const MAX_CHARACTERS = 20000;

    public const MAX_BYTES = 65535;

    public static function fits(string $text): bool
    {
        return mb_strlen($text, 'UTF-8') <= self::MAX_CHARACTERS && strlen($text) <= self::MAX_BYTES;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && ! self::fits($value)) {
            $fail(__('A message is too long. The most is :max characters, and emoji take more room than letters', ['max' => self::MAX_CHARACTERS]));
        }
    }
}
