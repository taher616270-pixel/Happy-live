<?php

namespace App\Admin\Support;

use Encore\Admin\Facades\Admin;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;

/**
 * The one breadcrumb of the panel ("the big title and the breadcrumb said the same thing twice, and the path was wrong"):
 * Home / the section of the menu / the page, built from the admin menu itself so every page has the same shape and the same words in the
 * language of the panel. A page under a page (create, edit, a record) adds one more step.
 *
 * @phpstan-type Crumb array{label: string, url: ?string}
 */
final class PanelBreadcrumb
{
    /** @return list<array{label: string, url: ?string}> */
    public static function trail(?string $header = null, array $legacy = []): array
    {
        $home = ['label' => (string) __('Home'), 'url' => admin_url('/')];
        $relative = self::relativePath();

        if ($relative === '') {
            return [['label' => $home['label'], 'url' => null]];
        }

        $best = self::match(self::leaves(Admin::menu()), $relative, (is_string($tab = request()->query('tab', '')) ? $tab : ''));
        if ($best === null) {
            $title = trim(strip_tags((string) $header));

            return [$home, ['label' => $title !== '' ? $title : (Lang::has($h = Str::headline(Str::before($relative, '/'))) ? (string) __($h) : $h), 'url' => null]];
        }

        $items = [$home];
        foreach ($best['parents'] as $parent) {
            // a section and its only page often share a name (Users / Users): the page says it
            if ($parent !== $best['title']) {
                $items[] = ['label' => $parent, 'url' => null];
            }
        }

        $rest = trim(Str::after($relative, self::pathOf($best['uri'])), '/');
        $extra = self::extraSteps($rest);
        $items[] = ['label' => $best['title'], 'url' => $extra === [] ? null : admin_url($best['uri'])];
        foreach ($extra as $label) {
            $items[] = ['label' => $label, 'url' => null];
        }

        return $items;
    }

    private static function relativePath(): string
    {
        $path = trim((string) request()->path(), '/');
        $prefix = trim((string) config('admin.route.prefix'), '/');

        return trim($prefix !== '' && str_starts_with($path . '/', $prefix . '/') ? substr($path, strlen($prefix)) : $path, '/');
    }

    private static function pathOf(string $uri): string
    {
        return trim(Str::before($uri, '?'), '/');
    }

    /**
     * @param  array<int, array<string, mixed>>  $nodes
     * @param  list<string>  $parents
     * @return list<array{title: string, uri: string, parents: list<string>}>
     */
    private static function leaves(array $nodes, array $parents = []): array
    {
        $out = [];
        foreach ($nodes as $node) {
            $title = self::title($node['title'] ?? '');
            $children = $node['children'] ?? [];
            $uri = (string) ($node['uri'] ?? '');
            if ($children !== []) {
                $out = array_merge($out, self::leaves($children, array_merge($parents, [$title])));
            }
            if ($uri !== '' && $uri !== '/' && ! str_starts_with($uri, 'http')) {
                $out[] = ['title' => $title, 'uri' => $uri, 'parents' => $parents];
            }
        }

        return $out;
    }

    private static function title(mixed $title): string
    {
        if (is_array($title)) {
            $title = $title[app()->getLocale()] ?? reset($title);
        }

        return trim((string) __((string) $title));
    }

    /**
     * The leaf whose address the page is at or under: an exact address wins (with its ?tab= when it names one), then the longest one that
     * the path continues from at a segment boundary.
     *
     * @param  list<array{title: string, uri: string, parents: list<string>}>  $leaves
     * @return array{title: string, uri: string, parents: list<string>}|null
     */
    private static function match(array $leaves, string $relative, string $tab): ?array
    {
        $best = null;
        $bestScore = -1;
        foreach ($leaves as $leaf) {
            $path = self::pathOf($leaf['uri']);
            if ($path === '') {
                continue;
            }
            $leafTab = str_contains($leaf['uri'], 'tab=') ? (string) Str::between($leaf['uri'], 'tab=', '&') : '';
            if ($leafTab !== '' && $leafTab !== $tab) {
                continue;
            }
            if ($relative === $path) {
                $score = 1000 + strlen($path) + ($leafTab !== '' ? 1 : 0);
            } elseif (str_starts_with($relative, $path . '/')) {
                $score = strlen($path);
            } else {
                continue;
            }
            if ($score > $bestScore) {
                $best = $leaf;
                $bestScore = $score;
            }
        }

        return $best;
    }

    /** @return list<string> the steps after the menu page: create, a record, its edit form */
    private static function extraSteps(string $rest): array
    {
        if ($rest === '') {
            return [];
        }
        $segments = explode('/', $rest);
        $steps = [];
        foreach ($segments as $segment) {
            if ($segment === 'create') {
                $steps[] = (string) trans('admin.create');
            } elseif ($segment === 'edit') {
                $steps[] = (string) trans('admin.edit');
            } elseif (ctype_digit($segment)) {
                if (! in_array('edit', $segments, true)) {
                    $steps[] = (string) trans('admin.view');
                }
            } else {
                $steps[] = \Illuminate\Support\Facades\Lang::has(Str::headline($segment)) ? (string) __(Str::headline($segment)) : Str::headline($segment);
            }
        }

        return array_values(array_unique($steps));
    }
}
