<?php

declare(strict_types=1);

namespace Modules\Events\Support;

use Encore\Admin\Grid;

/**
 * The pieces every event's prize list shares (the weekly star's, the PK's, the charge tiers', the weekly CP's): the name of what a prize gives
 * and its picture, as columns of a grid whose rows are prize rows (`type`, `target`, and the `ware` / `vip` / `badge` relations and `medal()`
 * every prize model has), and the "add a prize for this level" tool. The VIP and the badge are asked through their ports by the prize models.
 */
final class PrizeGrid
{
    /** what the prize gives: the ware's, VIP's, badge's or medal's name, or the coins */
    public static function name(Grid $grid): void
    {
        $grid->column('gift_id', __('gifts'))->display(fn () => e((string) (EventPrizes::label($this)['name'] ?? '')));
    }

    /** the picture of what the prize gives (left out of an export) */
    public static function image(Grid $grid): void
    {
        if (request()->filled('_export_')) {
            return;
        }

        $grid->column('image', __('image'))->display(fn () => \App\Admin\Support\GridImage::product(EventPrizes::url(EventPrizes::image($this)), $this->id));
    }

    /** the button that adds a prize at this level, and the level's title beside it */
    public static function levelTools(Grid $grid, string $createUrl, string $addLabel, string $title): void
    {
        $grid->tools(function (Grid\Tools $tools) use ($createUrl, $addLabel, $title) {
            $tools->append(\Illuminate\Support\Facades\Blade::render(
                '<x-panel.button variant="primary" size="sm" icon="fa fa-plus" :href="$url">{{ $label }}</x-panel.button> <strong>{{ $title }}</strong>',
                ['url' => $createUrl, 'label' => $addLabel, 'title' => $title]
            ));
        });
    }
}
