<?php

namespace App\Providers;

use App\Admin\Fields\Image;
use App\Classes\UserHandling;
use App\Helpers\Common;
use App\Helpers\CustomNotification;
use App\Models\Language;
use App\Models\Setting;
use App\Services\SettingsService;
use App\Models\User;
use App\Observers\ConfigObserver;
use App\Observers\PersonalAccessTokenObserver;
use App\Observers\SettingObserver;
use App\Observers\UserObserver;
use App\Repositories\Community\SearchRepository;
use App\Repositories\Community\SearchRepositoryInterface;
use App\Services\RedisService;
use Carbon\Carbon;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Form;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;
use App\Support\LocalizedText;
use App\Support\SchemaProbe;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Permission::error() ends the process with exit; in a test that ends phpunit (see the class). Only a run of phpunit: a server that has APP_ENV=testing
        // does not get its Pjax replaced (phpunit's TestCase is loaded only when it is the one running)
        if ($this->app->runningUnitTests() && class_exists(\PHPUnit\Framework\TestCase::class, false)) {
            \App\Support\Testing\PermissionDenyDoesNotExit::install();
        }

        // The space classes moved from app/ into the feature modules: their old names keep answering (queued jobs, other modules'
        // traits and parents), from the first line of the boot, before any module provider loads a class that names them.
        // (any module that ships a Support/MovedClasses is asked, found by its folder: the base names no feature class)
        foreach (glob(base_path('Modules/*/Support/MovedClasses.php')) ?: [] as $registry) {
            $movedClasses = 'Modules' . chr(92) . basename(dirname($registry, 2)) . chr(92) . 'Support' . chr(92) . 'MovedClasses';
            if (class_exists($movedClasses) && method_exists($movedClasses, 'register')) {
                $movedClasses::register();
            }
        }
        // the operation log (auth/logs) keeps laravel-admin's route and permission and draws with the kit
        $this->app->bind(\Encore\Admin\Controllers\LogController::class, \App\Admin\Controllers\OperationLogController::class);
        // the menu editor (auth/menu) keeps laravel-admin's route and draws with its own form checks
        $this->app->bind(\Encore\Admin\Controllers\MenuController::class, \App\Admin\Controllers\MenuController::class);
        // the language switch of the package's own route (admin/locale) takes only text
        $this->app->bind(\KevinSoft\MultiLanguage\Http\Controllers\MultiLanguageController::class, \App\Admin\Controllers\VendorLocaleController::class);

        // The sign-in methods by `type`: the base carries email + password; an extension registers its own from its provider
        // (no database here: whether an extension is switched on is asked per request, in AuthMethodRegistry::find()).
        $this->app->singleton(\App\Support\Auth\AuthMethodRegistry::class, function (): \App\Support\Auth\AuthMethodRegistry {
            $registry = new \App\Support\Auth\AuthMethodRegistry();
            $registry->register(new \App\Services\Auth\EmailPasswordLogin());

            return $registry;
        });

        // The push providers (Firebase is the default; another company is an add-on that registers itself here) and the one the panel selected.
        $this->app->singleton(\App\Services\Notifications\PushProviders::class);
        $this->app->bind(\App\Contracts\PushProvider::class, fn ($app) => $app->make(\App\Services\Notifications\PushProviders::class)->active());

        // Every route naming Encore's shared action executor runs the gated one
        // in /admin.
        $this->app->bind(
            \Encore\Admin\Controllers\HandleController::class,
            \App\Admin\Controllers\AdminHandleController::class
        );

        // Production is behind TLS, so https is forced unless APP_URL is explicitly plain http:// (a local checkout) or APP_FORCE_HTTPS says otherwise.
        if (config('app.force_https')) {
            URL::forceScheme('https');
        }
        \App\Support\AssetOrigin::apply(app('url'), config('app.url'), config('app.asset_url'));

        // Octane safety: an 'array' cache driver is per-worker (NOT shared), so
        // cached settings/colors go stale across workers and admin-panel changes
        // stop propagating (e.g. text colors stuck on an old value for requests
        // served by other workers). If something forced 'array' but redis is
        // configured, prefer redis so the cache is cluster-consistent and panel
        // edits apply everywhere. Falls back to the configured driver when redis
        // is absent, so a deploy without redis is unaffected.
        // Not while testing: phpunit sets 'array' deliberately so the suite needs
        // no redis, and REDIS_HOST carries a default, so this would have forced
        // every test onto a redis nobody asked for.
        if (! $this->app->runningUnitTests()
            && config('cache.default') === 'array'
            && config('database.redis.default.host')) {
            config(['cache.default' => 'redis']);
        }

        Form::extend('image', Image::class);
        \App\Http\Middleware\AtomicPanelFormSave::register();
        // Account forms must not open pre-filled by browser autofill.
        Form::extend('password', \App\Admin\Fields\Password::class);
        Form::extend('text', \App\Admin\Fields\Text::class);

        if ($this->app->isLocal()) {
            $this->app->register(\Laravel\Telescope\TelescopeServiceProvider::class);
            $this->app->register(TelescopeServiceProvider::class);
            $this->app->register(\Fruitcake\LaravelDebugbar\ServiceProvider::class);
        }

        $this->app->bind('RedisService', fn($app) => new RedisService());
        $this->app->bind('UserHandling', fn($app) => new UserHandling());
        $this->app->bind('CustomNotification', fn($app) => new CustomNotification());
        $this->app->bind(\App\Contracts\PageCatalog::class, \App\Services\Pages\EloquentPageCatalog::class);
        // PORT AccountLinks: a base without account switching links no accounts
        $this->app->bindIf(\App\Support\Accounts\AccountLinks::class, \App\Support\Accounts\NullAccountLinks::class);
        // PORT RewardGrant: one granter per reward type, registered by the feature that owns the type; an unregistered type is NullRewardGranter
        $this->app->singletonIf(\App\Services\Rewards\RewardGrant::class);
        // the reward engine: one list of kinds, the surfaces the paying features declare, the ledger, and the entry the features call
        $this->app->singleton(\App\Rewards\RewardKinds::class);
        // the balance settlers of a deleted user, agency or BD: each feature that keeps a balance registers its own (the base names none)
        $this->app->singleton(\App\Support\Account\AccountForfeiters::class);
        $this->app->singleton(\App\Rewards\RewardSurfaces::class);
        $this->app->singleton(\App\Rewards\RewardUsage::class);
        $this->app->singleton(\App\Rewards\RewardLedger::class);
        $this->app->singleton(\App\Rewards\Rewards::class);
        // PORT HomePage: a base without a public site answers `/` with an empty 200; a feature binds its page over it
        $this->app->bindIf(\App\Contracts\HomePage::class, \App\Support\NullPorts\NullHomePage::class);
        // PORT DisplayId: the base shows and searches the uid only (a feature that lets people wear another number binds the real one over this)
        $this->app->bindIf(\App\Contracts\DisplayId::class, \App\Support\NullPorts\NullDisplayId::class);
        // PORT CoinRate: the one price of the coin (coins per 1 USD); the feature that owns the coin binds the real one, a base without it refuses to answer
        $this->app->bindIf(\App\Contracts\CoinRate::class, \App\Support\NullPorts\NullCoinRate::class);
        // PORT AnimatedMediaPort: a base without the animated_media feature knows still pictures only (the feature binds the real one over this)
        $this->app->bindIf(\App\Contracts\AnimatedMediaPort::class, \App\Support\NullPorts\NullAnimatedMedia::class);
        // P4: the base answers "which areas may this panel account reach" with its fail-closed default; a feature that has
        // areas binds its own (bindIf: whichever provider registers first, the feature's bind() wins).
        $this->app->bindIf(\App\Contracts\AdminRecordScope::class, \App\Services\Admin\DefaultAdminRecordScope::class);
        $this->app->bind(SearchRepositoryInterface::class, SearchRepository::class);

        // Request-scoped AppSetting: settings.json is read once per request (the
        // app setting resource calls settings() ~6x), and Octane resets scoped
        // instances between requests so runtime toggles never go stale. NOT a
        // worker-persistent singleton/static — that would cache stale flags.
        $this->app->scoped(\App\Classes\AppSetting::class, fn() => new \App\Classes\AppSetting());

        // `php artisan migrate` on an existing install ends with the sync of the rows and texts that live in code (appgo:sync).
        // Not a listener on the command events: the console kernel holds the dispatcher it was built with, before the
        // Octane one below replaces it, so a listener on the container's dispatcher never hears the command.
        //
        // The Octane container runs migrations as a startup health gate. Allow that one invocation to use Laravel's
        // untouched MigrateCommand so a failure can be isolated from AppSync; normal artisan migrate invocations keep
        // the post-migration sync. Set APPGO_SKIP_SYNCING_MIGRATE=true only for the startup migrate process.
        if (! filter_var(env('APPGO_SKIP_SYNCING_MIGRATE', false), FILTER_VALIDATE_BOOLEAN)) {
            $this->app->extend(
                \Illuminate\Database\Console\Migrations\MigrateCommand::class,
                fn ($migrate, $app) => new \App\Console\Commands\SyncingMigrateCommand(
                    $app['migrator'],
                    $app[\Illuminate\Contracts\Events\Dispatcher::class]
                )
            );
        }

        // the Octane event dispatcher replaces the framework's in bootstrap/app.php, before any provider can hold the first one

        $this->defineCarbonMacros();
    }

    public function boot(): void
    {
        // the week is Sunday to Saturday everywhere (#1314): the one place that says so
        \App\Support\FixedWeek::install();

        // A paid room gift's frame on the Agora layer: the module publishes it
        // through the UTD stream engine; the base mirrors the same committed
        // send onto the room's Agora channel (see AgoraGiftFrame).
        \Illuminate\Support\Facades\Event::listen(
            'Modules\\Gifts\\Events\\GiftSent',
            [\App\Support\Agora\AgoraGiftFrame::class, 'onGiftSent']
        );

        // Gift diamonds with no agencies feature installed: bridge the
        // gifts' diamonds.credit_gift to the wallet's user diamonds, or a
        // paid gift credits the receiver nothing (see GiftDiamondBridge).
        \App\Support\GiftDiamondBridge::register();

        // The charisma badge switch's declared default ('1'), planted when
        // the row is missing: the installer that plants declared defaults
        // never runs on this host, so charisma-levels answered 403 and no
        // charisma badge could load (see CharismaBadgeDefault).
        \App\Support\CharismaBadgeDefault::plant();

        // Gifts the owner sent as files, planted once into the catalog with
        // their files shipped in the image (panel uploads die with the
        // container disk; see OwnerGiftCatalog).
        \App\Support\OwnerGiftCatalog::plant();

        // The seven preset themes as rows, classic active when none is:
        // the presets only made a theme from the panel, so none showed
        // (see PresetThemes).
        \App\Support\PresetThemes::plant();

        // The charge ladder's add-on (levels_charge) is not installed, so
        // its panel tab, app tab and user-levels section were all missing
        // (see LevelsChargeBridge).
        \App\Support\LevelsChargeBridge::register();

        // Uploads survive a redeploy: the public/admin/image/video disks
        // write to the database (the container disk is replaced on every
        // deploy), served back at /storage/... (see DurableUploads).
        // Every upload disk is database-backed, including disks a feature
        // merges in as local (rooms) and a default pointed at an unconfigured
        // cloud disk: the container disk dies on sleep/redeploy, so anything
        // written there vanished from the app and the panel.
        foreach ((array) config('filesystems.disks', []) as $diskName => $diskConfig) {
            $driver = (string) ($diskConfig['driver'] ?? '');
            if ($driver === 'local' || ($driver === 's3' && empty($diskConfig['bucket']))) {
                config([
                    "filesystems.disks.{$diskName}.driver" => 'durable',
                    "filesystems.disks.{$diskName}.prefix" => $diskName === 'rooms' ? 'rooms' : (string) ($diskConfig['prefix'] ?? ''),
                    "filesystems.disks.{$diskName}.url" => rtrim((string) config('app.url'), '/') . '/storage',
                ]);
            }
        }
        if (in_array((string) config('filesystems.default'), ['local', 's3'], true)) {
            config(['filesystems.default' => 'durable']);
        }

        \Illuminate\Support\Facades\Storage::extend('durable', function ($app, array $config) {
            // FilesystemAdapter::url() needs the disk's url base; without it
            // it throws and every room card (cover url) 500s the rooms list.
            if (empty($config['url'])) {
                $config['url'] = rtrim((string) config('app.url'), '/') . '/storage';
            }
            $adapter = new \App\Support\DatabaseFilesystemAdapter((string) ($config['prefix'] ?? ''));

            return new \App\Support\DurableFilesystemAdapter(
                new \League\Flysystem\Filesystem($adapter, $config),
                $adapter,
                $config
            );
        });

        // Create Agency + the Agencies panel section while the
        // application_forms add-on is not installed (see
        // AgencyApplicationBridge): the form-list route answered 404 and
        // the panel section was never planted.
        \App\Support\AgencyApplicationBridge::plantPanelMenu();

        // A feature's words come with the feature: the JSON texts (Modules/<X>/Resources/lang/<code>.json) of every enabled module are a
        // source of __() beside resources/lang, so a base installed alone carries none of them and installing a feature brings its own.
        foreach (\Nwidart\Modules\Facades\Module::allEnabled() as $module) {
            $dir = $module->getPath() . '/Resources/lang';
            if (glob($dir . '/*.json')) {
                $this->app['translator']->addJsonPath($dir);
            }
        }

        // the panel's cached fragments (sidebar) move on a write to the tables they are built from, whoever makes it
        \App\Admin\Support\PanelFragmentCache::listen();

        // Every sign-in to the panel guard stamps its session with the password it was opened under (see PanelSessionBinding).
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Auth\Events\Login::class, [\App\Support\PanelSessionBinding::class, 'onLogin']);

        // A panel sign-out forgets the push token of the browser that signs out, so its notifications stop at once.
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Auth\Events\Logout::class, [\App\Listeners\ForgetBrowserPushTokenOnLogout::class, 'handle']);

        // The gender is a column of the user (0 female, 1 male, null not chosen); the features that need it ask the user payload for it.
        \App\Support\UserPayload::register('gender', 'base', fn ($user) => ($gender = $user?->getAttributes()['gender'] ?? null) !== null ? (int) $gender : null);

        // the gender field of the panel's user forms, (the modal on a user's page draws the same form)
        \App\Admin\Support\PanelSlots::register(\App\Admin\Support\UserFormFields::PLACE, 'gender', 'base', [
            'apply' => function (\Encore\Admin\Form $form, string $screen): void {
                // two choices side by side (the kit's radio); a user with no gender has none ticked: the column is read raw, because User::getGenderAttribute answers 1 (male) for a null
                // (0 == null would tick "female")
                $form->radio('gender', __('gender'))->options([0 => __('female'), 1 => __('male')])
                    ->customFormat(fn () => ($raw = $form->model()?->getAttributes()['gender'] ?? null) === null ? '' : (string) $raw)->rules('nullable|in:0,1');
            },
            'screens' => ['users', 'shared-users', 'portal-users', 'agency-users'],
            'section' => 'details',
            'order' => 15,
        ]);

        // Fold the per-row copies of the same row-action handler into one before the layout prints them.
        \Illuminate\Support\Facades\View::composer('admin::partials.script', function ($view) {
            $view->with('script', \App\Admin\Support\RowActionScripts::collapse($view->getData()['script'] ?? []));
        });

        // The row-action modals (one per row) and other Admin::html() pieces carry template indentation.
        \Illuminate\Support\Facades\View::composer('admin::partials.html', function ($view) {
            $html = $view->getData()['html'] ?? [];
            $view->with('html', array_map(
                fn ($item) => is_string($item) ? \App\Admin\Support\HtmlWhitespace::squeeze($item) : $item,
                $html instanceof \Illuminate\Support\Collection ? $html->all() : (array) $html
            ));
        });

        // the relations a feature adds to a base model answer "nothing" while the feature is not installed
        $this->app->booted(fn () => \App\Support\NullRelations\NullRelations::register());
        // Detect N+1 queries: log violations instead of throwing exceptions
        \Illuminate\Database\Eloquent\Model::preventLazyLoading(!$this->app->isProduction());

        // In non-production, log lazy loading violations instead of crashing
        if (!$this->app->isProduction()) {
            \Illuminate\Database\Eloquent\Model::handleLazyLoadingViolationUsing(function ($model, $relation) {
                \Illuminate\Support\Facades\Log::warning("N+1 Query Detected: Lazy loading [{$relation}] on model [" . get_class($model) . "]");
            });
        }

        // Override admin.pjax middleware for Swoole/Octane compatibility
        $this->overridePjaxMiddleware();

        // Fallback chain. Registered unconditionally: the callback is lazy, so
        // it is safe before the database exists.
        $this->setupLocaleFallbackChain();

        // The admin package's permission middleware, taught the one route-level rule the platform panel's route groups carry: refuse the
        // roles that work from their own portal only (PortalRoles deny_admin). The alias is resolved per request, so the swap holds for
        // every group that names 'admin.permission'.
        $this->app['router']->aliasMiddleware('admin.permission', \App\Http\Middleware\PanelPermission::class);

        // Enforce the central RBAC guard on EVERY admin route in one place. Module
        // route files (the features') register admin
        // routes under the laravel-admin 'admin' middleware group; appending the
        // guard to that group covers them all, so view-only/owner/escalation
        // enforcement can't be dodged via an un-listed module group. Deferred to
        // booted() so the package's 'admin' group is already registered.
        $this->app->booted(function () {
            $this->app['router']->pushMiddlewareToGroup('admin', \App\Http\Middleware\AdminRbacGuard::class);
        });


        // dashboardAdminConfig() was removed (security).
        //
        // It read request()->segment(1) HERE, during provider boot, and on
        // a scoped panel swapped config('admin.route') to the
        // panel's own route block and called Admin::routes().
        //
        // Two defects in one:
        //   1. That config block carries no 'admin.rbac' and no 'portal.type'
        //      (AdminRbacGuard is pushed onto the 'admin' middleware GROUP just
        //      above, and that block lists middleware individually, so the guard
        //      never applied) -- 38 vendor routes, including full CRUD on
        //      auth/roles, auth/permissions and auth/users plus DELETE on
        //      auth/logs, answered to any signed-in scoped account.
        //      Two already-guarded routes (_handle_action_, auth/setting) were
        //      registered later and so SHADOWED their guarded versions.
        //   2. The config mutation was never restored. AppServiceProvider boots
        //      at config/app.php:215, RouteServiceProvider at :219 -- so every
        //      route file loaded afterwards read the poisoned prefix/namespace:
        //      ~30 platform admin routes (feature transfer routes, feature gateways,
        //      feature settings, item routes) moved from /admin to
        //      a tenant panel's prefix, and 195 /preview routes lost EnforceResourcePermission.
        //
        // Dormant under Octane only by accident: ApplicationFactory injects
        // SetRequestForConsole before RegisterProviders, so at boot request() is
        // built from APP_URL and segment(1) is null. Under php-fpm, Kernel::
        // sendRequestThroughRouter() binds the REAL request BEFORE bootstrap(),
        // so the whole tree registered -- i.e. the bug shipped live to any buyer
        // not running Octane. Proven by diffing the route table under both
        // bootstraps: 3472 routes vs 3508 for a GET of a scoped panel's auth/roles boot.
        //
        // Nothing legitimate depended on it: under Octane these routes have never once been registered.
        // The guarded equivalents already exist in the portal's own routes
        // (_handle_action_ and auth/setting, both with portal.type + admin.rbac).
        // Guarded by DynamicRouteRegistrationTest.
        $this->registerModelObservers();

        // Cold-boot safety: on a fresh database (before migrations run) the
        // settings/languages/item tables don't exist yet, so these DB-backed
        // setup calls throw during artisan bootstrap (migrate, package:discover)
        // and make a clean install impossible. Guard them behind the settings
        // table so the app can bootstrap far enough to migrate, then behaves
        // normally once the schema exists.
        //
        // Hermetic build: the probe itself opens a DB connection, which is
        // refused during an isolated image build (docker build has no MySQL).
        // Catch that so `composer dump-autoload`/package:discover/view:cache can
        // boot the app with no services up. At runtime the stack is always
        // present, so this resolves to the normal hasTable() result.
        //
        // Through SchemaProbe so the answer is asked of INFORMATION_SCHEMA once
        // per process rather than once per boot: under Octane a boot is once per
        // worker, but under php-fpm/artisan a boot IS a request, and
        // Schema::hasTable() reads the whole 403-table catalog (7.6 ms).
        $settingsTableReady = false;
        try {
            $settingsTableReady = SchemaProbe::hasTable('settings');
        } catch (\Throwable $e) {
            $settingsTableReady = false;
        }
        if ($settingsTableReady) {
            $this->setupAppSettings();
            $this->setupS3StorageCredentials();
            $this->setupLanguages();
        }
        if (!Str::hasMacro('unescape')) {
            Str::macro('unescape', function ($value) {
                return htmlspecialchars_decode($value, ENT_QUOTES);
            });
        }
        // base:boundaries@1: a scheduled command that counts a UTC day
        // (App\Support\Boundaries) runs on the UTC day, whatever timezone
        // the panel runs in.
        if (!\Illuminate\Console\Scheduling\Event::hasMacro('atUtcDay')) {
            \Illuminate\Console\Scheduling\Event::macro('atUtcDay', function () {
                return $this->timezone('UTC');
            });
        }
    }

    protected function defineCarbonMacros(): void
    {
        Carbon::macro('startAndEndOfMonthUTC', function ($year, $month, $timezone = 'UTC') {
            $firstDay = Carbon::create($year, $month, 1, 0, 0, 0, $timezone);

            return [
                $firstDay->copy()->setTimezone('UTC'),
                $firstDay->copy()->endOfMonth()->setTimezone('UTC'),
            ];
        });
    }

    protected function setupAppSettings(): void
    {

        // app_title_{code}, resolved through the shared chain. Only _ar and _en
        // exist today, so other languages land on the default/English title —
        // and a panel-added app_title_tr starts working with no code change.
        //
        // The closure yields '' and not null for a code with no row: this runs
        // during boot, on every request, and rememberForever() cannot store a
        // null, so a language whose app_title row does not exist paid an
        // uncacheable SELECT on every request forever. Measured over 5 boots
        // with locale=tr: 5 settings SELECTs before, 0 after. '' is safe here
        // by LocalizedText's own contract — fromReader() advances the chain on
        // `$value !== null && $value !== ''`, so an empty string already meant
        // exactly what null meant, and the fallback to the default/English
        // title is unchanged.
        $appName = LocalizedText::fromReader(function (string $code) {
            return Cache::rememberForever("settings.app_title_{$code}", function () use ($code) {
                try {
                    return Setting::where('key', "app_title_{$code}")->value('value') ?? '';
                } catch (\Throwable $e) {
                    if (! \App\Support\Database\MissingTable::matches($e, 'settings')) {
                        throw $e;
                    }

                    return '';
                }
            });
        }) ?? (string) config('app.name', 'App Go');

        config(['app.name' => $appName]);

        Cache::put('app_title', $appName, now()->addHours(24));
    }

    /**
     * Fill in AWS credentials for any disk left on the s3 driver.
     *
     * Media disks are local, so this is a no-op on every current deployment:
     * the only driver=s3 disk is the standalone `s3` one, which already
     * carries its own creds. It stays because a disk pointed at s3 by hand
     * would otherwise reach the Flysystem adapter with no key/secret/region,
     * and the failure looks like a storage outage rather than a config gap.
     *
     * Only fills MISSING keys (never overwrites an explicit per-disk value), so a
     * disk that already defines its own bucket/region keeps it.
     */
    protected function setupS3StorageCredentials(): void
    {
        $source = (array) config('filesystems.disks.s3', []);

        $shared = [
            'key'                     => $source['key'] ?? null,
            'secret'                  => $source['secret'] ?? null,
            'region'                  => $source['region'] ?? null,
            'bucket'                  => $source['bucket'] ?? null,
            'url'                     => $source['url'] ?? null,
            'endpoint'                => $source['endpoint'] ?? null,
            'use_path_style_endpoint' => $source['use_path_style_endpoint'] ?? null,
        ];

        foreach ((array) config('filesystems.disks', []) as $name => $diskConfig) {
            if (($diskConfig['driver'] ?? null) !== 's3') {
                continue;
            }

            foreach ($shared as $key => $value) {
                if ($value === null || $value === '') {
                    continue;
                }
                if (!array_key_exists($key, $diskConfig) || $diskConfig[$key] === null || $diskConfig[$key] === '') {
                    config(["filesystems.disks.{$name}.{$key}" => $value]);
                }
            }
        }
    }

    /**
     * Mirror-only. No application code reads
     * config('admin.extensions.multi-language.languages') any longer - the
     * panel switcher, the four /locale endpoints and the five login views all
     * ask App\Models\Language, so enabling a language takes effect on the next
     * request rather than on the next Octane worker boot (which is what this
     * key is: a snapshot taken once per worker). It stays populated so the
     * vendor extension's own shadowed controller cannot fault on a null.
     */
    protected function setupLanguages(): void
    {
        try {
            $languages = Language::getEnabledLanguages();
        } catch (\Throwable $e) {
            if (! \App\Support\Database\MissingTable::matches($e, 'languages')) {
                throw $e;
            }

            $languages = [];
        }

        Config::set('admin.extensions.multi-language.languages', $languages);
        Config::set('admin.logo', Cache::get('app_title', 'Default Title'));
    }

    /**
     * request language -> panel default language -> English -> legacy fallback.
     *
     * Laravel only ever tries [locale, config('app.fallback_locale')]. That put
     * Arabic one step behind every language, so a key missing from tr/hi/ur was
     * served in Arabic even when a perfectly good English string existed.
     * determineLocalesUsing() lets us insert the two links that matter:
     *
     *  - the panel default, so the owner controls the fallback from the panel
     *    instead of from config/app.php (which is not editable at runtime);
     *  - English, the language every key in this codebase is authored in.
     *
     * config('app.fallback_locale') is kept as the final link on purpose: some
     * keys still exist only in ar/, and a raw "api_responses.validation_error"
     * on screen is worse than a wrong-language string. Once the ar/ vs en/ group
     * parity gap is closed, that last link can be dropped.
     */
    protected function setupLocaleFallbackChain(): void
    {
        $apply = function ($translator): void {
            if (!method_exists($translator, 'determineLocalesUsing')) {
                return;
            }

            $translator->determineLocalesUsing(function (array $locales) {
                return array_values(array_unique(array_filter([
                    $locales[0] ?? null,
                    Language::defaultCode(),
                    'en',
                    $locales[1] ?? null,
                ])));
            });
        };

        // The translator is often already resolved by the time providers boot,
        // in which case resolving() never fires — cover both cases.
        $this->app->resolving('translator', $apply);

        if ($this->app->resolved('translator')) {
            $apply($this->app->make('translator'));
        }
    }

    protected function registerModelObservers(): void
    {
        User::observe(UserObserver::class);
        // a panel account's delete records what the BD holds (both models of admin_users: the REST form deletes through Encore's)
        \App\Models\Admin::observe(\App\Observers\PanelAccountObserver::class);
        \Encore\Admin\Auth\Database\Administrator::observe(\App\Observers\PanelAccountObserver::class);
        Setting::observe(SettingObserver::class);
        \App\Models\Config::observe(ConfigObserver::class);
        PersonalAccessToken::observe(PersonalAccessTokenObserver::class);
    }

    /**
     * Override admin.pjax middleware to avoid exit() which breaks Swoole/Octane.
     * Override admin.log so operation logs never persist plaintext passwords
     * or third-party secrets (OperationLogMasker).
     */
    protected function overridePjaxMiddleware(): void
    {
        $router = $this->app['router'];
        $router->aliasMiddleware('admin.pjax', \App\Admin\Middleware\PjaxOverride::class);
        $router->aliasMiddleware('admin.log', \App\Admin\Middleware\LogOperationOverride::class);
    }
}
