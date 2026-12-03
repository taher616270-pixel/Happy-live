<?php

use App\Models\AdminMenu;

return [

    // Password of the platform admin that `migrate` creates on an empty database (12+ characters). Empty: a random one is generated and
    // printed once. Read here, not with env() in the migration, so it also works when the config is cached.
    'initial_password' => env('ADMIN_INITIAL_PASSWORD', ''),
    'initial_email' => env('ADMIN_EMAIL', ''),

    /*
    |--------------------------------------------------------------------------
    | Laravel-admin name
    |--------------------------------------------------------------------------
    |
    | This value is the name of laravel-admin, This setting is displayed on the
    | login page.
    |
    */
    'name' => (env('APP_NAME') ?: 'App Go').'_Admin',
    'company_name' => env('COMPANY_NAME') ?: env('APP_NAME') ?: 'App Go',
    'locale' => app()->getLocale(),


    /*
    |--------------------------------------------------------------------------
    | Laravel-admin bootstrap setting
    |--------------------------------------------------------------------------
    |
    | This value is the path of laravel-admin bootstrap file.
    |
    */
    'bootstrap' => app_path('Admin/bootstrap.php'),

    /*
    |--------------------------------------------------------------------------
    | Laravel-admin route settings
    |--------------------------------------------------------------------------
    |
    | The routing configuration of the admin page, including the path prefix,
    | the controller namespace, and the default middleware. If you want to
    | access through the root path, just set the prefix to empty string.
    |
    */
    'route' => [

        'prefix' => env('ADMIN_ROUTE_PREFIX', 'admin'),

        'namespace' => 'App\\Admin\\Controllers',

        'middleware' => [
            'web',
            'admin',
            'enhancedMultiLanguage',
            'admin.permission:denyPortalRoles',
            'production.error',
            'admin.rbac',
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Admin IP allowlist
    |--------------------------------------------------------------------------
    |
    | Optional list of IPs allowed to reach admin routes. Leave empty to allow
    | all IPs. Enforced by the 'admin.access' middleware. Set via the
    | ADMIN_ALLOWED_IPS env var as a comma-separated list.
    |
    */
    'allowed_ips' => array_filter(array_map('trim', explode(',', env('ADMIN_ALLOWED_IPS', '')))),

    /*
    |--------------------------------------------------------------------------
    | Laravel-admin install directory
    |--------------------------------------------------------------------------
    |
    | The installation directory of the controller and routing configuration
    | files of the administration page. The default is `app/Admin`, which must
    | be set before running `artisan admin::install` to take effect.
    |
    */
    'directory' => app_path('Admin'),

    /*
    |--------------------------------------------------------------------------
    | Laravel-admin html title
    |--------------------------------------------------------------------------
    |
    | Html title for all pages.
    |
    */
    'title' => 'Admin',

    /*
    |--------------------------------------------------------------------------
    | Access via `https`
    |--------------------------------------------------------------------------
    |
    | Defaults to TRUE, and that default is the security control.
    |
    | admin_url() does not merely read this value -- it passes it to url() as
    | the $secure argument, and an explicit false there OVERRIDES the global
    | URL::forceScheme('https') this application sets in AppServiceProvider.
    | So while url('/admin/login') correctly answered https, admin_url('login')
    | answered http, and admin_url is what the login form's action and the
    | language switcher's $.post are built from.
    |
    | Where ADMIN_HTTPS was simply not
    | in the .env: the panel served over https rendered
    |     <form action="http://<domain>/admin/login">
    | so the browser warned that the admin password was about to be sent
    | unprotected -- and it would have been. The same page posted the language
    | switch to an http:// URL, which the browser blocks outright as mixed
    | content, so clicking a language did nothing at all and said nothing.
    |
    | The old default was false, which means every buyer who never learns this
    | variable exists ships a panel that leaks its own admin password. A default
    | must be the safe answer: it is true unless APP_URL is explicitly http://
    | (a local checkout), and ADMIN_HTTPS overrides it either way.
    |
    */
    'https' => env('ADMIN_HTTPS', ! str_starts_with(strtolower((string) env('APP_URL', '')), 'http://')),

    /*
    |--------------------------------------------------------------------------
    | Server-side pjax under Octane/Swoole
    |--------------------------------------------------------------------------
    |
    | true (the default): the X-PJAX header reaches Encore\Admin\Middleware\Pjax,
    | so a click or a filter answers with the #pjax-container fragment plus
    | X-PJAX-URL instead of the whole document, and the browser keeps its
    | already-loaded assets.
    |
    | false (ADMIN_PJAX_SERVER=false, then restart the Octane workers):
    | DisablePjaxForOctane strips the header, the server answers every request
    | with a full page, and the GET filter/search forms do a native reload.
    |
    | Safe as a default because no view or controller starts a handler on
    | DOMContentLoaded any more (NOT_YET_CONVERTED in
    | tests/Feature/Admin/PjaxSafeInlineScriptsTest.php is empty and the test
    | keeps it that way).
    |
    | Plain PHP (no ext-swoole) was never affected: there the header always
    | reaches the middleware.
    |
    */
    'pjax_server' => env('ADMIN_PJAX_SERVER', true),

    /*
    |--------------------------------------------------------------------------
    | Laravel-admin auth setting
    |--------------------------------------------------------------------------
    |
    | Authentication settings for all admin pages. Include an authentication
    | guard and a user provider setting of authentication driver.
    |
    | You can specify a controller for `login` `logout` and other auth routes.
    |
    */
    'auth' => [

        'controller' => App\Admin\Controllers\AuthController::class,

        'guard' => 'admin',

        'guards' => [
            'admin' => [
                'driver'   => 'session',
                'provider' => 'admin',
            ],
        ],

        'providers' => [
            'admin' => [
                'driver' => 'eloquent',
                'model'  => \App\Models\Admin::class,
//                'model'  => Encore\Admin\Auth\Database\Administrator::class,
            ],
        ],

        // Add "remember me" to login form
        'remember' => true,

        // Redirect to the specified URI when user is not authorized.
        'redirect_to' => 'login',

        // The URIs that should be excluded from authorization.
        'excepts' => [
            'login',
            'auth/logout',
            'locale',
            // forgot password by e-mail: asked and finished by someone who cannot sign in
            'password/forgot',
            'password/reset',
            'password/reset/*',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Laravel-admin upload setting
    |--------------------------------------------------------------------------
    |
    | File system configuration for form upload files and images, including
    | disk and upload path.
    |
    */
    'upload' => [

        // Disk in `config/filesystem.php`.
        'disk' => 'admin',

        // Image and file upload path under the disk above.
        'directory' => [
            'image' => 'images',
            'file'  => 'files',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Laravel-admin database settings
    |--------------------------------------------------------------------------
    |
    | Here are database settings for laravel-admin builtin model & tables.
    |
    */
    'database' => [

        // Database connection for following tables.
        'connection' => '',

        // User tables and model.
        'users_table' => 'admin_users',
        'users_model' => Encore\Admin\Auth\Database\Administrator::class,

        // Role table and model.
        'roles_table' => 'admin_roles',
        'roles_model' => Encore\Admin\Auth\Database\Role::class,

        // Permission table and model.
        'permissions_table' => 'admin_permissions',
        'permissions_model' => Encore\Admin\Auth\Database\Permission::class,

        // Menu table and model.
        'menu_table' => 'admin_menu',
        'menu_model' => AdminMenu::class,

        // Pivot table for table above.
        'operation_log_table'    => 'admin_operation_log',
        'user_permissions_table' => 'admin_user_permissions',
        'role_users_table'       => 'admin_role_users',
        'role_permissions_table' => 'admin_role_permissions',
        'role_menu_table'        => 'admin_role_menu',
    ],

    /*
    |--------------------------------------------------------------------------
    | User operation log setting
    |--------------------------------------------------------------------------
    |
    | By setting this option to open or close operation log in laravel-admin.
    |
    */
    'operation_log' => [

        'enable' => true,

        /*
         * Only logging allowed methods in the list
         */
        'allowed_methods' => ['GET', 'HEAD', 'POST', 'PUT', 'DELETE', 'CONNECT', 'OPTIONS', 'TRACE', 'PATCH'],

        /*
         * Routes that will not log to database.
         *
         * All method to path like: admin/auth/logs
         * or specific method to path like: get:admin/auth/logs.
         */
        'except' => [
            env('ADMIN_ROUTE_PREFIX', 'admin').'/auth/logs*',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Indicates whether to check route permission.
    |--------------------------------------------------------------------------
    */
    'check_route_permission' => true,

    /*
    |--------------------------------------------------------------------------
    | Indicates whether to check menu roles.
    |--------------------------------------------------------------------------
    */
    'check_menu_roles'       => true,

    /*
    |--------------------------------------------------------------------------
    | User default avatar
    |--------------------------------------------------------------------------
    |
    | Set a default avatar for newly created users.
    |
    */
    'default_avatar' => '/vendor/laravel-admin/AdminLTE/dist/img/default-avatar.svg',

    /*
    |--------------------------------------------------------------------------
    | Admin map field provider
    |--------------------------------------------------------------------------
    |
    | Supported: "tencent", "google", "yandex".
    |
    */
    'map_provider' => 'google',

    /*
    |--------------------------------------------------------------------------
    | Application Skin
    |--------------------------------------------------------------------------
    |
    | This value is the skin of admin pages.
    | @see https://adminlte.io/docs/2.4/layout
    |
    | Supported:
    |    "skin-blue", "skin-blue-light", "skin-yellow", "skin-yellow-light",
    |    "skin-green", "skin-green-light", "skin-purple", "skin-purple-light",
    |    "skin-red", "skin-red-light", "skin-black", "skin-black-light".
    |
    */
    'skin' => env('ADMIN_SKIN', 'skin-black-light'),

    /*
    |--------------------------------------------------------------------------
    | Application layout
    |--------------------------------------------------------------------------
    |
    | This value is the layout of admin pages.
    | @see https://adminlte.io/docs/2.4/layout
    |
    | Supported: "fixed", "layout-boxed", "layout-top-nav", "sidebar-collapse",
    | "sidebar-mini".
    |
    */
    'layout' => ['sidebar-mini'],

    /*
    |--------------------------------------------------------------------------
    | Login page background image
    |--------------------------------------------------------------------------
    |
    | This value is used to set the background image of login page.
    |
    */
    'login_background_image' => '',

    /*
    |--------------------------------------------------------------------------
    | Show version at footer
    |--------------------------------------------------------------------------
    |
    | Whether to display the version number of laravel-admin at the footer of
    | each page
    |
    */
    'show_version' => false,

    /*
    |--------------------------------------------------------------------------
    | Show environment at footer
    |--------------------------------------------------------------------------
    |
    | Whether to display the environment at the footer of each page
    |
    */
    'show_environment' => false,

    /*
    |--------------------------------------------------------------------------
    | Menu bind to permission
    |--------------------------------------------------------------------------
    |
    | whether enable menu bind to a permission
    */
    'menu_bind_permission' => true,

    /*
    |--------------------------------------------------------------------------
    | Enable default breadcrumb
    |--------------------------------------------------------------------------
    |
    | Whether enable default breadcrumb for every page content.
    */
    'enable_default_breadcrumb' => true,

    /*
    |--------------------------------------------------------------------------
    | Enable/Disable assets minify
    |--------------------------------------------------------------------------
    */
    'minify_assets' => [

        // Assets will not be minified.
        'excepts' => [

        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Exclude route from generate menu command
    |--------------------------------------------------------------------------
    */
    'menu_exclude' => [
        '_handle_selectable_',
        '_handle_renderable_',
    ],

    /*
    |--------------------------------------------------------------------------
    | Alert message that will displayed on top of the page.
    |--------------------------------------------------------------------------
    */
    'top_alert' => '',

    /*
    |--------------------------------------------------------------------------
    | The global Grid action display class.
    |--------------------------------------------------------------------------
    */
    'grid_action_class' => \Encore\Admin\Grid\Displayers\DropdownActions::class,

    /*
    |--------------------------------------------------------------------------
    | Extension Directory
    |--------------------------------------------------------------------------
    |
    | When you use command `php artisan admin:extend` to generate extensions,
    | the extension files will be generated in this directory.
    */
    'extension_dir' => app_path('Admin/Extensions'),

    /*
    |--------------------------------------------------------------------------
    | Settings for extensions.
    |--------------------------------------------------------------------------
    |
    | You can find all available extensions here
    | https://github.com/laravel-admin-extensions.
    |
    */
    'extensions' => [
        'multi-language' => [
            // MUST stay true. KevinSoft\MultiLanguage\MultiLanguageServiceProvider::boot()
            // registers, under this same 'admin' prefix + config('admin.route.middleware'),
            // the /admin/auth/login screen (a real, separately-used login gate —
            // see AdminLoginGateTypeMatrixTest::GATES) and its "multi-language::login"
            // view namespace via loadViewsFrom(); disabling this extension takes
            // that route down with "No hint path defined for [multi-language]".
            //
            // Its OWN locale-setting middleware is neutralised instead, at the
            // alias level (app/Http/Kernel.php): every route group in the app —
            // this one included, via config('admin.route.middleware')'s
            // 'enhancedMultiLanguage' entry — either references that alias
            // directly, or references the raw 'multiLanguage' alias which now
            // resolves to the exact same App\Http\Middleware\EnhancedMultiLanguage
            // class. The vendor's own MultiLanguageMiddleware is still pushed
            // onto the global 'web' group by this ServiceProvider's boot(), but
            // 'web' is always expanded EARLIER than 'multiLanguage'/
            // 'enhancedMultiLanguage' in every route's middleware array, so our
            // middleware always runs after it and wins.
            'enable' => true,
            // No 'languages' key, and none is read from here by application
            // code any more: every panel screen, switcher endpoint and login
            // view asks App\Models\Language directly, so a language enabled
            // from the Languages screen is live on the next request instead of
            // on the next Octane worker restart. AppServiceProvider::
            // setupLanguages() still mirrors the enabled list into
            // extensions.multi-language.languages purely so the vendor
            // package's own (shadowed) controller cannot fault on a null.
            //
            // 'default' likewise: the no-signal panel language is the row the
            // admin marked as default in that screen (Language::defaultCode()),
            // not this value. Kept only because the vendor package reads it.
            'default' => env('APP_PANEL_LANG', 'ar'),
            // if or not show multi-language login page, optional, default is true
            'show-login-page' => true,
            // Kept off: the real switcher is the custom navbar wired in
            // app/Admin/bootstrap.php (Admin::navbar(...) + resources/views/
            // vendor/multi-language/language-menu.blade.php).
            //
            // It posts to /admin/locale, which the VENDOR's controller answers,
            // not ours: this package registers that route in a booted()
            // callback that runs before app/Admin/routes.php, and Laravel
            // matches the first route registered. Measured with
            // `route:list --path=admin/locale --method=POST` - only
            // admin/locale reaches the vendor MultiLanguageController. That vendor controller validates against
            // the 'languages' key below, which is why
            // App\Http\Middleware\EnhancedMultiLanguage refreshes that key from
            // the `languages` table on every panel request.
            'show-navbar' => false,
            // the cookie name for the multi-language var, optional, default is 'locale'
            'cookie-name' => 'locale'
        ],
    ],
];
