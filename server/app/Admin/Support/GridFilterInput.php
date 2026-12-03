<?php

namespace App\Admin\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Arr;

/**
 * Takes one key out of every bag a grid filter (or the filter's own view, request($name, $value)) can read it from.
 * See App\Admin\Support\Filters\IgnoresArrayInput.
 */
final class GridFilterInput
{
    public static function drop(string $key, ?Request $request = null): void
    {
        $request ??= request();

        $bags = [$request->query, $request->request];
        if ($request->isJson()) {
            $bags[] = $request->json();
        }

        foreach ($bags as $bag) {
            if (! Arr::has($bag->all(), $key)) {
                continue;
            }

            if (! str_contains($key, '.')) {
                $bag->remove($key);

                continue;
            }

            $all = $bag->all();
            Arr::forget($all, $key);
            $bag->replace($all);
        }
    }
}