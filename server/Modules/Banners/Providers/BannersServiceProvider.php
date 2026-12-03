<?php

namespace Modules\Banners\Providers;

use App\Admin\Support\HandleActionRegistry;
use Modules\Banners\Contracts\BannerMarketplace;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\Banners\Entities\Banner;
use Modules\Banners\Entities\BannerRequest;
use Modules\Banners\Entities\HomeCarousel;
use Modules\Banners\Entities\HomeCarouselDisplay;
use Modules\Banners\Entities\UserBannerShow;
use Modules\Banners\Services\BannerMarketplaceService;

/**
 * Banners and splash, as a feature: the opening banner, the in-app placements, and the placement requests the countries file.
 * The routes are mounted exactly like routes/api.php is (prefix api, the api group); the panel routes are the feature.json screens (panel_screens).
 */
class BannersServiceProvider extends ServiceProvider
{
    /** @var array<string, class-string> */
    private const LEGACY_NAMES = [
        'App\Models\Banner' => Banner::class,
        'App\Models\UserBannerShow' => UserBannerShow::class,
        'App\Models\HomeCarousel' => HomeCarousel::class,
        'App\Models\HomeCarouselDisplay' => HomeCarouselDisplay::class,
        'Modules\Country\Entities\CountryBannerRequest' => BannerRequest::class,
    ];

    public function register(): void
    {
        // a caller that books banner placements (the country portal) asks the banners feature through this port; a base without the
        // feature binds the Null one and the caller answers 404 as if its screen did not exist
        $this->app->bind(BannerMarketplace::class, BannerMarketplaceService::class);

        // the models lived in App\Models: serialized copies of them are still in the cache (the 120 s home_carousels payload), in queued
        // payloads and in the model_type column of the notification rows (a morphTo resolves the stored class name). The old names
        // keep answering for as long as those exist.
        foreach (self::LEGACY_NAMES as $old => $new) {
            if (! class_exists($old, false)) {
                class_alias($new, $old);
            }
        }
    }

    public function boot(): void
    {
        // a gate of a page this feature retired: the permission seeder deletes its row and grants
        \App\Support\FeatureRegistrations::retiredPermissions('banners', ['edit-superadmin-banners']);
        \App\Jobs\OptimizeMediaJob::registerContext('banner', 1920, 80);
        $this->app->booted(fn () => \App\Support\ModelExtensions::apply('banner', \Modules\Banners\Entities\HomeCarousel::class));
        // the requests screen belongs to this feature: an old notification outlives a removed feature, and then it links nowhere
        \App\Admin\Support\AdminNotificationLinks::register('banner_show', 'banners', fn (array $data): string => \Illuminate\Support\Facades\Route::has('admin.country-banner-requests.index')
            ? route('admin.country-banner-requests.index', ['itemNotification' => $data['item_id'] ?? null])
            : '#');
        // the requests screen is drawn only where the countries are installed: the requests are the ones a country manager files
        \App\Admin\Support\PanelSlots::register('menu.row_gate', 'country-banner-requests', 'banners', ['visible' => fn (): bool => \Modules\Banners\Services\BannerLinks::countriesAvailable()]);
        // the user's switch for the banner announcements (user_settings.show_announcement)
        \App\Support\EffectSwitches::register('show_announcement', 'banners_splash');
        \App\Support\UserSettingColumns::enable('banners_splash');
        // the banners' image field: stored under the banners folder, in the panel's form builder
        \App\Admin\Support\PanelSlots::register('media.dir', 'banners', 'banners', ['dir' => 'banners']);
        // the sidebar row of the country portal that leads to the banner screen this feature declares (country-home-carousel): the portal's own feature does not name it. No anchor: it goes after the rows of lower order, and the rewards row of the portal anchors on this one's title
        \App\Admin\Support\PanelSlots::register('portal.menu', 'country/banners_splash', 'banners_splash', ['portal' => 'country', 'order' => 5, 'item' => ['uri' => '#', 'icon' => '📢', 'title' => 'Banners & Splash', 'permission' => null, 'children' => [['uri' => '/home-carousel', 'icon' => '🎠', 'title' => 'HomeCarousel', 'permission' => 'banner']]]]);
        \Encore\Admin\Form::extend('imagePath', \Modules\Banners\Admin\Fields\ImagePath::class);
        // the banner and carousel destinations the app opens in a webview (appgo:smoke-webviews probes them)
        \App\Support\SmokeProbes::register('banners', fn (): array => array_merge(
            \Illuminate\Support\Facades\DB::table('banners')->where('is_active', true)->whereNotNull('redirect_url')->pluck('redirect_url')->all(),
            \Illuminate\Support\Facades\DB::table('home_carousels')->where('enable', 1)->whereNotNull('url')->pluck('url')->all(),
        ));
        // what the panel's shared executors may run for this feature (were lines of HandleActionPolicy::DELETE_PERMISSIONS
        // and of the regions_countries registration)
        HandleActionRegistry::register('banners_splash', [
            'deletePermissions' => [
                Banner::class => 'splash',
                HomeCarousel::class => 'banner',
                BannerRequest::class => 'country-banners',
            ],
        ]);

        $this->loadViewsFrom(module_path('Banners', 'Resources/views'), 'banners');

        // the migrations of the banner tables sit in the module (moved from database/migrations with the same names,
        // so every database's Ran rows still hold); a switched-off module loads none of them
        $this->loadMigrationsFrom(module_path('Banners', 'Database/Migrations'));

        if (! $this->app->routesAreCached()) {
            Route::prefix('api')
                ->middleware('api')
                ->group(module_path('Banners', 'Routes/api.php'));
        }
    }
}
