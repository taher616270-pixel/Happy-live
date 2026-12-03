<?php

declare(strict_types=1);

namespace Modules\Events\Support;

use Carbon\Carbon;
use Closure;
use DateTimeInterface;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * The weekly events run Sunday to Saturday (owner 11-27): a round starts on a Sunday, and its `end_date` (the start + a week) is the next Sunday,
 * so the board window `[start 00:00, end 00:00]` is exactly the seven days. The Sunday is worked out here, in the events, with Carbon.
 */
final class SundayStart
{
    public const SUNDAY = Carbon::SUNDAY;

    /** the day itself when it is a Sunday, else the next Sunday (at 00:00) */
    public static function onOrAfter(DateTimeInterface|string $date): Carbon
    {
        $day = Carbon::parse($date)->startOfDay();

        return $day->isSunday() ? $day : $day->next(Carbon::SUNDAY);
    }

    public static function isSunday(DateTimeInterface|string $date): bool
    {
        return Carbon::parse($date)->isSunday();
    }

    /**
     * The validation rule of a round's start date in the panel forms: a date that is not a Sunday is refused.
     * `$current` is the start date a round being edited already has: editing something else of a round that is not on a Sunday yet is not refused.
     */
    public static function rule(?string $current = null): ValidationRule
    {
        return new class($current) implements ValidationRule {
            public function __construct(private readonly ?string $current) {}

            public function validate(string $attribute, mixed $value, Closure $fail): void
            {
                try {
                    if ($this->current !== null && Carbon::parse((string) $value)->toDateString() === Carbon::parse($this->current)->toDateString()) {
                        return;
                    }
                    $sunday = SundayStart::isSunday((string) $value);
                } catch (\Throwable) {
                    $sunday = false;
                }
                if (! $sunday) {
                    $fail('events::admin.start_must_be_sunday')->translate();
                }
            }
        };
    }
}
