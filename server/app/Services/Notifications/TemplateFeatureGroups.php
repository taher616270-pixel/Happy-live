<?php

namespace App\Services\Notifications;

use App\Features\FeatureRegistry;
use App\Models\NotificationTemplate;
use App\Support\PanelLabel;

/**
 * The first split of the Notification Templates screen: the base, then each installed feature that planted notifications, by its
 * translated name. Built from the rows the features planted (slots.notification_types) and the installed manifests, so the base
 * knows no feature name; rows of a feature that is not installed are not listed.
 */
final class TemplateFeatureGroups
{
    public const BASE = 'base';

    /**
     * @param array<string,array>|null $manifests slug => manifest of the installed features (null: this server's registry)
     * @return list<array{key:string,name:string,count:int}> the base first, then the features by name
     */
    public static function all(?array $manifests = null): array
    {
        $manifests ??= FeatureRegistry::make()->all();
        $counts = NotificationTemplate::query()
            ->selectRaw('feature_slug, count(*) as n')->groupBy('feature_slug')->pluck('n', 'feature_slug');

        $features = [];
        foreach ($counts as $slug => $n) {
            if ($slug === null || $slug === '' || ! isset($manifests[$slug])) {
                continue;
            }
            $features[] = ['key' => (string) $slug, 'name' => self::nameOf((string) $slug, $manifests[$slug]), 'count' => (int) $n];
        }
        usort($features, fn ($a, $b) => strcasecmp($a['name'], $b['name']));

        return array_merge([['key' => self::BASE, 'name' => __('Base'), 'count' => (int) ($counts[''] ?? 0)]], $features);
    }

    /** @return array{user:int,admin:int} the notifications of one group by audience */
    public static function audienceCounts(string $key): array
    {
        $query = NotificationTemplate::query();
        $key === self::BASE ? $query->whereNull('feature_slug') : $query->where('feature_slug', $key);
        $by = $query->selectRaw('audience, count(*) as n')->groupBy('audience')->pluck('n', 'audience');

        return [
            NotificationTemplate::AUDIENCE_USER => (int) ($by[NotificationTemplate::AUDIENCE_USER] ?? 0),
            NotificationTemplate::AUDIENCE_ADMIN => (int) ($by[NotificationTemplate::AUDIENCE_ADMIN] ?? 0),
        ];
    }

    /** the asked group when it is listed, else the base */
    public static function resolve(?string $asked, array $groups): string
    {
        foreach ($groups as $group) {
            if ($group['key'] === $asked) {
                return $group['key'];
            }
        }

        return self::BASE;
    }

    public static function nameOf(string $slug, array $manifest): string
    {
        $key = $manifest['name']['key'] ?? null;
        if (is_string($key) && trans($key) !== $key) {
            return (string) trans($key);
        }

        return is_string($manifest['name'] ?? null) ? $manifest['name'] : PanelLabel::text(ucwords(str_replace(['-', '_'], ' ', $slug)));
    }
}
