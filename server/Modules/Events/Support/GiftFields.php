<?php

declare(strict_types=1);

namespace Modules\Events\Support;

use Modules\Events\Ports\GiftCatalogue;
use Encore\Admin\Form;
use Encore\Admin\Grid;
use Modules\Events\Entities\WeeklyStar;

/**
 * The gift pieces of the gift events' panel screens (weekly star, period event, weekly CP), one place for all of them: the picker the
 * event form offers and the list of the gifts an event counts. Both go through the gifts port, so a server without the gifts feature
 * offers no picker and lists nothing.
 */
final class GiftFields
{
    /** the "choose the three gifts" field of an event form; not offered when there is no gifts feature to choose from */
    public static function addPicker(Form $form): void
    {
        if ($picker = app(GiftCatalogue::class)->picker()) {
            $form->belongsToMany('gifts', $picker)
                ->rules('required|array|size:3', [
                    'size' => __('choose only 3 gifts.'),
                ]);
        }
    }

    /** the grid of the gifts an event counts (empty without the gifts feature) */
    public static function listFor(int|string $eventId): Grid
    {
        $weeklyEvent = WeeklyStar::find($eventId);
        $giftIds = $weeklyEvent->gifts->pluck('id')->toArray();
        $grid = new Grid($weeklyEvent->gifts()->getRelated());
        $grid->model()->whereIn('id', $giftIds);
        $grid->name(__('name'));
        $grid->column('img', trans('image'))->image('', '30');

        $grid->disableActions();
        $grid->disableCreateButton();
        $grid->disableFilter();
        $grid->disableRowSelector();
        $grid->disableExport();

        return $grid;
    }
}
