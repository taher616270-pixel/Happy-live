<?php

declare(strict_types=1);

namespace App\Admin\Grid;

use Encore\Admin\Grid\Displayers\Label;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Support\Arr;

/**
 * `$grid->column(...)->label($style)` on the kit: laravel-admin prints an AdminLTE `label label-success` span; the panel prints a kit badge. The style
 * (a name, or a map of value => name) keeps its meaning: success, danger, warning, info, primary (accent) and default (neutral).
 */
final class KitLabel extends Label
{
    private const TONES = ['success' => 'success', 'danger' => 'danger', 'warning' => 'warning', 'info' => 'info', 'primary' => 'accent', 'default' => 'neutral'];

    public function display($style = 'success')
    {
        $value = $this->value instanceof Arrayable ? $this->value->toArray() : $this->value;

        return collect((array) $value)->map(function ($item) use ($style) {
            $name = $style;
            if (is_array($style)) {
                $original = $this->getColumn()->getOriginal();
                $key = is_string($original) || is_int($original) || is_bool($original) ? (is_bool($original) ? (int) $original : $original) : $item;
                $name = Arr::get($style, $key, 'success');
            }

            return KitCell::badge((string) $item, self::TONES[(string) $name] ?? 'neutral');
        })->implode(' ');
    }
}
