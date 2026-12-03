<?php

namespace Modules\Chat\Traits;

use Carbon\Carbon;

trait CreatedAtConvert
{
    function create_at($timeZone = null, $createdAt = null)
    {
        $timeZone = $timeZone && in_array($timeZone, timezone_identifiers_list(), true) ? $timeZone : null;
        $createdAt = Carbon::parse($createdAt ?? now());

        if ($timeZone) {
            $createdAt->setTimezone($timeZone);
        }

        $now = Carbon::now($timeZone ?: 'UTC');

        if ($createdAt->isSameHour($now) || $createdAt->isSameDay($now)) {
            if (app()->getLocale() == 'ar') {
                return self::englishToArabicNumbers($createdAt);
            }
            return $createdAt->isoFormat('h:mm:ss A');
        } else if ($createdAt->isYesterday()) {
            return __('chat::messages.yesterday');
        } else if ($createdAt->isSameWeek($now)) {
            return $createdAt->locale(app()->getLocale())->dayName;
        } else {
            if (app()->getLocale() == 'ar') {
                return self::englishToArabicNumbersDate($createdAt);
            }
            return $createdAt->locale(app()->getLocale())->format('Y-m-d');
        }
    }

    private static function englishToArabicNumbers($string)
    {
        $numbers = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];
        $arabicNumbers = ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'];

        $createdAt = Carbon::parse($string)->locale('ar_SA')->isoFormat('h:mm:ss A');
        $createdAt = str_replace($numbers, $arabicNumbers, $createdAt);

        return $createdAt;
    }

    private static function englishToArabicNumbersDate($string)
    {
        $numbers = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];
        $arabicNumbers = ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'];

        $createdAt = Carbon::parse($string)->locale('ar_SA')->format('Y-m-d');
        $createdAt = str_replace($numbers, $arabicNumbers, $createdAt);

        return $createdAt;
    }
}
