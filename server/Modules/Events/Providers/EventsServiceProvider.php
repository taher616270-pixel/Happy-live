<?php

namespace Modules\Events\Providers;

use App\Admin\Support\HandleActionRegistry;
use Modules\Banners\Contracts\BannerMarketplace;
use Modules\Events\Ports\EventMedalCatalogue;
use Modules\Events\Ports\EventRewardReports;
use Modules\Events\Ports\EventSpotlight;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;
use Modules\Events\Entities\GeneralRole;
use Modules\Events\Services\EventMedalCatalogueService;
use Modules\Events\Services\EventRewardReportsService;
use Modules\Events\Services\EventSpotlightService;

/**
 * The events feature: the tables every kind of event shares (the weekly stars' and their prizes), the event rules and reports screens,
 * and the three ports the base asks. Each kind of event is an add-on (weekly_star, pk_event, charge_king, event_weekly_cp)
 * that registers itself with the feature's registries (Modules\Events\Support\*) from its own provider.
 */
class EventsServiceProvider extends ServiceProvider
{
    protected string $moduleName = 'Events';

    protected string $moduleNameLower = 'events';

    /**
     * Boot the application events.
     */
    public function boot(): void
    {
        self::registerFeatureRegistrations();
        self::registerFeatureCalls();
        \App\Support\BannerEventTargets::announce('event', 'events', 'banner_target_event', [\App\Support\BannerEventTargets::CAROUSEL, \App\Support\BannerEventTargets::SPLASH], \App\Support\BannerEventTargets::OWN_URL);
        // K2: the banner's linked rule is this feature's (the base's HomeCarousel no longer names GeneralRole)
        \App\Support\ModelExtensions::relation('banner', 'generalRole', fn ($m) => $m->hasOne(GeneralRole::class, 'type', 'event_type'));
        HandleActionRegistry::register('events', [
            'actions' => [
                \Modules\Events\Http\Actions\EventReportAction::class => ['models' => null, 'permissions' => ['return-switch-event_report']],
            ],
            'deletePermissions' => [
                \Modules\Events\Entities\GeneralRole::class => 'general-roles',
                \Modules\Events\Entities\Reward::class => 'weekly_star_rewards',
                \Modules\Events\Entities\WeeklyStar::class => [
                    'weekly-star' => ['type' => ['in' => ['weekly_star']]],    // WeeklyEventNController::grid()
                    'weekly-cp' => ['type' => ['in' => ['weekly_cp']]],        // WeeklyCpController::grid()
                ],
                \Modules\Events\Entities\WinnerReward::class => 'event_report',
            ],
        ]);
        // the app's events tab is open while this feature is installed (its api lists the cards the add-ons registered)
        \App\Support\HomeTabs::open('events');
        if (! $this->app->routesAreCached()) {
            \Illuminate\Support\Facades\Route::prefix('api')->middleware('api')->group(module_path($this->moduleName, 'Routes/api.php'));
        }
        $this->registerTranslations();
        $this->registerConfig();
        $this->registerViews();
        $this->loadMigrationsFrom(module_path($this->moduleName, 'Database/Migrations'));
    }

    /** What the other features ask of the events feature through FeatureCalls (see FEATURE.md). */
    public static function registerFeatureCalls(): void
    {
        // the previous winner on an event's banner card: [avatar, avatar of the second CP member, name, name of the second]
        // the gifts ask, once per response, which of the page's gifts an event that is on counts (see EventGiftBadges)
        \App\Support\FeatureCalls::register('gift_badges.events', 'events', fn (array $giftIds, ?int $userId): array => \Modules\Events\Support\EventGiftBadges::forGifts($giftIds, $userId));
        \App\Support\FeatureCalls::register('event_spotlight.previous_winner_card', 'events', fn (string $eventType): array => app(EventSpotlightService::class)->previousWinnerCard($eventType));
        // the text of an event's rules in the viewer's language ('' when there is none): the host levels page shows its own
        \App\Support\FeatureCalls::register('events.rule_text', 'events', function (string $type, string $locale) {
            $rule = \Modules\Events\Entities\GeneralRole::where('type', $type)->first();

            return $rule != null ? $rule->{'desc_' . $locale} : '';
        });
    }

    /**
     * Register translations.
     */
    public function registerTranslations(): void
    {
        $langPath = resource_path('lang/modules/' . $this->moduleNameLower);

        if (is_dir($langPath)) {
            $this->loadTranslationsFrom($langPath, $this->moduleNameLower);
            $this->loadJsonTranslationsFrom($langPath);
        } else {
            $this->loadTranslationsFrom(module_path($this->moduleName, 'Resources/lang'), $this->moduleNameLower);
            $this->loadJsonTranslationsFrom(module_path($this->moduleName, 'Resources/lang'));
        }
    }

    /**
     * Register config.
     */
    protected function registerConfig(): void
    {
        $this->publishes([module_path($this->moduleName, 'Config/config.php') => config_path($this->moduleNameLower . '.php')], 'config');
        $this->mergeConfigFrom(module_path($this->moduleName, 'Config/config.php'), $this->moduleNameLower);
    }

    /**
     * Register views.
     */
    public function registerViews(): void
    {
        $viewPath = resource_path('views/modules/' . $this->moduleNameLower);
        $sourcePath = module_path($this->moduleName, 'Resources/views');

        $this->publishes([$sourcePath => $viewPath], ['views', $this->moduleNameLower . '-module-views']);

        $this->loadViewsFrom(array_merge($this->getPublishableViewPaths(), [$sourcePath]), $this->moduleNameLower);

        $componentNamespace =
            str_replace('/', '\\', config('modules.namespace') . '\\' . $this->moduleName . '\\' . config('modules.paths.generator.component-class.path'));
        Blade::componentNamespace($componentNamespace, $this->moduleNameLower);
    }

    private function getPublishableViewPaths(): array
    {
        $paths = [];
        foreach (config('view.paths') as $path) {
            if (is_dir($path . '/modules/' . $this->moduleNameLower)) {
                $paths[] = $path . '/modules/' . $this->moduleNameLower;
            }
        }

        return $paths;
    }

    /**
     * Register the service provider.
     */
    public function register(): void
    {
        $this->commands([\Modules\Events\Console\AlignSundayWeek::class]);
        $this->app->bind(EventRewardReports::class, EventRewardReportsService::class);
        $this->app->bind(EventSpotlight::class, EventSpotlightService::class);
        $this->app->bind(EventMedalCatalogue::class, EventMedalCatalogueService::class);
        $this->app->bind(\Modules\Events\Ports\EventBadgePrizes::class, \Modules\Events\Services\EventBadgePrizesService::class);
        \App\Support\FeatureCalls::registerObject('event_reports', 'events', fn () => app(EventRewardReports::class), ['userCoinReport']);
        \App\Support\FeatureCalls::registerObject('event_spotlight', 'events', fn () => app(EventSpotlight::class), ['previousWinnerCard']);
        \App\Support\FeatureCalls::registerObject('event_medals', 'events', fn () => app(EventMedalCatalogue::class), ['levels']);
        \App\Support\FeatureCalls::registerObject('event_badges', 'events', fn () => app(\Modules\Events\Ports\EventBadgePrizes::class), ['current']);
        // the events' questions about the gift catalogue, answered from the gifts catalogue port (Null without the gifts feature)
        $this->app->bind(\Modules\Events\Ports\GiftCatalogue::class, fn () => new \Modules\Events\Support\GiftCatalogueForEvents());
    }

    /**
     * Get the services provided by the provider.
     */
    public function provides(): array
    {
        return [];
    }

    /** what the base needs to know about this feature by name (its switch, its routes, its card): told to the base, not held by it */
    public static function registerFeatureRegistrations(): void
    {
        \App\Support\FeatureRegistrations::aggregate('events', 'events', ['label' => 'Events Feature', 'icon' => 'fa-calendar', 'slugs' => ['weekly_star', 'pk_event', 'charge_king'], 'image' => 'images/app_features/events.svg']);
        \App\Support\FeatureRegistrations::writeGate('events', 'user-reward', ['reward', ['create', 'delete', 'edit'], ['admin']]);
    }
}
