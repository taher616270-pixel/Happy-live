<?php

declare(strict_types=1);

namespace Modules\Themes\Services;

use App\Support\FeatureSwitch;

/**
 * The pages (points) the features declared and the looks each of them offers: `slots.theme_looks` of every feature.json, read for the
 * features that are on. A feature that is off or not installed contributes nothing, so a theme that picked one of its looks falls back
 * to the page's default at read time and its rows stay where they are.
 *
 * A point is `<slug>.<page>` and belongs to the feature whose slug it starts with.
 */
final class DeclaredLooks
{
    public const POINT = '/^[a-z][a-z0-9_]*\.[a-z][a-z0-9_]*$/D';
    public const ID = '/^[a-z][a-z0-9_]*$/D';

    /**
     * @return array<string, array{feature:string,label:string,default:string,looks:array<string,array{label:string,preview:?string,requires:array<string,list<string>>}>}>
     *         point => declaration, in manifest order
     */
    public static function all(): array
    {
        // asked many times in a request (the payload, every theme of the page, every save): read once per state of the switches
        $key = self::stateKey();
        if (self::$memoKey === $key && self::$memo !== null) {
            return self::$memo;
        }
        $out = [];
        $base = self::baseItems();
        $sources = ['base' => ['slots' => ['theme_looks' => $base]]] + FeatureSwitch::manifests();
        foreach ($sources as $slug => $manifest) {
            foreach ((array) ($manifest['slots']['theme_looks'] ?? []) as $item) {
                $point = is_array($item) ? ($item['point'] ?? null) : null;
                $isBase = $slug === 'base';
                if (! is_string($point) || ! preg_match(self::POINT, $point) || (! $isBase && (str_starts_with($point, $slug . '.') === false || isset($out[$point]) || self::baseHas($point))) || (! $isBase && ! FeatureSwitch::ownerOn((string) $slug))) {
                    continue;
                }
                $looks = [];
                $default = null;
                foreach ((array) ($item['looks'] ?? []) as $look) {
                    $id = is_array($look) ? ($look['id'] ?? null) : null;
                    if (! is_string($id) || ! preg_match(self::ID, $id)) {
                        continue;
                    }
                    $looks[$id] = [
                        'label' => (string) ($look['label'] ?? ''),
                        'preview' => is_string($look['preview'] ?? null) ? $look['preview'] : null,
                        'requires' => is_array($look['requires_looks'] ?? null) ? $look['requires_looks'] : [],
                        // a look that only a ready-made template can give (a theme made for one client: its palette, its profile page, its bar): the form never offers it
                        'preset_only' => ($look['preset_only'] ?? false) === true,
                    ];
                    if (($look['default'] ?? false) === true) {
                        $default = $id;
                    }
                }
                if ($looks !== [] && $default !== null) {
                    $out[$point] = ['feature' => (string) $slug, 'label' => (string) ($item['label'] ?? ''), 'default' => $default, 'looks' => $looks];
                }
            }
        }

        self::$memoKey = $key;
        self::$memo = $out;

        return $out;
    }

    /**
     * The pages of the app itself (its shell, its sign-in screens, its own profile): the base has no feature.json, so the themes feature
     * declares them, in the same shape a feature uses, in Resources/base_looks.json. A feature cannot declare a point that is here.
     *
     * @return list<array<string,mixed>>
     */
    public static function baseItems(): array
    {
        $file = module_path('Themes', 'Resources/base_looks.json');
        $items = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;

        return is_array($items) && array_is_list($items) ? $items : [];
    }

    private static function baseHas(string $point): bool
    {
        foreach (self::baseItems() as $item) {
            if (is_array($item) && ($item['point'] ?? null) === $point) {
                return true;
            }
        }

        return false;
    }

    /** @var array<string,mixed>|null */
    private static ?array $memo = null;

    private static ?string $memoKey = null;

    /** what decides the answer: which features declare looks and whether each is on, and the file of the app's own pages */
    private static function stateKey(): string
    {
        $parts = [];
        foreach (FeatureSwitch::manifests() as $slug => $manifest) {
            if (! empty($manifest['slots']['theme_looks'])) {
                $parts[] = $slug . '=' . (FeatureSwitch::ownerOn((string) $slug) ? '1' : '0') . ':' . md5(json_encode($manifest['slots']['theme_looks']));
            }
        }
        $file = module_path('Themes', 'Resources/base_looks.json');
        $parts[] = 'base=' . (is_file($file) ? filemtime($file) . ':' . filesize($file) : '0');

        return implode('|', $parts);
    }

    public static function flush(): void
    {
        self::$memo = null;
        self::$memoKey = null;
    }

    public static function has(string $point, string $lookId): bool
    {
        return isset(self::all()[$point]['looks'][$lookId]);
    }

    /** Whether a look is one only a ready-made template gives (the form does not offer it and a post of it is refused). */
    public static function isPresetOnly(string $point, string $lookId): bool
    {
        return (self::all()[$point]['looks'][$lookId]['preset_only'] ?? false) === true;
    }

    /**
     * What the theme form offers: the pages and looks of [all] without the preset-only looks, and without a page that is left with nothing to choose
     * (only its default). A package of a client (a palette, a profile page, a bar) is therefore never a separate choice of the admin: it comes with the template.
     *
     * @return array<string, array{feature:string,label:string,default:string,looks:array<string,array{label:string,preview:?string,requires:array<string,list<string>>,preset_only:bool}>}>
     */
    public static function offered(): array
    {
        $out = [];
        foreach (self::all() as $point => $d) {
            $d['looks'] = array_filter($d['looks'], static fn (array $look): bool => $look['preset_only'] !== true);
            if (count($d['looks']) >= 2) {
                $out[$point] = $d;
            }
        }

        return $out;
    }

    /**
     * The manifest rule of `slots.theme_looks` (registered with ManifestSlots from the provider): a list of points, each with its looks.
     *
     * @param  array<mixed>  $items
     * @return list<array{code:string,path:string,message:string}>
     */
    public static function problems(array $items, array $manifest): array
    {
        $v = [];
        $slug = (string) ($manifest['slug'] ?? '');
        $seen = [];
        foreach ($items as $i => $item) {
            $path = "slots.theme_looks.{$i}";
            $point = is_array($item) ? ($item['point'] ?? null) : null;
            if (! is_string($point) || ! preg_match(self::POINT, $point) || ! str_starts_with($point, $slug . '.')) {
                $v[] = ['code' => 'theme_look_point', 'path' => "{$path}.point", 'message' => "a point is '<slug>.<page>' and starts with the feature's own slug '{$slug}.'"];
                continue;
            }
            if (self::baseHas($point)) {
                $v[] = ['code' => 'theme_look_point_base', 'path' => "{$path}.point", 'message' => "point '{$point}' is a page of the app itself: a feature cannot declare it"];
            }
            if (isset($seen[$point])) {
                $v[] = ['code' => 'theme_look_point_twice', 'path' => "{$path}.point", 'message' => "point '{$point}' is declared twice"];
            }
            $seen[$point] = true;
            if (! is_string($item['label'] ?? null) || ! str_starts_with($item['label'], $slug . '::')) {
                $v[] = ['code' => 'theme_look_label', 'path' => "{$path}.label", 'message' => "label must be a translation key of the feature ('{$slug}::...'), never free text"];
            }
            $looks = $item['looks'] ?? null;
            if (! is_array($looks) || $looks === [] || ! array_is_list($looks)) {
                $v[] = ['code' => 'theme_look_list', 'path' => "{$path}.looks", 'message' => 'looks must be a non-empty list'];
                continue;
            }
            $ids = [];
            $defaults = 0;
            foreach ($looks as $j => $look) {
                $id = is_array($look) ? ($look['id'] ?? null) : null;
                if (! is_string($id) || ! preg_match(self::ID, $id) || isset($ids[$id])) {
                    $v[] = ['code' => 'theme_look_id', 'path' => "{$path}.looks.{$j}.id", 'message' => 'a look id is a lowercase word (letters, digits, _) and unique in its point'];
                    continue;
                }
                $ids[$id] = true;
                if (! is_string($look['label'] ?? null) || ! str_starts_with($look['label'], $slug . '::')) {
                    $v[] = ['code' => 'theme_look_label', 'path' => "{$path}.looks.{$j}.label", 'message' => "label must be a translation key of the feature ('{$slug}::...')"];
                }
                $defaults += ($look['default'] ?? false) === true ? 1 : 0;
                $preview = $look['preview'] ?? null;
                // a picture of the module: a path under its Resources/public (published to public/ by feature:assets, the panel draws asset(path))
                if ($preview !== null && (! is_string($preview) || str_contains($preview, '..') || ! preg_match('#^[A-Za-z0-9_\-]+(/[A-Za-z0-9_\-.]+)*\.(webp|png|jpe?g)$#D', $preview))) {
                    $v[] = ['code' => 'theme_look_preview', 'path' => "{$path}.looks.{$j}.preview", 'message' => 'preview is a webp, png or jpg path under the module\'s Resources/public (for example looks/<slug>/<id>.webp)'];
                }
                $req = $look['requires_looks'] ?? [];
                if (! is_array($req) || array_filter($req, static fn ($ids, $p) => ! is_string($p) || ! preg_match(self::POINT, $p) || ! is_array($ids) || array_filter($ids, static fn ($x) => ! is_string($x) || ! preg_match(self::ID, $x)) !== [], ARRAY_FILTER_USE_BOTH) !== []) {
                    $v[] = ['code' => 'theme_look_requires', 'path' => "{$path}.looks.{$j}.requires_looks", 'message' => 'requires_looks is {"<point>": ["<look id>", ...]}'];
                }
            }
            if ($defaults !== 1) {
                $v[] = ['code' => 'theme_look_default', 'path' => "{$path}.looks", 'message' => 'exactly one look of a point is the default'];
            }
        }

        return $v;
    }
}
