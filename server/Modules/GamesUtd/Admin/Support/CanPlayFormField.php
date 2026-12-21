<?php

declare(strict_types=1);

namespace Modules\GamesUtd\Admin\Support;

use Encore\Admin\Form;
use Modules\GamesUtd\Services\GamesVisibility;

/**
 * The "can play" switch of the panel's user forms (users.can_play: 2 = always, 3 = never, 0 = follow the rule). On
 * edit it shows what the user sees now: the rule plus the admin switch.
 */
final class CanPlayFormField
{
    public static function apply(Form $form): void
    {
        $states = [
            'default'  => ['value' => 0, 'text' => 'yes', 'color' => 'success'],
            'on'  => ['value' => 2, 'text' => 'yes', 'color' => 'success'],
            'off' => ['value' => 3, 'text' => 'no', 'color' => 'danger'],
        ];

        if ($form->isCreating()) {
            $form->switch('can_play', __('canPlay'))->default(0)->states($states);
        } elseif ($form->isEditing()) {
            $form->switch('can_play', __('canPlay'))->value(function () use ($form) {
                return app(GamesVisibility::class)->seen($form->model()) ? 'on' : 'off';
            })->states($states);
        }
    }
}
