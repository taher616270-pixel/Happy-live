<?php

/**
 * Laravel-admin - admin builder based on Laravel.
 * @author z-song <https://github.com/z-song>
 *
 * Bootstraper for Admin.
 *
 * Here you can remove builtin form field:
 * Encore\Admin\Form::forget(['map', 'editor']);
 *
 * Or extend custom form field:
 * Encore\Admin\Form::extend('php', PHPEditor::class);
 *
 * Or require js and css assets:
 * Admin::css('/packages/prettydocs/css/styles.css');
 * Admin::js('/packages/prettydocs/js/main.js');
 *
 */

 use Encore\Admin\Form;
 use Encore\Admin\Facades\Admin;
use Encore\Admin\Widgets\Navbar;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use App\Models\Language;



Admin::favicon(getFavIcon());

// The navbar object lives as long as the process and this file runs on every request: the panel's own navbar adds each element once (\App\Admin\Widgets\PanelNavbar).
(function () {
    if (! $this->navbar instanceof \App\Admin\Widgets\PanelNavbar) {
        $this->navbar = new \App\Admin\Widgets\PanelNavbar();
    }
})->call(Admin::getFacadeRoot());

Admin::navbar(function ($navbar) {
    // A Renderable, not a rendered view: Admin::navbar() runs this closure
    // immediately (its body is a bare call_user_func), and under Octane that is
    // once per worker - before any request has resolved a locale. Computing the
    // menu here froze the ticked language at the panel default for the life of
    // the worker, so switching to Arabic changed the whole panel except the tick.
    // App\Admin\Widgets\LanguageMenu reads the table and the locale in
    // render(), which Navbar calls while building the page.
    $navbar->right(new \App\Admin\Widgets\LanguageMenu());
});

Admin::css ('css/engine-skin.css');
Admin::js(asset('js/laravel_admin.js'));

// The view factory outlives the request under Octane: register these once per
// worker, not once per request.
\App\Admin\Support\OncePerWorker::run(app('view'), 'admin-bootstrap-views', function () {
    app('view')->prependNamespace('admin', resource_path('views/admin'));
    view()->composer('admin::partials.menu', function (Illuminate\View\View $view) {
        $view->setPath(resource_path('views/admin/views/partials/menu.blade.php'));
    });
    view()->composer('admin::partials.footer', function (Illuminate\View\View $view) {
        $view->setPath(resource_path('views/admin/views/partials/footer.blade.php'));
    });

    view()->composer('admin::partials.js', function (Illuminate\View\View $view) {
        $view->setPath(resource_path('views/admin/views/partials/js.blade.php'));
    });

    view()->composer('admin::partials.css', function (Illuminate\View\View $view) {
        $view->setPath(resource_path('views/admin/views/partials/css.blade.php'));
    });
});

// Every upload field names its stored file from the content. 'image'
// is also registered by AppServiceProvider; repeated here so this list is whole.
Form::extend('file', App\Admin\Fields\File::class);
Form::extend('image', App\Admin\Fields\Image::class);
Form::extend('multipleFile', App\Admin\Fields\MultipleFile::class);
Form::extend('multipleImage', App\Admin\Fields\MultipleImage::class);

// The "Choose" modal of a picker pages and filters on the kit's grid (its page links and filter form carry `selectable` and `args`).
Form::extend('belongsTo', App\Admin\Fields\BelongsTo::class);
Form::extend('belongsToMany', App\Admin\Fields\BelongsToMany::class);

Form::extend('duration', App\Admin\Fields\Duration::class);   // Every duration is typed with a unit and is never empty / 0

// The form engine: these fields draw the kit (resources/views/vendor/admin/form/*) instead of iCheck, bootstrap-switch,
// bootstrap-number-input and inline-styled markup. The upload fields above do too (App\Admin\Fields\RendersUploadOnTheKit).
Form::extend('radio', App\Admin\Fields\Radio::class);
Form::extend('checkbox', App\Admin\Fields\Checkbox::class);
Form::extend('switch', App\Admin\Fields\SwitchField::class);
Form::extend('number', App\Admin\Fields\Number::class);
Form::extend('color', App\Admin\Fields\Color::class);   // HEX first, the kit's own picker (never the browser's RGB one)
Form::extend('html', App\Admin\Fields\Html::class);
Form::extend('divider', App\Admin\Fields\Divider::class);


// Click-to-enlarge (adminImagePreview), the select2 cleanup on pjax, the native form submit under Swoole: public/js/panel-kit.js.
