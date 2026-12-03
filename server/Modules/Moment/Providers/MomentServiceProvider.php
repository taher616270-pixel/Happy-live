<?php

namespace Modules\Moment\Providers;

use Illuminate\Support\ServiceProvider;
use Modules\Moment\Services\MomentUserStats;

class MomentServiceProvider extends ServiceProvider
{
    /**
     * @var string $moduleName
     */
    protected $moduleName = 'Moment';

    /**
     * @var string $moduleNameLower
     */
    protected $moduleNameLower = 'moment';

    /**
     * Boot the application events.
     *
     * @return void
     */
    public function boot()
    {
        self::registerFeatureRegistrations();
        // a first screen of the app (Panel > Default App Screen Settings), offered while the feature's switch is on
        \App\Admin\Support\PanelSlots::register('default_screen.option', 'moment', 'moments', [
            'label' => 'Moment',
            // the slot of the app's bottom bar this screen sits in (the icons of the app appearance page)
            'nav_tab' => 4,
            'nav_label' => 'اللحظات / Moment (or World)',
            'order' => 40,
            'enabled' => fn () => (\App\Helpers\Common::getSettingValue('moment_status') ?? 1) == 1,
        ]);
        $this->registerTranslations();
        // the feature's own texts (Resources/lang/<code>.json) come with it, like the other features' (the panel menu, the answers of the API)
        $this->loadJsonTranslationsFrom(module_path($this->moduleName, 'Resources/lang'));
        // the score of a moment falls with its age: renewed every ten minutes (its points follow its views)
        $this->commands([\Modules\Moment\Console\RescoreMomentsCommand::class]);
        $this->callAfterResolving(\Illuminate\Console\Scheduling\Schedule::class, fn (\Illuminate\Console\Scheduling\Schedule $schedule) => $schedule
            ->command('moments:rescore')->everyTenMinutes()->withoutOverlapping(30)->runInBackground());
        self::registerHandleActions();
        self::registerUserRelations();
        // where a gift on a moment is booked in the ledger: the moment's id in gift_logs.moent_id
        \App\Support\FeatureCalls::register('gift_place.moment', 'moment', fn (): array => \Modules\Moment\Services\MomentGiftRecord::declaration());
        \App\Support\FeatureCalls::register('lucky_place.moment', 'moment', fn () => fn (int $id): bool => \Modules\Moment\Entities\Moment::query()->whereKey($id)->exists());
        \App\Support\FeatureCalls::register('moment.owner_views', 'moment', fn (int $userId): int => (int) \Illuminate\Support\Facades\DB::table('moment')->where('user_id', $userId)->sum('views_count'));
        \Modules\Moment\Services\MomentDiamondStatistics::register();
        $this->app['router']->aliasMiddleware('moment.allowed', \Modules\Moment\Http\Middleware\CheckAllowedMoment::class);
        $this->app['router']->aliasMiddleware('moment.gift_ban', \Modules\Moment\Http\Middleware\GiftSendBan::class);
        \Modules\Moment\Admin\UserMomentsTab::register();
        self::registerBaseAnswers();
        $this->registerConfig();
        $this->registerViews();
        $this->loadMigrationsFrom(module_path($this->moduleName, 'Database/Migrations'));
    }

    /** The panel's shared executors may delete a moment and its reports only because the feature lists them here. */
    public static function registerHandleActions(): void
    {
        \App\Admin\Support\HandleActionRegistry::register('moments', [
            'deletePermissions' => [
                \Modules\Moment\Entities\Moment::class => 'moment',
                \Modules\Moment\Entities\ReportMoment::class => 'report-moment',
            ],
        ]);
    }

    /**
     * What the base asks the moments, through FeatureCalls (the base names no moment class or table): the user's numbers for the
     * agency / target screens and the views of his moments for the total on his profile. Without this feature the base answers 0.
     */
    public static function registerBaseAnswers(): void
    {
        \App\Support\FeatureCalls::register(MomentUserStats::STATISTIC, 'moment', fn (int $userId, int $type, \DateTimeInterface $start, \DateTimeInterface $end): array => app(MomentUserStats::class)->statistic($userId, $type, $start, $end));
        \App\Support\UserPayload::share('total_views', 'moment', fn (int $userId): int => app(MomentUserStats::class)->views($userId));
    }

    /**
     * The moments side of the user: the relations User.php used to declare itself (its own moments() and
     * momentUserGift(), and MomentRelationshipTrait). Same names and keys, so with()/withCount() on a User are unchanged.
     */
    public static function registerUserRelations(): void
    {
        \App\Models\User::resolveRelationUsing('moments', fn (\App\Models\User $u) => $u->hasMany(\Modules\Moment\Entities\Moment::class, 'user_id'));
        \App\Models\User::resolveRelationUsing('moment_likes', fn (\App\Models\User $u) => $u->hasMany(\Modules\Moment\Entities\MomentLikes::class));
        \App\Models\User::resolveRelationUsing('moment_comments', fn (\App\Models\User $u) => $u->hasMany(\Modules\Moment\Entities\MomentCommint::class));
        \App\Models\User::resolveRelationUsing('momentUserGift', fn (\App\Models\User $u) => $u->hasMany(\Modules\Moment\Entities\MomentUserGift::class, 'user_id'));
        // the moment inside a gift-log row (the gifts' log tab draws its pictures); the log's class is the gifts' to name: without them there is no log and no relation
        $logs = \App\Support\FeatureCalls::call('gift_ledger.logs', null);
        if ($logs instanceof \Illuminate\Database\Eloquent\Builder) {
            $logs->getModel()::resolveRelationUsing('moment', fn ($l) => $l->belongsTo(\Modules\Moment\Entities\Moment::class, 'moent_id'));
        }
    }

    /**
     * Register the service provider.
     *
     * @return void
     */
    public function register()
    {
        $this->app->register(RouteServiceProvider::class);
    }

    /**
     * Register config.
     *
     * @return void
     */
    protected function registerConfig()
    {
        $this->publishes([
            module_path($this->moduleName, 'Config/config.php') => config_path($this->moduleNameLower . '.php'),
        ], 'config');
        $this->mergeConfigFrom(
            module_path($this->moduleName, 'Config/config.php'), $this->moduleNameLower
        );
    }

    /**
     * Register views.
     *
     * @return void
     */
    public function registerViews()
    {
        $viewPath = resource_path('views/modules/' . $this->moduleNameLower);

        $sourcePath = module_path($this->moduleName, 'Resources/views');

        $this->publishes([
            $sourcePath => $viewPath
        ], ['views', $this->moduleNameLower . '-module-views']);

        $this->loadViewsFrom(array_merge($this->getPublishableViewPaths(), [$sourcePath]), $this->moduleNameLower);
    }

    /**
     * Register translations.
     *
     * @return void
     */
    public function registerTranslations()
    {
        $langPath = resource_path('lang/modules/' . $this->moduleNameLower);

        if (is_dir($langPath)) {
            $this->loadTranslationsFrom($langPath, $this->moduleNameLower);
        } else {
            $this->loadTranslationsFrom(module_path($this->moduleName, 'Resources/lang'), $this->moduleNameLower);
        }
    }

    /**
     * Get the services provided by the provider.
     *
     * @return array
     */
    public function provides()
    {
        return [];
    }

    private function getPublishableViewPaths(): array
    {
        $paths = [];
        foreach (\Config::get('view.paths') as $path) {
            if (is_dir($path . '/modules/' . $this->moduleNameLower)) {
                $paths[] = $path . '/modules/' . $this->moduleNameLower;
            }
        }
        return $paths;
    }

    /** what the base needs to know about this feature by name (its switch, its routes, its card): told to the base, not held by it */
    public static function registerFeatureRegistrations(): void
    {
        \App\Support\FeatureRegistrations::guard('moments', 'moments', ['api/moment'], ['setting' => 'moment_status', 'app_feature' => 'moments']);
        \App\Support\FeatureRegistrations::settingSwitch('moments', 'moment_status', ['label' => 'Moments Feature', 'icon' => 'fa-camera', 'default' => true, 'image' => 'images/app_features/moment.svg'], 'moments');
        \App\Support\FeatureRegistrations::appSetting('moments', 'moment_status');
        \App\Support\BanRestrictions::register('moments', 'moments');
        // what a person types on a moment, for the word filter (owner 11-21: no forbidden word in the moments); `contacts` is the text of a moment
        \App\Admin\Support\PanelSlots::register('text.fields', 'moments', 'moments', ['routes' => [
            'POST api/moment' => ['contacts'],
            'POST api/moment/*/comment' => ['comment'],
        ]]);
        // the flag the app reads in the version check; on unless the row says otherwise
        \App\Support\VersionPayload::register('moment_status', 'moments', fn (): bool => (bool) (\App\Services\SettingsService::getSettingValue('moment_status') ?? true));
        \App\Support\FeatureRegistrations::settingDefault('moments', 'moment_status', '1');
        \App\Support\FeatureRegistrations::writeGate('moments', 'report-moment', ['Moment', ['edit'], ['admin']]);
    }
}
