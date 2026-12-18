<?php

declare(strict_types=1);

namespace App\Admin\Support;

use Illuminate\Support\Arr;

/**
 * What one grid's search-and-filter bar needs, gathered while its pieces render (ONE component for search and filter, the same on
 * every table). laravel-admin renders the quick search, the filter button and the filter fields as separate views; each of them reports here
 * instead of drawing, and resources/views/vendor/admin/grid/table.blade.php draws the single <x-panel.find> from what they reported.
 */
final class GridFind
{
    /** @var array{search: ?array{name:string, value:string, placeholder:?string}, filters: ?array{action:string, id:string}, chips: list<array{0:string,1:string,2:string}>} */
    private static array $state = ['search' => null, 'filters' => null, 'chips' => []];

    public static function begin(): void
    {
        self::$state = ['search' => null, 'filters' => null, 'chips' => []];
    }

    public static function search(string $name, string $value, ?string $placeholder): void
    {
        self::$state['search'] = ['name' => $name, 'value' => $value, 'placeholder' => $placeholder];
    }

    public static function filters(string $action, string $id): void
    {
        self::$state['filters'] = ['action' => $action, 'id' => $id];
    }

    /**
     * One filter that has a value: its label, the form name it submits as (a[b] for a nested one), the value the visitor chose and, for a
     * select, the options (so the chip says "Country A", not 818).
     *
     * @param  mixed  $value
     * @param  array<string|int, mixed>|null  $options
     */
    public static function chip(string $label, string $name, $value, ?array $options = null): void
    {
        $text = self::text($value, $options);
        if ($text === '') {
            return;
        }

        self::$state['chips'][] = [$label, $text, self::withoutParam($name)];
    }

    /** a filter field reports itself: if the visitor gave it a value (in the address), it becomes a chip */
    public static function requested(string $label, string $name, ?array $options = null): void
    {
        self::chip($label, $name, request()->input(str_replace(['][', '[', ']'], ['.', '.', ''], $name)), $options);
    }

    /** @return array{search: ?array, filters: ?array, chips: list<array>} */
    public static function state(): array
    {
        return self::$state;
    }

    /**
     * The address a grid's form and Reset go to: the list's own, and - for the picker modal the panel's forms open - the `selectable` and `args`
     * the shared executor needs to answer at all.
     */
    public static function listUrl(): string
    {
        $url = request()->url();

        if (! request()->routeIs('admin.handle-selectable')) {
            return $url;
        }

        $own = array_filter(request()->only(['selectable', 'args']), fn ($v) => $v !== null);

        return $own ? $url . '?' . http_build_query($own) : $url;
    }

    /** the current list address without one filter's parameter (and without the page, which a changed filter starts over) */
    public static function withoutParam(string $name): string
    {
        $query = request()->query();
        Arr::forget($query, str_replace(['][', '[', ']'], ['.', '.', ''], $name));
        unset($query['page'], $query['_pjax']);

        return request()->url() . ($query ? '?' . http_build_query($query) : '');
    }

    /**
     * The hidden fields that keep the list's other parameters (a screen's own ?online=1, the page size) when the bar is submitted: a GET form
     * replaces the query string of its action with its fields.
     *
     * @param  list<string>  $owned  the names the bar's own fields submit (search key, filter columns)
     * @return array<string, string>
     */
    public static function kept(array $owned): array
    {
        $kept = [];
        $keep = function (string $name, $value) use (&$kept, &$keep): void {
            if (is_scalar($value)) {
                $kept[$name] = (string) $value;
            } elseif (is_array($value)) {
                // a list (the picker's args[0]) is kept as the fields name[0]=..., so the form sends back what the list was opened with
                foreach ($value as $key => $inner) {
                    $keep($name . '[' . $key . ']', $inner);
                }
            }
        };
        foreach (Arr::except(request()->query(), array_merge($owned, ['page', '_pjax', '_export_', '_sort'])) as $key => $value) {
            $keep((string) $key, $value);
        }

        return $kept;
    }

    /** @param mixed $value */
    private static function text($value, ?array $options): string
    {
        if (is_array($value)) {
            $parts = array_values(array_filter(array_map(fn ($v) => self::text($v, $options), $value), fn ($t) => $t !== ''));

            return implode(' - ', $parts);
        }
        if ($value === null || $value === '') {
            return '';
        }

        return (string) ($options[$value] ?? $value);
    }
}
