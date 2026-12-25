<?php

declare(strict_types=1);

namespace Modules\Profile\PersonalData\Rules;

use Carbon\Carbon;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A date of birth that makes the person at least 18 today. Only a real calendar date written Y-m-d counts (Arabic digits are read as the
 * writer reads them): "-30 years", "0000-00-00", "2000-02-31" and every other text Carbon would take for a date are not a date of birth.
 */
final class AtLeast18 implements ValidationRule
{
    public const MIN_AGE = 18;

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '') {
            return;
        }

        $born = is_string($value) ? self::date($value) : null;
        if ($born === null) {
            $fail(__('Please select your date of birth'));

            return;
        }

        if ($born->isFuture() || $born->age < self::MIN_AGE) {
            $fail(__("sorry you can't use this app because you are Under 18"));
        }
    }

    /** the date of $value when it is a real Y-m-d calendar date (ASCII or Arabic digits), else null */
    public static function date(string $value): ?Carbon
    {
        $ascii = str_replace(['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'], ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'], $value);
        // The web form shows the picked day first (25-12-2001) and some builds send it
        // exactly as shown; read that order too and store Y-m-d, instead of refusing
        // the first-info submit with a validation error.
        if (preg_match('/\A(\d{2})[-\/](\d{2})[-\/](\d{4})\z/D', $ascii, $m) === 1) {
            $ascii = $m[3].'-'.$m[2].'-'.$m[1];
        }
        if (preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/D', $ascii, $m) !== 1 || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1]) || (int) $m[1] < 1900) {
            return null;
        }

        return Carbon::createFromFormat('!Y-m-d', $ascii);
    }

    /** the Y-m-d to store for a birthday that passes this rule, or null when it does not */
    public static function storable(string $value): ?string
    {
        $born = self::date($value);

        return $born === null || $born->isFuture() || $born->age < self::MIN_AGE ? null : $born->format('Y-m-d');
    }
}
