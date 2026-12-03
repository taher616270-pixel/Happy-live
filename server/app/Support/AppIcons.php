<?php

declare(strict_types=1);

namespace App\Support;

use App\Admin\Support\AppAppearanceOptions;
use App\Features\FeatureRegistry;
use App\Services\Media\MediaFileService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The icons of the app the admin may swap from the panel (Settings > App icons). A feature names its icons in feature.json (slots.app_icons, checked by
 * App\Features\AppIconsSpec); the base names the bottom bar's (base.nav.slot_N.active / .inactive, one pair for every tab a feature put there).
 * The picture bundled in the app is always the default: an upload is a row of app_icons, and no row means the bundled picture. The app is told the uploads
 * only (/config/settings: app_icons {key: url}, icons_version).
 */
final class AppIcons
{
    public const TABLE = 'app_icons';

    public const VERSION_KEY = 'icons_updated_at';

    public const NAV_PREFIX = 'base.nav.slot_';

    private const CACHE = 'app_icons.uploads';

    /** @var array<string,array<string,mixed>>|null */
    private static ?array $declared = null;

    /**
     * The icons that exist now: key => entry, the bottom bar's first, then the features that are on, in feature order.
     *
     * @return array<string,array<string,mixed>>
     */
    public static function declared(): array
    {
        if (self::$declared !== null) {
            return self::$declared;
        }
        $out = [];
        foreach (self::navTabs() as $slot => $tab) {
            foreach (['active' => __('Active'), 'inactive' => __('Inactive')] as $state => $stateLabel) {
                $key = self::NAV_PREFIX . $slot . '.' . $state;
                $out[$key] = [
                    'key' => $key, 'feature' => 'base', 'surface' => 'nav', 'group' => $tab, 'label' => $stateLabel,
                    'tint' => 'none', 'formats' => ['webp', 'png'], 'max_kb' => 64, 'size' => 192, 'default' => null, 'asset' => null,
                    'rtl_flip' => false, 'order' => $slot * 10 + ($state === 'active' ? 0 : 1),
                ];
            }
        }
        $registry = FeatureRegistry::make();
        foreach ($registry->order() as $slug) {
            foreach ((array) ($registry->get($slug)['slots']['app_icons'] ?? []) as $item) {
                if (! is_array($item) || ! is_string($item['key'] ?? null) || explode('.', $item['key'])[0] !== $slug) {
                    continue;
                }
                $out[$item['key']] = array_merge(
                    ['default' => null, 'asset' => null, 'rtl_flip' => false, 'size' => 192, 'order' => 100, 'group' => null,
                        'ratio' => null, 'min_width' => null, 'max_width' => null, 'row' => null, 'hidden_in_base' => false,
                        'max_kb' => in_array('svg', (array) ($item['formats'] ?? []), true) ? 24 : 64],
                    $item,
                    ['feature' => $slug, 'label' => __((string) ($item['label_key'] ?? $item['key']))],
                );
            }
        }

        return self::$declared = $out;
    }

    /** @return array<int,string> bottom-bar slot => the tab's name (the tabs features put there) */
    public static function navTabs(): array
    {
        return AppAppearanceOptions::navTabs();
    }

    /**
     * The icons as the panel draws them: [{title, icons: [entry...]}], the bottom bar's tabs first (one block per tab), then one block for each feature
     * that names icons, in feature order; inside a block by `order`.
     *
     * @return list<array{title:string,icons:list<array<string,mixed>>}>
     */
    public static function groups(): array
    {
        $blocks = [];
        $registry = FeatureRegistry::make();
        foreach (self::declared() as $key => $entry) {
            if (($entry['hidden_in_base'] ?? false) === true) {
                continue; // stored and told to the app like the others; the feature draws it on its own page
            }
            $id = $entry['feature'] === 'base' ? 'base:' . ($entry['group'] ?? '') : (string) $entry['feature'];
            $title = $entry['feature'] === 'base'
                ? __('Bottom bar') . ': ' . ($entry['group'] ?? '')
                : __((string) ($registry->get((string) $entry['feature'])['name']['key'] ?? $entry['feature']));
            $blocks[$id]['title'] = $title;
            $blocks[$id]['icons'][] = $entry;
        }
        foreach ($blocks as &$block) {
            usort($block['icons'], fn ($x, $y) => ($x['order'] ?? 100) <=> ($y['order'] ?? 100));
            $block['sections'] = self::sections($block['icons']);
        }
        unset($block);

        return array_values($blocks);
    }

    /**
     * A block's icons as the panel draws them: the icons that name the same `row` are one section (titled with the row's translation, in `order`), the
     * ones without a row share one untitled section; the sections come in the order their first icon has.
     *
     * @param  list<array<string,mixed>>  $icons  already sorted by order
     * @return list<array{row:?string,title:?string,icons:list<array<string,mixed>>}>
     */
    private static function sections(array $icons): array
    {
        $sections = [];
        foreach ($icons as $icon) {
            $row = is_string($icon['row'] ?? null) && $icon['row'] !== '' ? $icon['row'] : null;
            $id = $row ?? "\0plain";
            $sections[$id] ??= ['row' => $row, 'title' => $row === null ? null : __($row), 'icons' => []];
            $sections[$id]['icons'][] = $icon;
        }

        return array_values($sections);
    }

    public static function entry(string $key): ?array
    {
        return self::declared()[$key] ?? null;
    }

    /** @return array<string,object> key => row, only the keys that are declared now */
    public static function uploads(): array
    {
        $rows = Cache::rememberForever(self::CACHE, fn () => DB::table(self::TABLE)->get()->keyBy('key')->map(fn ($r) => (array) $r)->all());

        return array_map(fn ($r) => (object) $r, array_intersect_key($rows, self::declared()));
    }

    /** @return array<string,string> key => link, the uploads only (what the app is sent) */
    public static function urls(): array
    {
        $out = [];
        foreach (self::uploads() as $key => $row) {
            $out[$key] = self::link((string) $row->path, (string) $row->updated_at);
        }
        ksort($out);

        return $out;
    }

    public static function url(string $key): string
    {
        return self::urls()[$key] ?? '';
    }

    /** the link of a stored file with the time of its upload, so a replaced picture is fetched again */
    public static function link(string $path, string $stamp): string
    {
        $link = (string) getImagePath($path);
        $link = preg_match('#^https?://#i', $link) === 1 ? $link : url($link);

        return $link . (str_contains($link, '?') ? '&' : '?') . 'v=' . (strtotime($stamp) ?: 0);
    }

    /** the link of the picture the panel shows as the default (its copy under public/), or '' */
    public static function defaultUrl(array $entry): string
    {
        $path = $entry['default'] ?? null;

        return is_string($path) && is_file(public_path($path)) ? asset($path) . '?v=' . (int) @filemtime(public_path($path)) : '';
    }

    public static function version(): int
    {
        return (int) (settings()->get(self::VERSION_KEY) ?? 0);
    }

    /**
     * Keeps an uploaded file as the icon's picture.
     *
     * @throws \InvalidArgumentException  no such icon, or the file is refused (the message is the reason code)
     */
    public static function store(string $key, UploadedFile $file): object
    {
        $entry = self::entry($key) ?? throw new \InvalidArgumentException('unknown');
        $checked = AppIconFile::inspect((string) @file_get_contents($file->getRealPath()), (array) $entry['formats'], (int) $entry['max_kb'], $entry['ratio'] ?? null, $entry['min_width'] ?? null, $entry['max_width'] ?? null);
        $path = 'app-icons/' . str_replace('.', '-', $key) . '-' . bin2hex(random_bytes(6)) . '.' . $checked['ext'];
        MediaFileService::putBytes($path, $checked['bytes']);
        $old = DB::table(self::TABLE)->where('key', $key)->value('path');
        $now = now();
        DB::table(self::TABLE)->updateOrInsert(['key' => $key], [
            'feature' => (string) $entry['feature'], 'surface' => (string) $entry['surface'], 'path' => $path, 'mime' => $checked['mime'],
            'width' => $checked['width'], 'height' => $checked['height'], 'bytes' => strlen($checked['bytes']), 'updated_at' => $now,
        ] + (is_string($old) ? [] : ['created_at' => $now]));
        if (is_string($old) && $old !== $path) {
            MediaFileService::deleteImage($old);
        }
        self::publish($key);

        return (object) (array) DB::table(self::TABLE)->where('key', $key)->first();
    }

    /** back to the bundled picture: the row and the file go */
    public static function reset(string $key): void
    {
        if (self::entry($key) === null) {
            throw new \InvalidArgumentException('unknown');
        }
        $old = DB::table(self::TABLE)->where('key', $key)->value('path');
        DB::table(self::TABLE)->where('key', $key)->delete();
        if (is_string($old)) {
            MediaFileService::deleteImage($old);
        }
        self::publish($key);
    }

    /**
     * Tells the phones the icons changed: the icons version moves, and for a bottom-bar icon the colours version too (older apps read the bar from the
     * colours answer). Called by every write; nothing else moves them.
     */
    public static function publish(?string $key = null): void
    {
        Cache::forget(self::CACHE);
        settings()->advance([self::VERSION_KEY], \Illuminate\Support\Carbon::now()->timestamp);
        if ($key === null || str_starts_with($key, self::NAV_PREFIX)) {
            PanelColors::publish();
        }
        Cache::forget('all_settings');
    }

    /** tests only */
    public static function flush(): void
    {
        self::$declared = null;
        Cache::forget(self::CACHE);
    }
}
