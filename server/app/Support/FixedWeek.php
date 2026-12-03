<?php

namespace App\Support;

use Carbon\Carbon;
use Illuminate\Foundation\Events\LocaleUpdated;
use Illuminate\Support\Facades\Event;

/**
 * The week is Sunday to Saturday for every server and every language (#1314); the owner dropped the two week settings.
 * Carbon 3 takes the first day of the week from the language it speaks (first_day_of_week: Monday for English, Saturday for Arabic), so the one place that
 * fixes it sets that key to Sunday for the languages the app speaks, and again for any language the app switches to later.
 * The month is the 1st to the last day of the calendar month and needs nothing here.
 */
final class FixedWeek
{
    public const SUNDAY = Carbon::SUNDAY;

    /** the languages that are in use before a request chooses one */
    private const LOCALES = ['en', 'ar'];

    public static function install(): void
    {
        foreach (array_unique(array_filter([...self::LOCALES, config('app.locale'), config('app.fallback_locale'), Carbon::getLocale()])) as $locale) {
            self::sunday((string) $locale);
        }

        Event::listen(LocaleUpdated::class, static function (LocaleUpdated $event): void {
            self::sunday($event->locale);
            self::sunday(Carbon::getLocale());
        });
    }

    private static function sunday(string $locale): void
    {
        Carbon::getTranslator()->setMessages($locale, ['first_day_of_week' => self::SUNDAY]);
    }
}
