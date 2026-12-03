<?php

namespace Modules\Live\Providers;

use Modules\Live\Events\LiveStreamWebhookReceived;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\Live\Listeners\BroadcastOnAirListener;

/**
 * Live video broadcast, on its own table (`f_live__streams`): nothing of it is a row of the rooms. The feature answers the gifts sent to a stream and what the team PK asks,
  * listens to the engine (the broadcast is on air / off air) and mounts its API routes.
 */
class LiveServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // a gift can be sent to a running stream: the live feature answers for its own ids and leaves every other id to the binding it wraps
        $this->app->extend(\Modules\VoiceRooms\Gifts\Support\GiftRooms::class, fn (\Modules\VoiceRooms\Gifts\Support\GiftRooms $rooms) => new \Modules\Live\Services\LiveGiftRooms($rooms));
        $this->mergeConfigFrom(module_path('Live', 'Config/stream.php'), 'live.stream');
        \App\Support\SettingsGuard::register('live_engine', new \App\Support\SecretSettingsRule(array_map([\Modules\Live\Services\LiveStreamSettings::class, 'settingKey'], \Modules\Live\Services\LiveStreamSettings::SECRETS)));
    }

    public function boot(): void
    {
        self::registerFeatureRegistrations();
        // five reports a minute per person, counted apart from every other throttle of the feature
        \Illuminate\Support\Facades\RateLimiter::for('live-report', fn (\Illuminate\Http\Request $request) => \Illuminate\Cache\RateLimiting\Limit::perMinute(5)->by('live-report:' . ($request->user()?->id ?? $request->ip())));
        // the stream a user hosts (a base screen that asks 'ownerLiveStream' gets an empty answer without this feature: NullRelations)
        \App\Models\User::resolveRelationUsing('ownerLiveStream', fn (\App\Models\User $u) => $u->hasOne(\Modules\Live\Models\LiveStream::class, 'owner_id', 'id'));
        // the running stream a user owns ({id, uid} or null), and which of some stream ids are running (id => owner id): what the live team PK asks
        \App\Support\FeatureCalls::register('live.stream_of', 'live', function (int $userId): ?array {
            $stream = \Modules\Live\Models\LiveStream::query()->where('owner_id', $userId)->where('is_live', true)->first(['id', 'owner_id']);

            return $stream ? ['id' => (int) $stream->id, 'uid' => (int) $stream->owner_id] : null;
        });
        \App\Support\FeatureCalls::register('live.streams', 'live', fn (array $ids): array => \Modules\Live\Models\LiveStream::query()->whereIn('id', $ids)->where('is_live', true)->pluck('owner_id', 'id')->map(fn ($uid) => (int) $uid)->all());
        // one custom command to the engine room of a stream (the add-on tells the people in a stream about its task)
        \App\Support\FeatureCalls::register('live.send_command', 'live', fn (int $streamId, int $ownerId, string $json) => \Modules\RoomData\Support\RoomData::sendToStream('SendCustomCommand', $streamId, $ownerId, $json));
        \Modules\Live\Support\StreamBans::register();
        // a ban takes the user out of the streams he watches and closes the one he hosts (the broadcast's own hooks: the rooms' never reach a stream)
        \Modules\Live\Support\StreamBanEnforcement::register();
        // the account's lift last: the rooms' hook of the same event clears every engine ban of the identity, so what the broadcast puts back must come after it
        $this->app->booted(fn () => \Modules\Live\Support\StreamBanEnforcement::registerAccountLift());
        // the broadcast's own receiver of identity attributes (its engine project, its own send switch, off by default)
        \App\Support\IdentityAttributes::sink('live', new \Modules\Live\Services\LiveIdentitySink());
        self::registerDashboardRow();
        self::registerDashboardRoomStats();
        // where a banner strip may be shown in this feature (the banners feature draws it and keeps the banners of the place)
        \App\Support\StripPlaces::announce('live_list', 'live', 'live::feature.banner_place_live_list');
        \App\Admin\Support\PanelSlots::register('text.fields', 'live', 'live', ['routes' => ['api/live/streams' => ['title', 'intro'], 'api/live/streams/*' => ['title', 'intro']]]);
        $this->loadMigrationsFrom(module_path('Live', 'Database/Migrations'));
        $this->loadTranslationsFrom(module_path('Live', 'Resources/lang'), 'live');
        $this->loadJsonTranslationsFrom(module_path('Live', 'Resources/lang'));
        $this->loadViewsFrom(module_path('Live', 'Resources/views'), 'live');

        \App\Support\MaintenanceExcept::add('api/live-utd-stream-webhook');

        // the broadcast's own settings tab (the engine credentials) on the Third Party settings page
        \App\Admin\Support\PanelSlots::register('settings.third_party', 'live_engine', 'live', ['label' => 'Live Broadcast Settings', 'icon' => 'fa-video', 'view' => 'live::settings.utd_stream']);
        // a first screen of the app (Panel > Default App Screen Settings) - a section of the Home tab, offered while the feature's switch is on
        \App\Admin\Support\PanelSlots::register('default_screen.option', 'live', 'live', [
            'label' => 'Live Broadcast',
            // the slot of the app's bottom bar this screen sits in (the icons of the app appearance page)
            'nav_tab' => 1,
            'nav_label' => 'الرئيسية / Home',
            'home' => true,
            'order' => 20,
            'enabled' => fn () => (\App\Helpers\Common::getSettingValue('live_status') ?? 1) == 1,
        ]);

        if (! $this->app->routesAreCached()) {
            Route::prefix('api')
                ->middleware('api')
                ->group(module_path('Live', 'Routes/api.php'));
        }

        Event::listen(LiveStreamWebhookReceived::class, BroadcastOnAirListener::class);
        Event::listen(\Modules\VoiceRooms\Events\UtdStreamWebhookReceived::class, \Modules\Live\Listeners\BroadcastOnAirFromRoomsWebhook::class);

        if ($this->app->runningInConsole()) {
            $this->commands([\Modules\Live\Console\CopyLiveStreams::class]);
        }
    }

    /** the broadcasts count in the rooms' distribution card of the dashboards (the voice rooms draw the card; this feature adds its own row, after Audio Rooms) */
    public static function registerDashboardRow(): void
    {
        \App\Admin\Support\PanelSlots::register('dashboard.distribution_row', 'live_rooms', 'live', [
            'label' => 'Live Rooms',
            'order' => 25,
            'value' => fn (\App\Admin\Support\DashboardCardScope $scope): int => \Modules\Live\Support\PanelStreams::ownedWithin(\Modules\Live\Support\PanelStreams::query(), $scope)->count(),
        ]);
    }

    /** the broadcast's figures in the rooms' stats card of the dashboards (the voice rooms draw the card; the keys are the fields of its answer): the streams with viewers now, on air and off air; each tile opens the live-rooms list with the filter that shows exactly these streams (`Modules\Live\Support\PanelStreams` is the one query of both) */
    public static function registerDashboardRoomStats(): void
    {
        $streams = fn (\App\Admin\Support\DashboardCardScope $scope) => \Modules\Live\Support\PanelStreams::ownedWithin(\Modules\Live\Support\PanelStreams::query(), $scope);

        \App\Admin\Support\PanelSlots::register('dashboard.room_stat', 'live', 'live', [
            'order' => 20,
            'label' => 'Live Rooms (With viewers)',
            'icon' => 'fa-solid fa-microphone',
            'href' => 'live-rooms?online=1',
            'value' => fn (\App\Admin\Support\DashboardCardScope $scope): int => \Modules\Live\Support\PanelStreams::withViewers($streams($scope))->count(),
        ]);
        \App\Admin\Support\PanelSlots::register('dashboard.room_stat', 'active', 'live', [
            'order' => 30,
            'label' => 'Live Stream (On air)',
            'icon' => 'fa-solid fa-microphone',
            'href' => 'live-rooms?is_live=1',
            'value' => fn (\App\Admin\Support\DashboardCardScope $scope): int => \Modules\Live\Support\PanelStreams::onAir($streams($scope))->count(),
        ]);
        \App\Admin\Support\PanelSlots::register('dashboard.room_stat', 'inactive', 'live', [
            'order' => 40,
            'label' => 'Live Stream (Off air)',
            'icon' => 'fa-solid fa-microphone-slash',
            'href' => 'live-rooms?is_live=0',
            'value' => fn (\App\Admin\Support\DashboardCardScope $scope): int => \Modules\Live\Support\PanelStreams::offAir($streams($scope))->count(),
        ]);
    }

    /** what the base needs to know about this feature by name (its switch, its routes, its card): told to the base, not held by it */
    public static function registerFeatureRegistrations(): void
    {
        \App\Support\FeatureRegistrations::settingSwitch('live', 'live_status', ['label' => 'Live Feature', 'icon' => 'fa-video-camera', 'default' => true, 'image' => 'images/app_features/live.svg']);
        \App\Support\FeatureRegistrations::appSetting('live', 'live_status');
        \App\Support\FeatureRegistrations::settingDefault('live', 'live_status', '1');
        // the flag the app reads in the version check
        \App\Support\VersionPayload::register('live_status', 'live', fn (): bool => (bool) (\App\Services\SettingsService::getSettingValue('live_status') ?? true));
    }
}
