<?php

declare(strict_types=1);

namespace App\Admin\Support;

use App\Models\User;

/**
 * What a FEATURE knows about a user and the panel's profile pages show next to the base's own facts, without the page naming the feature:
 *
 *   PanelSlots 'profile.meta': a line of the profile header (an icon and a text).
 *     PanelSlots::register('profile.meta', 'phone', 'owner', ['icon' => 'fa fa-phone', 'value' => fn (User $u): ?string => $u->phone,
 *         'ltr' => true, 'order' => 10, 'screens' => ['profile', 'portal-profile'], 'preload' => fn ($query) => UserColumns::ensure($query, 'phone')]);
 *   PanelSlots 'profile.cover': the pictures of the header's band, drawn as a carousel (the base draws a plain background when there are none). `urls` => fn (User): array (links, the one to open on first) or the older `url` => fn (User): ?string (one link). The first entry, by `order`, that gives a link wins.
 *     PanelSlots::register('profile.cover', 'cover', 'owner', ['url' => fn (User $u): ?string => $u->images->first()?->img, 'order' => 10,
 *         'screens' => ['profile', 'portal-profile'], 'preload' => fn ($query) => $query->with('images')]);
 *   PanelSlots 'profile.identity': a line under the user's ID wherever the panel shows who a user is (the profile head, the cards of a list). The base knows the ID only;
 *     an add-on that has its own number says so here, in its own words.
 *     PanelSlots::register('profile.identity', 'uid', 'user_uid', ['label' => fn (): string => __('Public number'), 'value' => fn (User $u): ?string => $u->uid, 'order' => 10,
 *         'screens' => ['profile', 'portal-profile', 'card'], 'preload' => fn ($query) => UserColumns::ensure($query, 'uid')]);
 *   PanelSlots 'profile.fact': a row of the overview's general information ([label, value, kind] as <x-panel.detail-list> takes it).
 *     PanelSlots::register('profile.fact', 'bio', 'owner', ['label' => fn (): string => __('bio'), 'value' => fn (User $u): ?string => $u->bio,
 *         'kind' => 'long', 'order' => 10, 'preload' => fn ($query) => UserColumns::ensure($query, 'bio')]);
 *
 * `icon` may be a map screen => icon with a '*' default.
 * A feature that is not installed registers nothing and its line is not there. `screens` (optional) lists the pages that draw
 * the line: profile (admin/users/{id}), portal-profile, statistics (the user statistics lookup).
 */
final class ProfileFacts
{
    public const META = 'profile.meta';

    public const FACT = 'profile.fact';

    public const COVER = 'profile.cover';

    public const IDENTITY = 'profile.identity';

    /** @return list<array{string,string,bool}> [icon, text, ltr] of the lines this screen draws, empty ones left out, in `order` */
    public static function meta(?User $user, string $screen): array
    {
        $lines = [];
        foreach (self::sorted(PanelSlots::all(self::META)) as $entry) {
            if (isset($entry['screens']) && ! in_array($screen, (array) $entry['screens'], true)) {
                continue;
            }
            $text = $user === null ? null : ($entry['value'])($user);
            if ($text !== null && $text !== '') {
                $icon = $entry['icon'] ?? '';
                $lines[] = [(string) (is_array($icon) ? ($icon[$screen] ?? $icon['*'] ?? '') : $icon), (string) $text, (bool) ($entry['ltr'] ?? false)];
            }
        }

        return $lines;
    }

    /**
     * the pictures a feature puts on the header's band of this screen, in the order they are shown (the first is the one the carousel opens on),
     * empty = the base's plain background. The first entry, by `order`, that gives at least one safe link wins: `urls` (a list) or `url` (one link).
     *
     * @return list<string>
     */
    public static function covers(?User $user, string $screen): array
    {
        if ($user === null) {
            return [];
        }
        foreach (self::sorted(PanelSlots::all(self::COVER)) as $entry) {
            if (isset($entry['screens']) && ! in_array($screen, (array) $entry['screens'], true)) {
                continue;
            }
            $given = isset($entry['urls']) ? ($entry['urls'])($user) : (isset($entry['url']) ? [($entry['url'])($user)] : []);
            $links = [];
            foreach ((array) $given as $url) {
                $safe = is_string($url) && $url !== '' ? \App\Admin\Support\SafeUrl::of($url) : null;
                $safe !== null && $safe !== '' && $links[] = $safe;
            }
            if ($links !== []) {
                return $links;
            }
        }

        return [];
    }

    /**
     * the lines the add-ons put under the ID of this screen (label and value, in `order`; an empty value is left out)
     *
     * @return list<array{string, string}>
     */
    public static function identity(?User $user, string $screen): array
    {
        $lines = [];
        if ($user === null) {
            return $lines;
        }
        foreach (self::sorted(PanelSlots::all(self::IDENTITY)) as $entry) {
            if (isset($entry['screens']) && ! in_array($screen, (array) $entry['screens'], true)) {
                continue;
            }
            $value = ($entry['value'])($user);
            if ($value !== null && $value !== '') {
                $lines[] = [(string) ($entry['label'])(), (string) $value];
            }
        }

        return $lines;
    }

    /** @return list<array{string, mixed, string}> the rows features add to the overview's general information, in `order` */
    public static function facts(User $user): array
    {
        $rows = [];
        foreach (self::sorted(PanelSlots::all(self::FACT)) as $entry) {
            $rows[] = [(string) ($entry['label'])(), ($entry['value'])($user), (string) ($entry['kind'] ?? 'text')];
        }

        return $rows;
    }

    /** the eager-loading the lines of this screen ask for, put on the users query that is going to be drawn */
    public static function preload(object $query, string $screen): object
    {
        foreach (array_merge(array_values(PanelSlots::all(self::META)), array_values(PanelSlots::all(self::FACT)), array_values(PanelSlots::all(self::COVER)), array_values(PanelSlots::all(self::IDENTITY))) as $entry) {
            if (isset($entry['preload']) && (! isset($entry['screens']) || in_array($screen, (array) $entry['screens'], true))) {
                ($entry['preload'])($query);
            }
        }

        return $query;
    }

    /** @param array<string,array<string,mixed>> $entries */
    private static function sorted(array $entries): array
    {
        uasort($entries, fn (array $a, array $b) => ((int) ($a['order'] ?? 100)) <=> ((int) ($b['order'] ?? 100)));

        return $entries;
    }
}
