<?php

namespace Modules\Events\Traits;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;

trait EventModel
{
    public function getStartDateAttribute($value)
    {
        $date = self::convertArabicNumbers($value);
        return \Carbon\Carbon::parse($date)->toDateTimeString();
    }
    public function getEndDateAttribute($value)
    {
        return \Carbon\Carbon::parse($value)->toDateTimeString();
    }

    public function getStartDateLocalAttribute()
    {
        return Carbon::parse($this->attributes['start_date'])->toDateString();
    }
    public function getEndDateLocalAttribute()
    {
        return Carbon::parse($this->attributes['end_date'])->toDateString();
    }


    public static function convertArabicNumbers($string)
    {
        $newNumbers = range(0, 9);
        $arabicNumbers = ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'];
        return str_replace($arabicNumbers, $newNumbers, $string);
    }

    public static function checkDateLanguage($date)
    {
        $arabicNumbersPattern = '/[٠-٩]/u'; // Arabic numerals
        $englishNumbersPattern = '/[0-9]/'; // English numerals

        if (preg_match($arabicNumbersPattern, $date)) {
            return 'arabic';
        }

        if (preg_match($englishNumbersPattern, $date)) {
            return 'english';
        }

        return 'unknown';
    }


    public function scopeCurrentEvent(Builder $query)
    {
        $nowDate = Carbon::now()->toDateTimeString();
        return $query->whereRaw("start_date <= ?", [$nowDate])->whereDate('end_date', '>=', $nowDate); // 27
    }


    /** the newest round first: on the day a round ends the next one has started, so two rounds are current and `first()` must take the new one */
    public function scopeNewestFirst(Builder $query)
    {
        return $query->orderByDesc($this->qualifyColumn('start_date'))->orderByDesc($this->qualifyColumn('id'));
    }

    public function scopePreviousEvent(Builder $query)
    {
        $now = Carbon::now()->format('Y-m-d H:i:s');

        return $query
            ->whereRaw("CONCAT(end_date, ' 00:00:00') <= ?", [$now])
            ->orderByDesc('end_date');
    }

    /** the event whose last day is today (the daily commands pay the winners of the round that ends today) */
    public function scopeEndToday(Builder $query)
    {
        $nowDate = Carbon::now()->toDateString(); // e.g., "2025-07-13"

        return $query->whereDate('end_date', $nowDate);
    }
}
