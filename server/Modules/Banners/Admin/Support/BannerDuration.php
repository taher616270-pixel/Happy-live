<?php

namespace Modules\Banners\Admin\Support;

/**
 * The display duration of a banner is ONE field for the three units (#703), so its ceiling depends on the unit chosen beside it:
 * a count that pushes end_at past the timestamp range (2038) is a 500 at the insert.
 */
final class BannerDuration
{
    /** unit (the `form` select) => the most the count may be: 10 years of hours, 10 years of days, 10 years of months */
    public const MAX = [1 => 87600, 2 => 3650, 3 => 120];

    public static function rule(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail): void {
            $max = self::MAX[(int) request('form')] ?? null;
            if ($max !== null && $value !== null && $value !== '' && (int) $value > $max) {
                $fail(__('validation.max.numeric', ['attribute' => __('duration'), 'max' => $max]));
            }
        };
    }
}
