<?php

namespace Modules\Banners\Services;

use App\Support\FeatureCalls;

/**
 * What a banner can point at depends on what else is installed: a banner that
 * shows an event needs the events feature, one shown per country needs the countries of the profile feature. Banners asks through the base's ports and calls (never the other feature's classes); on a server
 * without that feature the choice is not offered and a banner already saved for it is not served: no screen, no card, no trace.
 */
final class BannerLinks
{
    /** the events feature answers FeatureCalls 'event_spotlight.previous_winner_card' (event type => [avatar, avatar of the second, name, name of the second]) */
    public static function eventsAvailable(): bool
    {
        return FeatureCalls::has('event_spotlight.previous_winner_card');
    }

    /** the profile feature answers FeatureCalls 'countries.enabled' (id => name and flag of each country a banner can be shown in) */
    public static function countriesAvailable(): bool
    {
        return FeatureCalls::has('countries.enabled');
    }

    /** @return array<int, string> country id => name, for the panel's picker; empty where the countries are not installed */
    public static function countryOptions(): array
    {
        return array_map(fn (array $country): string => $country['name'], FeatureCalls::call('countries.enabled', []) ?? []);
    }

    /**
     * @param  list<int|string>  $ids
     * @return array<int, array{name: string, flag: string}> only the ids the countries feature knows
     */
    public static function countryCards(array $ids): array
    {
        return $ids === [] ? [] : (FeatureCalls::call('countries.names', [], $ids) ?? []);
    }

    /** a link the app may open: http or https only (a javascript:, intent: or file: link saved in a banner is served as no link) */
    public static function safeUrl(?string $url): string
    {
        $url = trim((string) $url);

        return preg_match('~^https?://~i', $url) === 1 ? $url : '';
    }
}
