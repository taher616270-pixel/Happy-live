<?php

namespace App\Providers;

use App\Admin\Form\KitTools;
use App\Admin\Support\RequiredOnCreate;
use Encore\Admin\Form;
use Illuminate\Support\ServiceProvider;

/**
 * Hooks every laravel-admin Form, whichever controller builds it and however its
 * store() is written. Form::init callbacks are static, so this registers once
 * per process (Octane workers included) rather than once per request.
 */
class AdminFormServiceProvider extends ServiceProvider
{
    private static bool $registered = false;

    public function boot(): void
    {
        if (self::$registered) {
            return;
        }
        self::$registered = true;

        Form::init(fn (Form $form) => RequiredOnCreate::attach($form));
        \Encore\Admin\Grid\Column::extend('label', \App\Admin\Grid\KitLabel::class);   // a label in a grid cell is a kit badge
        \Encore\Admin\Grid\Column::extend('trunc', \App\Admin\Grid\KitTrunc::class);   // a long text in a grid cell is cut with an ellipsis
        Form::init(fn (Form $form) => KitTools::install($form));   // the form engine: the form's tools are kit buttons
    }
}
