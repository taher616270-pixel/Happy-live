<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Where a FEATURE tells the base the few things the base has to know about it by name: the URL prefixes the feature-switch guard closes
 * when the feature is switched off, the layers that switch it, its card on the "App features" page, and the flag the app reads. The base
 * holds none of them: a feature registers its own from its provider's boot(), a feature that is not installed registers nothing, so the
 * guard, the page and the app payload are exactly the base's.
 *
 *   FeatureRegistrations::guard;
 *   FeatureRegistrations::settingSwitch;
 *   FeatureRegistrations::appSetting('<owner slug>', 'some_status');
 *   FeatureRegistrations::settingDefault('<owner slug>', 'some_status', '1');
 *   FeatureRegistrations::writeGate;
 *   FeatureRegistrations::aggregate('<owner slug>', 'events', ['label' => ..., 'icon' => ..., 'slugs' => [...], 'image' => ...]);
 *   FeatureRegistrations::cardImage('<owner slug>', '<switch>', 'images/app_features/<switch>.svg');
 *   FeatureRegistrations::cardNote('<owner slug>', '<switch>', fn (\App\Models\AppFeature $row): ?string => ...);
 *
 * A key is registered once: another owner taking it is a LogicException; the same owner again replaces quietly (a provider booting twice).
 * Registration order is the order of the lists (the guard takes the first prefix that matches).
 */
final class FeatureRegistrations
{
    /** @var array<string,array{owner:string,feature:string}> prefix => feature */
    private static array $prefixes = [];

    /** @var array<string,array{owner:string,layers:array<string,string>}> */
    private static array $layers = [];

    /** @var array<string,array{owner:string,meta:array<string,mixed>,linked:?string}> */
    private static array $switches = [];

    /** @var array<string,array{owner:string,meta:array<string,mixed>}> */
    private static array $aggregates = [];

    /** @var array<string,array{owner:string,image:string}> */
    private static array $images = [];

    /** @var array<string,array{owner:string,note:\Closure}> */
    private static array $notes = [];

    /** @var array<string,array{owner:string}> */
    private static array $appSettings = [];

    /** @var array<string,array{owner:string,value:string}> */
    private static array $settingDefaults = [];

    /** @var array<string,array{owner:string,gate:array{0:string,1:list<string>,2:list<string>}}> */
    private static array $writeGates = [];

    /** @var array<string,list<string>> owner => the permission slugs it retired */
    private static array $retiredPermissions = [];

    /**
     * The feature's URL prefixes and the layers that can close it:
     * 'setting' (a settings-table key) and/or 'app_feature' (an app_features slug). Closed when ANY layer says 0.
     *
     * @param list<string> $prefixes
     * @param array<string,string> $layers
     */
    public static function guard(string $owner, string $feature, array $prefixes, array $layers): void
    {
        foreach ($prefixes as $prefix) {
            self::take(self::$prefixes, $prefix, $owner, 'guard prefix', ['feature' => $feature]);
        }
        self::take(self::$layers, $feature, $owner, 'guard feature', ['layers' => $layers]);
    }

    /** @return array<string,string> prefix => feature, in registration order */
    public static function routePrefixes(): array
    {
        return array_map(fn (array $p): string => $p['feature'], self::$prefixes);
    }

    /** @return array<string,array<string,string>> feature => layers */
    public static function guardLayers(): array
    {
        return array_map(fn (array $l): array => $l['layers'], self::$layers);
    }

    /**
     * A card of the "App features" page driven by a settings-table key the app reads. `$linkedSlug` = the app_features row stored with it
     * (one merged card; its toggle flips both).
     *
     * @param array{label:string,icon:string,default:bool,image:string} $meta
     */
    public static function settingSwitch(string $owner, string $key, array $meta, ?string $linkedSlug = null): void
    {
        self::take(self::$switches, $key, $owner, 'setting switch', ['meta' => $meta, 'linked' => $linkedSlug]);
    }

    /** @return array<string,array<string,mixed>> key => meta, in registration order */
    public static function settingSwitches(): array
    {
        return array_map(fn (array $s): array => $s['meta'], self::$switches);
    }

    /** @return array<string,string> setting key => app_features slug */
    public static function linkedFeatures(): array
    {
        $out = [];
        foreach (self::$switches as $key => $s) {
            if ($s['linked'] !== null) {
                $out[$key] = $s['linked'];
            }
        }

        return $out;
    }

    /**
     * Several app_features rows shown as ONE card whose toggle flips every row of the group.
     *
     * @param array{label:string,icon:string,slugs:list<string>,image:string} $meta
     */
    public static function aggregate(string $owner, string $group, array $meta): void
    {
        self::take(self::$aggregates, $group, $owner, 'aggregate', ['meta' => $meta]);
    }

    /** @return array<string,array<string,mixed>> */
    public static function aggregates(): array
    {
        return array_map(fn (array $a): array => $a['meta'], self::$aggregates);
    }

    /** packaged card art for an app_features row whose image column is empty */
    public static function cardImage(string $owner, string $slug, string $image): void
    {
        self::take(self::$images, $slug, $owner, 'card image', ['image' => $image]);
    }

    /** @return array<string,string> slug => packaged path */
    public static function cardImages(): array
    {
        return array_map(fn (array $i): string => $i['image'], self::$images);
    }

    /**
     * A line of text under the card of an app_features row (why it is closed, for one): asked for each draw of the page with the row, and a
     * null answer draws nothing. It is kept here, not in a panel slot, because a slot of a feature that is switched off is not handed out,
     * and the card is read exactly when the feature is off.
     *
     * @param \Closure(\App\Models\AppFeature): ?string $note
     */
    public static function cardNote(string $owner, string $slug, \Closure $note): void
    {
        self::take(self::$notes, $slug, $owner, 'card note', ['note' => $note]);
    }

    /** @return array<string,\Closure> slug => note */
    public static function cardNotes(): array
    {
        return array_map(fn (array $n): \Closure => $n['note'], self::$notes);
    }

    /** a settings-table key the version/app-check payload hands the app (the base holds a short list of its own; a feature adds its keys) */
    public static function appSetting(string $owner, string $key): void
    {
        self::take(self::$appSettings, $key, $owner, 'app setting', []);
    }

    /** @return list<string> */
    public static function appSettings(): array
    {
        return array_keys(self::$appSettings);
    }

    /** the value a settings row of the feature is created with when it has none (the defaults seeder never overwrites an admin's choice) */
    public static function settingDefault(string $owner, string $key, string $value): void
    {
        self::take(self::$settingDefaults, $key, $owner, 'setting default', ['value' => $value]);
    }

    /** @return array<string,string> key => value */
    public static function settingDefaults(): array
    {
        return array_map(fn (array $d): string => $d['value'], self::$settingDefaults);
    }

    /**
     * A panel page of the feature whose write verbs the write-gate seeder grants (page key => [category, verbs, permission types]).
     *
     * @param array{0:string,1:list<string>,2:list<string>} $gate
     */
    public static function writeGate(string $owner, string $page, array $gate): void
    {
        self::take(self::$writeGates, $page, $owner, 'write gate', ['gate' => $gate]);
    }

    /** @return array<string,array{0:string,1:list<string>,2:list<string>}> */
    public static function writeGates(): array
    {
        return array_map(fn (array $g): array => $g['gate'], self::$writeGates);
    }

    /**
     * Permission slugs of a page the feature retired, so the permission seeder deletes their rows and grants (an old install still holds
     * them) and a reseed cannot bring them back. The base lists only its own in PermissionTypeSeeder::RETIRED_SLUGS.
     *
     * @param list<string> $slugs
     */
    public static function retiredPermissions(string $owner, array $slugs): void
    {
        self::$retiredPermissions[$owner] = $slugs;
    }

    /** @return list<string> */
    public static function retiredPermissionSlugs(): array
    {
        return array_values(array_unique(array_merge([], ...array_values(self::$retiredPermissions))));
    }

    /** @return array<string,string> kind => owner, for the boot report and the tests */
    public static function owners(): array
    {
        $out = [];
        foreach (['prefixes' => self::$prefixes, 'layers' => self::$layers, 'switches' => self::$switches, 'aggregates' => self::$aggregates, 'images' => self::$images, 'notes' => self::$notes, 'appSettings' => self::$appSettings, 'defaults' => self::$settingDefaults, 'gates' => self::$writeGates] as $kind => $items) {
            foreach ($items as $key => $item) {
                $out[$kind . ':' . $key] = $item['owner'];
            }
        }

        return $out;
    }

    /** tests only */
    public static function flush(): void
    {
        self::$prefixes = self::$layers = self::$switches = self::$aggregates = self::$images = self::$notes = self::$appSettings = self::$settingDefaults = self::$writeGates = self::$retiredPermissions = [];
    }

    /**
     * @param array<string,array<string,mixed>> $store
     * @param array<string,mixed> $data
     */
    private static function take(array &$store, string $key, string $owner, string $what, array $data): void
    {
        $taken = $store[$key]['owner'] ?? null;
        if ($taken !== null && $taken !== $owner) {
            throw new \LogicException("{$what} '{$key}' is already registered by '{$taken}' (second registration by '{$owner}')");
        }
        $store[$key] = ['owner' => $owner] + $data;
    }
}
