<?php

declare(strict_types=1);

namespace App\Admin\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A colour typed or pasted as HEX (<x-panel.color-input>, `$form->color()`): #RGB, RGB, #RRGGBB or RRGGBB, any case. normalize() gives the one shape that is
 * stored, #RRGGBB in upper case, and null for anything else; the rule refuses what normalize() refuses (an empty value is left to `required` / `nullable`).
 */
final class PanelHexColor implements ValidationRule
{
    public static function normalize(?string $value): ?string
    {
        $value = preg_replace('/\s+/u', '', (string) $value);
        if (preg_match('/\A#?([0-9a-f])([0-9a-f])([0-9a-f])\z/Di', $value, $m)) {
            return strtoupper('#' . $m[1] . $m[1] . $m[2] . $m[2] . $m[3] . $m[3]);
        }

        return preg_match('/\A#?([0-9a-f]{6})\z/Di', $value, $m) ? strtoupper('#' . $m[1]) : null;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || self::normalize($value) === null) {
            $fail('validation.panel_hex_color')->translate();
        }
    }
}
