<?php

namespace Modules\Mall\Services;

use Modules\Mall\Enums\WareType;
use App\Services\SettingsService;

/**
 * The kinds of product the store sells, in the order the app shows them, and which of them are open
 * (voice-room/meow-live-backend#715, owner 2026-10-08).
 *
 * Stored as ONE settings row, `mall_types`: a JSON list of {type, order, enabled}. The panel writes it
 * (StoreTypesController), `POST config/app-check` serves it to the app (it builds the store and bag tabs from it) and the
 * mall endpoints refuse a stopped type. What a user already owns of a stopped type stays: only selling and listing stop.
 *
 * A type missing from the stored list (a new kind, or nothing stored yet) is open and goes after the stored ones in the
 * default order, so a client that never opened the screen sells exactly what it sold before.
 */
final class StoreTypes
{
    public const KEY = 'mall_types';

    /** the kinds the store sells itself, type => where its tab goes (a feature that sells its own kind offers it through offer()) */
    public const OWN_KINDS = [4 => 10, 5 => 20, 6 => 30, 12 => 40, 28 => 70];

    /**
     * @var array<int, array{slug:string, position:int, label:?string}> the kinds an add-on has offered in this process (type => its add-on slug, where its tab goes and the key of its name).
     * A kind of an add-on that is not installed (its module off, or its app switch closed) is not offered: not listed, not sold, and its tab
     * comes out of `mall_types` as closed. What users already own of it stays in their bag.
     */
    private static array $kinds = [];

    /** @var array<int, array{show_img?:string, img2?:string}> the translation keys of the picture fields of a kind's product form, by type (what its add-on named them) */
    private static array $pictureLabels = [];

    /** An add-on's provider calls this at boot: from then on its kind can be offered (while its app switch is open). $label is the translation key of the kind's name in the panel (a number stands in when it gives none). */
    public static function offer(int $type, string $slug, int $position, ?string $label = null, array $pictureLabels = []): void
    {
        self::$kinds[$type] = ['slug' => $slug, 'position' => $position, 'label' => $label];
        self::$pictureLabels[$type] = array_intersect_key($pictureLabels, array_flip(['show_img', 'img2']));
    }

    /**
     * The translation keys the add-on gave the picture fields of its kind's product form: ['show_img' => key, 'img2' => key], only the ones it named.
     * Empty for a kind of the store itself and for an add-on kind that is not installed or not open.
     *
     * @return array{show_img?:string, img2?:string}
     */
    public static function pictureLabels(int $type): array
    {
        return self::isOffered($type) ? (self::$pictureLabels[$type] ?? []) : [];
    }

    /** tests only: the kinds the add-ons offered at boot */
    public static function flush(): void
    {
        self::$kinds = [];
        self::$pictureLabels = [];
    }

    /** true when the store can sell this kind right now: its own kind, or an add-on kind whose add-on is installed and open */
    public static function isOffered(int $type): bool
    {
        if (isset(self::OWN_KINDS[$type])) {
            return true;
        }

        return isset(self::$kinds[$type]) && \App\Services\AppFeatureService::isEnable(self::$kinds[$type]['slug']);
    }

    /** @return int[] every kind the store knows, in the default order: its own, the add-ons that offered one, and the kinds the owner's saved list still holds of an add-on that is away */
    public static function knownTypes(): array
    {
        $positions = self::OWN_KINDS;
        foreach (self::$kinds as $type => $kind) {
            $positions[$type] = $kind['position'];
        }
        foreach (array_keys(self::rawStored()) as $type) {
            $positions[$type] ??= 1000 + $type;
        }
        asort($positions);

        return array_keys($positions);
    }

    /** @return int[] the kinds the store can sell right now, in the default order (the product form's kind list) */
    public static function offeredTypes(): array
    {
        return array_values(array_filter(self::knownTypes(), fn (int $type) => self::isOffered($type)));
    }

    /** @return array<int, array{type:int, order:int, enabled:bool, installed:bool}> every store type, in display order */
    public static function all(): array
    {
        return array_map(function (array $row) {
            $offered = self::isOffered($row['type']);

            return ['type' => $row['type'], 'enabled' => $row['enabled'] && $offered, 'order' => $row['order'], 'installed' => $offered];
        }, self::storedRows());
    }

    /** the owner's own order and switches, as stored: an add-on that is not installed does not change what the owner chose */
    private static function storedRows(): array
    {
        $stored = self::rawStored();
        $known = self::knownTypes();

        uasort($stored, fn ($a, $b) => $a['order'] <=> $b['order']);
        $rows = array_values($stored);
        foreach ($known as $type) {
            if (! isset($stored[$type])) {
                $rows[] = ['type' => $type, 'enabled' => true, 'order' => 0];
            }
        }

        foreach ($rows as $i => $row) {
            $rows[$i]['order'] = $i + 1;
        }

        return $rows;
    }

    /** @return array<int, array{type:int, enabled:bool, order:int}> the rows of the saved list, by type, as saved */
    private static function rawStored(): array
    {
        $stored = [];
        $raw = (new SettingsService())->get(self::KEY);
        $decoded = is_string($raw) ? json_decode($raw, true) : (is_array($raw) ? $raw : null);

        foreach (is_array($decoded) ? $decoded : [] as $row) {
            $type = is_array($row) && isset($row['type']) && is_numeric($row['type']) ? (int) $row['type'] : null;
            if ($type === null || isset($stored[$type])) {
                continue;
            }
            $stored[$type] = ['type' => $type, 'enabled' => filter_var($row['enabled'] ?? true, FILTER_VALIDATE_BOOLEAN), 'order' => (int) ($row['order'] ?? 0)];
        }

        return $stored;
    }

    /** @return int[] the types the store sells right now, in display order */
    public static function enabledTypes(): array
    {
        return array_values(array_map(fn ($r) => $r['type'], array_filter(self::all(), fn ($r) => $r['enabled'])));
    }

    /** true only for a store type the owner switched off; a type outside the store is not this class's to refuse */
    public static function isStopped(int|string|null $type): bool
    {
        if (! is_numeric($type) || ! in_array((int) $type, self::knownTypes(), true)) {
            return false;
        }

        return ! in_array((int) $type, self::enabledTypes(), true);
    }

    /** true only for a kind the store sells right now: a kind outside the store (or whose add-on is away, or switched off) is not sold, by its id or any other way */
    public static function isSold(int|string|null $type): bool
    {
        return is_numeric($type) && in_array((int) $type, self::enabledTypes(), true);
    }

    /**
     * @param  int[]  $orderedTypes  the types in the order the admin arranged them
     * @param  int[]  $enabledTypes  the types left open
     */
    public static function save(array $orderedTypes, array $enabledTypes): void
    {
        $types = [];
        foreach ($orderedTypes as $type) {
            if (is_numeric($type) && in_array((int) $type, self::knownTypes(), true) && ! in_array((int) $type, $types, true)) {
                $types[] = (int) $type;
            }
        }
        foreach (self::knownTypes() as $type) {
            if (! in_array($type, $types, true)) {
                $types[] = $type;
            }
        }

        $enabled = array_map('intval', $enabledTypes);
        $before = array_column(self::storedRows(), 'enabled', 'type');
        $rows = [];
        foreach ($types as $i => $type) {
            // a kind that cannot be offered (its add-on is not installed) has no switch on the screen: what was chosen before stays
            $open = self::isOffered($type) ? in_array($type, $enabled, true) : (bool) ($before[$type] ?? true);
            $rows[] = ['type' => $type, 'order' => $i + 1, 'enabled' => $open];
        }

        (new SettingsService())->set(self::KEY, json_encode($rows));
    }

    /** the list `app-check` serves: what the app builds its store and bag tabs from */
    public static function forApp(): array
    {
        return array_map(fn ($r) => ['type' => $r['type'], 'order' => $r['order'], 'enabled' => $r['enabled']], self::all());
    }

    /** the panel's name of a kind: the store's own ones from the enum, an add-on's from the key it gave when it offered the kind, else the number (a kind with no name never breaks a screen) */
    public static function label(int $type): string
    {
        if (WareType::tryFrom($type) !== null) {
            return WareType::labelFor($type);
        }
        $key = self::$kinds[$type]['label'] ?? null;

        return $key !== null ? (string) __($key) : (string) $type;
    }

    /**
     * @param  int[]  $types
     * @return array<int,string> type => the panel's name for it: the kinds of the enum first, in its order, then the others in the order given
     */
    public static function options(array $types): array
    {
        $out = WareType::options($types);
        foreach ($types as $type) {
            $out[$type] ??= self::label($type);
        }

        return $out;
    }

    /** @return array<int,string> type => the panel's name for it, for every kind the store knows */
    public static function names(): array
    {
        return self::options(self::knownTypes());
    }
}
