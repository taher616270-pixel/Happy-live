<?php

declare(strict_types=1);

namespace App\Admin\Grid;

use Encore\Admin\Grid;
use WeakMap;

/**
 * What a table says when it has no rows (resources/views/vendor/admin/grid/empty-grid.blade.php), so the admin is told what to do instead of "No data available".
 * A table with a create button already gets a guiding line and that button's link for free. A screen that wants its own words calls, in its grid:
 *
 *     KitEmpty::set($grid, __('No gifts yet'), __('Add a gift and it shows here.'), $addUrl, __('Add a gift'));
 *
 * (text, addUrl and addLabel are optional; $navigationKeys lists extra request keys of this screen that move around the list (a tab switch named other than `tab`) and so are not a filter; addUrl must be a url of the panel and is checked again where it is drawn). A table that has been filtered or searched says
 * "No results match these filters" with a clear link, whatever was set: an empty answer to a filter is not an empty list.
 */
final class KitEmpty
{
    /** the request keys that move around a list (a tab, a page, the page size, the sort, pjax, an export) and never narrow it */
    public const NAVIGATION_KEYS = ['tab', 'page', 'per_page', '_pjax', '_sort', '_export_', 'locale'];

    /** @var WeakMap<Grid, array{title: string, text: ?string, url: ?string, label: ?string, ignore: list<string>}>|null */
    private static ?WeakMap $states = null;

    public static function set(Grid $grid, string $title, ?string $text = null, ?string $addUrl = null, ?string $addLabel = null, array $navigationKeys = []): void
    {
        self::$states ??= new WeakMap();
        self::$states[$grid] = ['title' => $title, 'text' => $text, 'url' => $addUrl, 'label' => $addLabel, 'ignore' => array_values(array_map('strval', $navigationKeys))];
    }

    /** @return array{title: string, text: ?string, url: ?string, label: ?string, ignore: list<string>}|null */
    public static function get(Grid $grid): ?array
    {
        return self::$states[$grid] ?? null;
    }

    private const TAB_KEYS_ATTRIBUTE = 'kit.tab_keys';

    /**
     * <x-panel.tabs> calls this with its rendered links: a request key whose value differs from one link to the next (?type=4, ?filter=7, ?status=open,
     * and a tab that leaves it out) is the strip's own switch, so it is where the admin is, not a filter. Kept on the request, so it dies with it.
     */
    public static function noteTabs(string $html): void
    {
        if (! preg_match_all('~<a\b[^>]*\shref="([^"]*)"~i', $html, $m) || count($m[1]) < 2) {
            return;
        }
        $queries = array_map(function (string $href): array {
            parse_str((string) parse_url(html_entity_decode($href, ENT_QUOTES), PHP_URL_QUERY), $q);

            return array_map(fn ($v) => json_encode($v), $q);
        }, $m[1]);
        $found = [];
        foreach (array_unique(array_merge(...array_map('array_keys', $queries))) as $key) {
            if (count(array_unique(array_map(fn (array $q) => $q[$key] ?? null, $queries), SORT_REGULAR)) > 1) {
                $found[] = (string) $key;
            }
        }
        $attrs = request()->attributes;
        $attrs->set(self::TAB_KEYS_ATTRIBUTE, array_values(array_unique([...(array) $attrs->get(self::TAB_KEYS_ATTRIBUTE, []), ...$found])));
    }

    /** @return list<string> the tab keys of the strips drawn so far in this request */
    private static function tabKeys(): array
    {
        return (array) request()->attributes->get(self::TAB_KEYS_ATTRIBUTE, []);
    }

    /** the keys "Clear filters" keeps: where the admin is (the tab, the page size, the sort, the panel language) and what the screen named; the filters, the page and pjax go */
    public const KEPT_ON_CLEAR = ['tab', 'per_page', '_sort', 'locale'];

    /** the list's URL without its filters, still on the same tab */
    public static function clearUrl(string $url, array $query, array $extra = []): string
    {
        $kept = array_filter(
            array_intersect_key($query, array_flip([...self::KEPT_ON_CLEAR, ...$extra, ...self::tabKeys()])),
            fn ($v) => $v !== null && $v !== '' && $v !== []
        );

        return $kept === [] ? $url : $url . '?' . http_build_query($kept);
    }

    /** whether the request narrows the list (a search, a filter); a tab, paging, sorting and the page size do not. $extra: more keys of the screen that are not a filter */
    public static function isFiltered(array $query, array $extra = []): bool
    {
        $own = [...self::NAVIGATION_KEYS, ...$extra, ...self::tabKeys()];
        foreach ($query as $key => $value) {
            if (in_array($key, $own, true) || str_ends_with((string) $key, '_page') || $value === null || $value === '' || $value === []) {
                continue;
            }

            return true;
        }

        return false;
    }
}
