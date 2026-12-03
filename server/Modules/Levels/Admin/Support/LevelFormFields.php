<?php

declare(strict_types=1);

namespace Modules\Levels\Admin\Support;

use Encore\Admin\Facades\Admin;
use Encore\Admin\Form;
use Modules\Levels\Admin\Controllers\LevelGrantController;

/**
 * The shared user form (/admin/free-users, /admin/family-users) never sets a level or gives exp: it only points at the grant page, which does it
 * through the exp writer with a reason and a log, under the grant permission.
 */
final class LevelFormFields
{
    public static function apply(Form $form, string $screen): void
    {
        if (! Admin::user()->can(LevelGrantController::PERMISSION) && ! Admin::user()->can('*')) {
            return;
        }

        $form->html(
            '<a class="pnl-btn pnl-btn--secondary" href="' . e(url(config('admin.route.prefix') . '/level-grants')) . '">' . e(__('Grant level points')) . '</a>',
            __('Level')
        );
    }
}
