<?php

namespace App\Admin\Widgets;

use Encore\Admin\Widgets\Widget;
use Illuminate\Contracts\Support\Renderable;

/**
 * A statistic tile for the screens still built in PHP (Content/Row/Column).
 *
 * It draws the one stat component of the panel (components/panel/stat-card),
 * the same tile the Blade screens place with <x-panel::stat-card>, so a page
 * has one shape of statistic whichever way it is built. The AdminLTE
 * small-box it used to draw (and the second copy of it, CustomInfoBox) are
 * gone; the constructor keeps its old signature so no caller changes.
 */
class InfoBox extends Widget implements Renderable
{
    /** AdminLTE bg-<color> names callers still pass, read as the tile's tone */
    private const TONES = [
        'green' => 'success', 'olive' => 'success', 'lime' => 'success',
        'red' => 'danger', 'maroon' => 'danger', 'fuchsia' => 'danger',
        'yellow' => 'warning', 'orange' => 'warning',
        'aqua' => 'info', 'teal' => 'info', 'light-blue' => 'info',
    ];

    /**
     * @param string      $name  the label under the value
     * @param string      $icon  a Font Awesome name without its "fa-"
     * @param string      $color an AdminLTE colour name (aqua, green, yellow, red, ...)
     * @param string|null $link  where "more" goes; nothing when empty
     * @param mixed       $info  the value
     */
    public function __construct($name, $icon, $color, $link, $info)
    {
        $this->data = [
            'label' => (string) $name,
            'icon' => trim((string) $icon) === '' ? null : 'fa fa-' . trim((string) $icon),
            'tone' => self::TONES[(string) $color] ?? 'accent',
            'href' => $link ?: null,
            'value' => $info,
            'more' => trans('admin.more'),
        ];
    }

    public function render()
    {
        $data = $this->data;
        if ($data['value'] !== null && ! is_scalar($data['value'])) {
            $data['value'] = (string) $data['value'];
        }

        return view('components.panel.stat-card', $data + ['attributes' => new \Illuminate\View\ComponentAttributeBag(), 'slot' => ''])->render();
    }
}
