<?php

namespace Modules\Gifts\Support;

use Closure;

/**
 * The tabs of the Gift Summary page that belong to other features. The page itself draws two tabs (users without an agency, the
 * monthly ranking); the places tab and the agencies tab are the places feature's and the agencies feature's, and appear only while that
 * feature is installed: each registers its tab here from its own provider, so this feature names neither.
 *
 *   GiftSummaryTabs::register('places', 'places', [
 *       'label'   => fn (): string => __('Places'),
 *       'order'   => 10,
 *       'model'   => fn ($query) => $query->select('place_id', ...)->groupBy('place_id'),   // shapes the grouped ledger query of the tab
 *       'card'    => fn ($row): string => '<html of the entity of the row>',               // the "Name" cell
 *       'filters' => fn ($gridFilter) => ...,                                              // optional: filters of the tab
 *   ]);
 *   GiftSummaryTabs::column('places', 'visitors_count', 'place_boom', fn () => __('visitors'), fn ($row) => '...');   // a column another feature adds
 *
 * A key is registered once: another owner taking it is a LogicException; the same owner again replaces quietly.
 */
final class GiftSummaryTabs
{
    /** @var array<string, array{owner: string, data: array<string, mixed>}> */
    private static array $tabs = [];

    /** @var array<string, array<string, array{owner: string, label: Closure, cell: Closure}>> */
    private static array $columns = [];

    /** @param array{label: Closure, order?: int, model: Closure, card: Closure, filters?: Closure} $data */
    public static function register(string $key, string $owner, array $data): void
    {
        $taken = self::$tabs[$key]['owner'] ?? null;
        if ($taken !== null && $taken !== $owner) {
            throw new \LogicException("gift summary tab '{$key}' is already registered by '{$taken}' (second registration by '{$owner}')");
        }
        self::$tabs[$key] = ['owner' => $owner, 'data' => $data];
    }

    /** An extra column of a tab, added by a feature that is not the tab's own. `$cell` receives the row of the grid. */
    public static function column(string $tab, string $key, string $owner, Closure $label, Closure $cell): void
    {
        $taken = self::$columns[$tab][$key]['owner'] ?? null;
        if ($taken !== null && $taken !== $owner) {
            throw new \LogicException("gift summary column '{$tab}.{$key}' is already registered by '{$taken}' (second registration by '{$owner}')");
        }
        self::$columns[$tab][$key] = ['owner' => $owner, 'label' => $label, 'cell' => $cell];
    }

    /** @return array<string, array<string, mixed>> key => tab data, by `order` */
    public static function all(): array
    {
        $tabs = array_map(fn (array $t) => $t['data'], self::$tabs);
        uasort($tabs, fn (array $a, array $b) => ($a['order'] ?? 100) <=> ($b['order'] ?? 100));

        return $tabs;
    }

    /** @return array<string, mixed>|null */
    public static function get(string $key): ?array
    {
        return self::$tabs[$key]['data'] ?? null;
    }

    /** @return array<string, array{owner: string, label: Closure, cell: Closure}> */
    public static function columnsOf(string $tab): array
    {
        return self::$columns[$tab] ?? [];
    }

    /** test seam: a test that registered a tab of its own takes it away again, the tabs of the booted features stay */
    public static function forget(string $key): void
    {
        unset(self::$tabs[$key], self::$columns[$key]);
    }

    /** test seam */
    public static function flush(): void
    {
        self::$tabs = [];
        self::$columns = [];
    }

    /** the card of a place, an agency or a user in a tab of the page (image, escaped name, id) */
    public static function entityDisplay($id, $name, $path, $default, $url): string
    {
        $cacheKey = "entity_image_{$id}";
        $image = \Illuminate\Support\Facades\Cache::remember($cacheKey, 3600, function () use ($path, $default, $id) {
            $url = getImagePath($path) ?? asset("images/{$default}");
            if (!isImageExists($url)) $url = asset("images/{$default}");
            return handleShowImageWithTypes($id, $url, 40, 40, 0);
        });

        // $name is set by the entity owner from inside the app (place_name,
        // agency name, user name) and is interpolated into the raw HTML
        // string below. Same order as the grids of the places, and
        // for the same reason: drop invalid UTF-8, strip control chars,
        // truncate while raw, escape exactly once, last.
        $name = mb_convert_encoding((string) $name, 'UTF-8', 'UTF-8');
        $name = preg_replace('/[\x00-\x1F\x7F]/u', '', $name);

        if (mb_strlen($name) > 50) {
            $name = mb_substr($name, 0, 50) . ' ...';
        }

        return view('gifts::admin.cells.entity', ['url' => $url, 'image' => $image, 'name' => $name, 'id' => $id])->render();
    }
}
