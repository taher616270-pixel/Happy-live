<?php

namespace Modules\VoiceRooms\Providers;

use Modules\VoiceRooms\Admin\Actions\BanRoomAction;
use Modules\VoiceRooms\Admin\Actions\DeleteBansRoom;
use App\Admin\Support\HandleActionRegistry;
use Modules\VoiceRooms\Helpers\RoomHelper;
use Modules\VoiceRooms\Entities\BanRoom;
use Modules\VoiceRooms\Entities\Room;
use Modules\VoiceRooms\Entities\RoomCategory;
use Modules\RoomTarget\Entities\RoomTarget;
use Modules\VoiceRooms\Observers\RoomObserver;
use Modules\VoiceRooms\Repositories\Room\RoomRepo;
use Modules\VoiceRooms\Repositories\RoomRepoInterface;
use Illuminate\Support\ServiceProvider;
use Modules\VoiceRooms\Support\MovedClasses;

/**
 * The voice rooms' own side of the platform: what the room code needs wired, and what its panel screens may run through the
 * panel's shared executors, is declared here and not in the base. The add-ons (Music, Emoji, Room Boom)
 * register their own entries from their own providers under the same 'rooms' slug.
 */
class VoiceRoomsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // the in-room frame dispatch every room feature calls (dispatchRoomFrame)
        require_once module_path('VoiceRooms', 'Support/helpers.php');
        // the classes of the rooms and their add-ons moved out of app/: a queued job, a stored class name or an old caller that still says the
        // old name gets the same class (loaded only when asked for)
        MovedClasses::register();
        // a container key is a string: a class that type-hints the old name of a moved interface (the special message) must still
        // get the binding of the new one
        foreach (MovedClasses::map() as $oldName => $newName) {
            if (str_ends_with($newName, 'Interface')) {
                $this->app->alias($newName, $oldName);
            }
        }
        $this->app->bind(RoomRepoInterface::class, RoomRepo::class);
        // the charisma is a setting of the rooms: its Redis connection and the middleware of its levels routes (none while the old add-on module answers)
        \Modules\VoiceRooms\Charisma\CharismaRegistrar::register($this->app);
        // the box in a room and the PK of the live stream: none until the lucky-box / live-PK add-ons bind the real ones (bindIf: the add-on wins whatever the boot order)
        $this->app->bindIf(\Modules\VoiceRooms\Contracts\RoomBoxPresence::class, \Modules\VoiceRooms\Support\NullPorts\NullRoomBoxPresence::class);
        $this->app->bindIf(\Modules\VoiceRooms\Contracts\StreamPkBattles::class, \Modules\VoiceRooms\Support\NullPorts\NullStreamPkBattles::class);
        // the owner backgrounds of a room: none until the room-backgrounds add-on binds the real source (bindIf: the add-on wins whatever the boot order)
        $this->app->bindIf(\Modules\VoiceRooms\Contracts\RoomBackgroundSource::class, \Modules\VoiceRooms\Services\NullRoomBackgroundSource::class);
        // the seat a room wears: none until the feature that sells seats binds the real source (bindIf: it wins whatever the boot order)
        $this->app->bindIf(\Modules\VoiceRooms\Contracts\RoomSeatSource::class, \Modules\VoiceRooms\Services\NullRoomSeatSource::class);
        // who sits on which seat: from the real-time kit, the rooms' column only when the engine cannot answer (the room-PK add-on asks this port)
        $this->app->bind(\Modules\VoiceRooms\Contracts\RoomSeats::class, \Modules\VoiceRooms\Services\KitRoomSeats::class);
        // the same seats for a feature that answers about a room from outside it: who is seated (name, picture, seat) and who is inside
        $this->app->bind(\Modules\VoiceRooms\Ports\RoomSeats::class, \Modules\VoiceRooms\Services\RoomSeatsAnswer::class);
        // the PK running in a room: none until the room-PK add-on binds the real one
        $this->app->bindIf(\Modules\VoiceRooms\Contracts\RoomPks::class, \Modules\VoiceRooms\Services\NullRoomPks::class);
        // the engine's secrets are the rooms': a blank write never wipes them and a generic settings writer never writes them
        \App\Support\SettingsGuard::register('voice_rooms_engine', new \Modules\VoiceRooms\Services\EngineSettingsRule());
        // the real-time engine's client: the rooms' own (their settings), bound over the base's Null
        $this->app->bind(\Modules\VoiceRooms\Contracts\StreamEngine::class, \Modules\VoiceRooms\Services\UtdStreamEngine::class);
        // the engine's webhook is answered during maintenance (the engine retries and a refused event is lost)
        \App\Support\MaintenanceExcept::add('api/utd-stream-webhook');
        // the engine's webhook signature check
        $this->app['router']->aliasMiddleware('verify.utdstream.webhook', \Modules\VoiceRooms\Http\Middleware\VerifyUtdStreamWebhook::class);
        // the worker of the pipe the stream command drains: none until the room-PK add-on binds the real one
        $this->app->bindIf(\Modules\VoiceRooms\Contracts\RoomStreamJobs::class, \Modules\VoiceRooms\Services\NullRoomStreamJobs::class);
        // bind, not bindIf: wins over the base's Null whatever the boot order
        $this->app->bind(\Modules\VoiceRooms\Support\Rooms\RoomPresence::class, \Modules\VoiceRooms\Services\EloquentRoomPresence::class);
        $this->app->bind(\Modules\VoiceRooms\Support\Rooms\RoomDirectory::class, \Modules\VoiceRooms\Services\EloquentRoomDirectory::class);
        $this->app->bind(\Modules\VoiceRooms\Support\Rooms\RoomStage::class, \Modules\VoiceRooms\Services\EloquentRoomStage::class);
        // what the gifts feature asks of a room it sends a gift in
        $this->app->bind(\Modules\VoiceRooms\Gifts\Support\GiftRooms::class, \Modules\VoiceRooms\Services\EloquentGiftRooms::class);
        $this->app->bind(\Modules\VoiceRooms\Contracts\HostingHours::class, \Modules\VoiceRooms\Services\EloquentHostingHours::class);
        // the mic hours, offered by name to the features that read them (the agencies' salaries): none installed, none answered
        \App\Support\FeatureCalls::registerObject('mic_hours', 'rooms', fn () => $this->app->make(\Modules\VoiceRooms\Contracts\HostingHours::class), ['hoursToday', 'hoursBetween', 'hoursInMonth', 'hoursOnDate', 'daysWithHoursUpTo', 'windowTotals', 'hoursTotal', 'daysOnDate', 'hoursOnDateInWindow', 'daysInMonthForUsers', 'hoursInMonthForUsers', 'dailyHours', 'hoursByUserWindows', 'qualifiedDaysInMonth']);
        $this->app->bind(\Modules\VoiceRooms\Support\Rooms\RoomsForChat::class, \Modules\VoiceRooms\Services\EloquentRoomsForChat::class);
        $this->app->bind('RoomHelper', fn ($app) => $app->make(RoomHelper::class));
        // the lucky box is installed: a room is a place a box can be thrown into (the box page itself needs none of this)
        if (\Nwidart\Modules\Facades\Module::has('LuckyBox') && \Nwidart\Modules\Facades\Module::isEnabled('LuckyBox')) {
            $this->app->bind(\Modules\VoiceRooms\Contracts\RoomBoxPresence::class, \Modules\VoiceRooms\Services\EloquentRoomBoxPresence::class);
        }
    }

    public function boot(): void
    {
        // the rooms' engine receives the identity of a person (their picture, name, level, badges) when the base is told it changed
        \App\Support\IdentityAttributes::sink('voice_rooms', $this->app->make(\Modules\VoiceRooms\Services\RoomIdentitySink::class));
        // the banners strip on top of the rooms list: the banners feature offers this place in its panel and serves it; a country manager's banner is shown here
        // the same owner announcing again (this provider booting twice in one process) replaces the entry quietly
        \App\Support\StripPlaces::announce('rooms_list', 'voice_rooms', 'Rooms list', country: true);
        // the price of a paid room is taken under the feature's own ledger type (wallet 1.14: slots.wallet_charge_types)
        \App\Admin\Support\PanelSlots::register('wallet.charge_reason', 'create-room', 'voice_rooms', ['type' => 'create_room', 'title' => 'wallet_reason_create_room', 'sub_type' => 'rooms', 'item_name' => 'rooms']);
        // the room level rewards are the rooms' (the levels dropped them that day): a room reaching a level pays its owner the
        // rewards of the room interval that covers it, once; the coins under the rooms' own credit type (slots.wallet_credit_types)
        \App\Admin\Support\PanelSlots::register('wallet.credit_reason', \Modules\VoiceRooms\Jobs\PayRoomLevelRewards::COIN_REASON, 'voice_rooms', ['type' => 'room_level', 'title' => 'wallet_reason_room_level', 'sub_type' => 'rooms', 'item_name' => 'rooms']);
        // the form of a room level reward opens the prize pickers (a store item, a VIP level, a medal): their owners offer them to the screens registered here
        \App\Admin\Support\PanelSlots::register('reward.screen', 'room-level-rewards', 'voice_rooms', []);
        // a room sent into a chat: the push and the lists say "Room" and its name, never the wire; a build without the chat never reads it
        \App\Admin\Support\PanelSlots::register('chat.message_types', 'room', 'voice_rooms', ['rules' => [], 'share' => ['prefix' => 'share_room:', 'end' => 'Room', 'label' => 'Room']]);
        \Illuminate\Support\Facades\Event::listen('rooms.level_up', [\Modules\VoiceRooms\Listeners\PayRoomLevelReward::class, 'handle']);
        if (\Nwidart\Modules\Facades\Module::has('LuckyBox') && \Nwidart\Modules\Facades\Module::isEnabled('LuckyBox')) {
            \Modules\VoiceRooms\Services\RoomBoxVenues::register();
            \Modules\VoiceRooms\Entities\Room::resolveRelationUsing('boxUse', fn (\Illuminate\Database\Eloquent\Model $room) => $room->hasMany(\Modules\LuckyBox\Entities\BoxUse::class, 'venue_id'));
            \Modules\VoiceRooms\Admin\RoomProfileTabs::register(
                'boxes',
                'lucky_box',
                'Boxes',
                fn (\Illuminate\Database\Eloquent\Model $room, \Illuminate\Http\Request $request) => app(\Modules\VoiceRooms\Services\RoomBoxesTab::class)->render($room, $request),
                null,
                40,
                'fas fa-box-open'
            );
        }
        // the room password is never written to the request log
        \App\Support\SensitiveKeys::register('voice_rooms', ['roompass']);
        // maintenance URLs only a platform administrator may call, and the rooms grid keeps its row selector
        \App\Admin\Support\PanelSlots::register('ops.super_only', 'update-rooms', 'voice_rooms', ['path' => 'update-rooms']);
        \App\Admin\Support\PanelSlots::register('ops.super_only', 'update-rooms-microphone', 'voice_rooms', ['path' => 'update-rooms-microphone']);
        \App\Admin\Support\PanelSlots::register('grid.row_selector', 'rooms', 'voice_rooms', ['path' => 'rooms']);
        $this->loadTranslationsFrom(module_path('VoiceRooms', 'Resources/lang'), 'voicerooms');
        self::registerVipPrivileges();
        // the default background is cached for the room lists: the admin changing it (or removing it) drops the cache
        foreach (['saved', 'deleted'] as $event) {
            \App\Models\Config::{$event}(function ($config) {
                if ((string) $config->name === \Modules\VoiceRooms\Support\DefaultRoomBackground::CONFIG_NAME) {
                    \Modules\VoiceRooms\Support\DefaultRoomBackground::forget();
                }
            });
        }
        // the room tab of the app is open while the rooms feature is installed
        \App\Support\HomeTabs::open('room', true);
        // the rooms of each country in the app's country list
        // what a user does in a room that a counting feature (the daily tasks) may count; the room's own picture counts as an image (scope row)
        \App\Events\Users\UserActivity::registerKind('enter_room', 'Enter Room', 'voice_rooms');
        \App\Events\Users\UserActivity::registerKind('up_mic', 'Up mic', 'voice_rooms');
        \App\Events\Users\UserActivity::registerKind('images', 'images', 'voice_rooms');
        // a mic session is raised with its seconds and a session key: a task of it is counted in minutes (the daily tasks read this)
        \App\Support\FeatureCalls::register('daily_tasks.timed.up_mic', 'voice_rooms', fn () => true);
        // the rooms keys of the V1 user card: the room card (his room unless he hides it, an empty object otherwise), where he is now and the id of that room
        \App\Support\UserPayload::extend('user_v1', 'voice_rooms', fn (\App\Models\User $u, $resource): array => [
            'room' => ($u->room && ! \App\Support\UserPayload::value($resource, 'hide_room', $u, false)) ? new \Modules\VoiceRooms\Http\Resources\Api\V1\UserDataRoomResource($u->room) : (object) [],
            'now_room' => \Modules\VoiceRooms\Support\NowRoomCard::forUserResource($u),
            'current_room_id' => \Modules\VoiceRooms\Support\NowRoomCard::currentRoomId($u),
        ]);
        // the rooms card of the user statistics screen
        \App\Admin\Support\PanelSlots::register(\App\Admin\Support\UserStatisticParts::CARD, 'rooms', 'voice_rooms', ['label' => 'Rooms', 'icon' => 'fa-microphone', 'tone' => 'warning', 'order' => 60, 'value' => fn (\App\Models\User $u): int => (int) $u->rooms()->count()]);
        \Modules\VoiceRooms\Support\UserLiveSurface::register();
        \Modules\VoiceRooms\Support\RoomEffects::register();
        // is_mic: whether the user is on a mic right now (RoomUsers sets it on the model while it answers a room); the user cards and the me answer carry it only then
        \App\Support\UserPayload::extend('user_v1', 'voice_rooms_mic', fn (\App\Models\User $u): array => in_array($u->is_mic, ['0', '1']) ? ['is_mic' => $u->is_mic] : []);
        \App\Support\UserPayload::extend('user_v2', 'voice_rooms_mic', fn (\App\Models\User $u): array => (@$u->is_mic == '0' || @$u->is_mic == '1') ? ['is_mic' => $u->is_mic] : []);
        \App\Support\UserPayload::extend('my_data', 'voice_rooms_mic', fn (\App\Models\User $u): array => isset($u->is_mic) ? ['is_mic' => $u->is_mic] : []);
        // the tabs of the room profile screen (room_profile.blade.php) that no other feature may take
        \Modules\VoiceRooms\Admin\RoomProfileTabs::reserve(['admins', 'gifts', 'visitors']);
        // the feature's panel routes that are not registry screens (closures, legacy aliases), moved out of the base route files
        $this->loadRoutesFrom(module_path('VoiceRooms', 'Routes/admin.php'));

        self::registerFeatureRegistrations();
        $this->loadMigrationsFrom(module_path('VoiceRooms', 'Database/Migrations'));
        $this->mergeConfigFrom(module_path('VoiceRooms', 'Config/stream.php'), 'voice_rooms.stream');
        // the shared room-list cache switch (config('rooms.shared_cache_enabled'))
        $this->mergeConfigFrom(module_path('VoiceRooms', 'Config/rooms.php'), 'rooms');
        // the room-frames queue connection (the base config/queue.php names no feature)
        $this->mergeConfigFrom(module_path('VoiceRooms', 'Config/queue.php'), 'queue.connections');
        // the rooms' own storage disk (the base config/filesystems.php names no feature)
        $this->mergeConfigFrom(module_path('VoiceRooms', 'Config/filesystems.php'), 'filesystems.disks');
        $this->loadViewsFrom(module_path('VoiceRooms', 'Resources/views'), 'voice_rooms');
        // the rooms' own panel words (the ban form's help lines): JSON files keyed by the English sentence
        $this->loadJsonTranslationsFrom(module_path('VoiceRooms', 'Resources/lang'));
        // the user report in a room: ten a minute per person, counted apart from every other rooms route
        \Illuminate\Support\Facades\RateLimiter::for('voice-rooms-report', fn (\Illuminate\Http\Request $request) => \Illuminate\Cache\RateLimiting\Limit::perMinute(10)->by('voice-rooms-report:' . ($request->user()?->getAuthIdentifier() ?? $request->ip())));
        Room::observe(RoomObserver::class);
        // users.now_room_uid is the rooms' column (0 = in no room, read as null)
        \App\Support\UserExtensions::cast('now_room_uid', \Modules\VoiceRooms\Support\NowRoomUidCast::class, 'rooms');
        // the relations the add-ons put on a room (the live team PK's taskStream / taskStreamRoom / lastPkSession) land here once every provider has booted
        $this->app->booted(fn () => \App\Support\ModelExtensions::apply('room', Room::class));
        if (! $this->app->routesAreCached()) {
            \Illuminate\Support\Facades\Route::prefix('api')
                ->middleware('api')
                ->group(module_path('VoiceRooms', 'Routes/api.php'));
        }
        \Modules\VoiceRooms\Support\UserRoomRelations::register();
        self::registerHandleActions();
        // the charisma (a setting of the rooms): its routes, its listener, its panel card and its app-check flag
        \Modules\VoiceRooms\Charisma\CharismaRegistrar::boot($this->app);
        // the paid special message (a part of the rooms): its route, its price and its word-filter field
        \Modules\VoiceRooms\SpecialMessage\SpecialMessageRegistrar::boot($this->app);
        self::registerFeatureCalls();
        self::registerGiftRelations();
        \Modules\VoiceRooms\Gifts\RoomGifts::register();
        $this->app->booted(\Closure::fromCallable([\Modules\VoiceRooms\Gifts\RoomGifts::class, 'afterBoot']));
        // the rooms figure and board of a country the administrative positions show: only where that feature is on the server (its registry is a static class, not a container binding)
        self::registerAreaSources(class_exists(\Modules\AdminPositions\Support\Area\AreaBoards::class));
        self::registerUserInfoSections();
        self::registerUserPayload();
        self::registerDashboardCards();
        self::registerHostingRelations();
        // the rooms' own clock: only a server that runs the voice rooms schedules it (the base's Kernel names none of it)
        $this->callAfterResolving(\Illuminate\Console\Scheduling\Schedule::class, fn (\Illuminate\Console\Scheduling\Schedule $schedule) => self::registerSchedule($schedule));
        // the cold-start check's room parts: the mode catalogue (name, card image, per-mode mic images; active_mode is derived from it) and the paid room-background upload ("X coins / Y days"; enabled false hides the "+" tile)
        // the engine's public side for the app (the app id and the engine host; never a key or a secret): the flat keys the older apps read,
        // and the same two under `voice_rooms`
        $engine = static fn (): array => [
            'utd_stream_app_id' => (string) (\Modules\VoiceRooms\Services\StreamSettings::get('app_id') ?? ''),
            // the kits add the /api/v1 suffix themselves; empty when the url was left at its default
            'utd_stream_host' => rtrim((string) preg_replace('#/api/v1/?$#', '', (string) (\Modules\VoiceRooms\Services\StreamSettings::get('base_url') ?? '')), '/'),
        ];
        foreach (['utd_stream_app_id', 'utd_stream_host'] as $flat) {
            \App\Support\VersionPayload::register($flat, 'voice_rooms', fn (): string => $engine()[$flat]);
        }
        \App\Support\VersionPayload::register('voice_rooms', 'voice_rooms', $engine);
        // Both keys come from ONE catalogue read (each mode's switch is a cache lookup, so asking twice would double them on the hottest endpoint the app has):
        // room_modes adds the per-mode name and card image, active_mode keeps its exact old shape (the ids older builds parse).
        $catalogue = function (array $ctx = []): array {
            $request = $ctx['request'] ?? null;
            if ($request === null) {
                return \Modules\VoiceRooms\Services\RoomModeService::catalogue();
            }

            return $request->attributes->get('room_modes_catalogue') ?? tap(\Modules\VoiceRooms\Services\RoomModeService::catalogue(), fn (array $c) => $request->attributes->set('room_modes_catalogue', $c));
        };
        \App\Support\VersionPayload::register('room_modes', 'rooms', $catalogue);
        \App\Support\VersionPayload::register('active_mode', 'rooms', fn (array $ctx = []): array => array_values(array_column(array_filter($catalogue($ctx), fn (array $m) => $m['enabled']), 'id')));
        $this->commands([
            \Modules\VoiceRooms\Console\BackfillRoomLetterAvatars::class, \Modules\VoiceRooms\Console\OptimizeRoomImage::class, \Modules\VoiceRooms\Console\HappyNewYearCommand::class,
            \Modules\VoiceRooms\Console\Commands\BackfillRoomAdministrators::class,
            \Modules\VoiceRooms\Console\Commands\BackfillRoomBlacklist::class,
            \Modules\VoiceRooms\Console\Commands\CleanupExpiredRoomBans::class,
            \Modules\VoiceRooms\Console\Commands\EndStaleMicTimers::class,
            \Modules\VoiceRooms\Console\Commands\HandlingRoomStreamRequests::class,
            \Modules\VoiceRooms\Console\Commands\ProbeSeatMirror::class,
            \Modules\VoiceRooms\Console\Commands\ReconcileRoomRank::class,
            \Modules\VoiceRooms\Console\Commands\ResetTodayTopRoomRank::class,
            \Modules\VoiceRooms\Console\Commands\SyncRoomOccupancy::class,
            \Modules\VoiceRooms\Console\Commands\UpdateRoomBanCommand::class,
            \Modules\VoiceRooms\Console\Commands\UpdateRoomUserNowCron::class,
        ]);
        \App\Support\Scope\ScopedModels::register('room', ['model' => Room::class, 'column' => 'country_id', 'via' => 'owner', 'notFound' => 'Room not found'], 'rooms');
    }

    /** the mic hours of a user (`live_times`, keyed by uid, never user_id): the relations the panel grids and the agencies ask of a user */
    /**
     * The four VIP privileges that live in the rooms, as `switch` kinds of the panel slot `vip.privileges` (the VIP lists what the installed
     * features register; with it off nothing here is ever read): 9 kick protection and 15 ban protection (asked before a kick, a ban or a
     * block), 16 hidden room (kept off the lists, the search and the user card), 17 anonymous entry (kept off the room's people list;
     * the app reads the `anonymous` flag of the user card). Each is asked with `vip.privilege_has` in {@see \Modules\VoiceRooms\Support\VipRoomPrivileges}.
     */
    public static function registerVipPrivileges(): void
    {
        foreach ([
            9 => ['kick_protection', []],
            15 => ['ban_protection', ['payload' => 'anti_ban', 'card_flag' => 'has_anti_ban']],
            16 => ['hidden_room', ['payload' => 'hide_room', 'card_flag' => 'room_hidden']],
            17 => ['anonymous_entry', ['payload' => 'anonymous_entry', 'card_flag' => 'anonymous']],
        ] as $kind => [$key, $extra]) {
            \App\Admin\Support\PanelSlots::register('vip.privileges', (string) $kind, 'voice_rooms', [
                'mode' => 'switch',
                'name' => "voicerooms::vip.{$key}",
                'description' => "voicerooms::vip.{$key}_page",
            ] + $extra);
        }
    }

    public static function registerHostingRelations(): void
    {
        foreach (['liveTime', 'UserliveTime', 'liveTimes'] as $name) {
            \App\Models\User::resolveRelationUsing($name, fn (\App\Models\User $u) => $u->hasMany(\Modules\VoiceRooms\Entities\LiveTime::class, 'uid'));
        }
    }

    public static function registerSchedule(\Illuminate\Console\Scheduling\Schedule $schedule): void
    {
        $schedule->command('app:reset-top-room-rank')
            ->dailyAt('00:00')
            ->withoutOverlapping()
            ->appendOutputTo(storage_path('logs/app-reset-top-room-rank.log'))
            ->runInBackground();

        $schedule->command('update-room-ban')
            ->everyFiveMinutes()
            ->appendOutputTo(storage_path('logs/update-room-ban'))
            ->runInBackground();

        // Read-only drift measurement, and a no-op unless UTD_STREAM_SEAT_PROBE is on. Deliberately NOT on the webhook path:
        // the webhook owes the engine a 200 on every event, and a probe living inside that handler is one throw away from dead-lettering events.
        $schedule->command('rooms:probe-seat-mirror')
            ->everyFiveMinutes()
            ->withoutOverlapping(10)
            ->appendOutputTo(storage_path('logs/rooms-probe-seat-mirror.log'))
            ->runInBackground();

        // Room Rank of every room of the month written from the gift ledger, in one grouped read: puts right what a crash between a commit and
        // its event, or a flushed cache, left out
        $schedule->command('voice_rooms:room-rank-reconcile')
            ->hourlyAt(7)
            ->withoutOverlapping(30)
            ->appendOutputTo(storage_path('logs/rooms-room-rank-reconcile.log'))
            ->runInBackground();

        // the first minute of the month: the new month's counters (a new cache key) are all written, rooms with no gift as zero, before the first list request
        $schedule->command('voice_rooms:room-rank-reconcile')
            ->monthlyOn(1, '00:01')
            ->withoutOverlapping(30)
            ->appendOutputTo(storage_path('logs/rooms-room-rank-reconcile.log'))
            ->runInBackground();

        $schedule->command('rooms:sync-occupancy')
            ->everyThirtySeconds()
            // 2-minute mutex expiry: the default (24h) let ONE hung run (UTD Stream ListRooms stall) block every later run;
            // stale "live" rooms then accumulated for hours.
            ->withoutOverlapping(2)
            ->appendOutputTo(storage_path('logs/rooms-sync-occupancy.log'))
            ->runInBackground();

        // Mark expired room bans as inactive every hour
        $schedule->job(new \Modules\VoiceRooms\Jobs\ExpireRoomBans)
            ->hourly()
            ->withoutOverlapping()
            ->name('expire-room-bans')
            ->appendOutputTo(storage_path('logs/expire-room-bans.log'));

        // an install of the old charisma add-on is refused, but it leaves the levels page recorded as its own and the panel hides it: taken back here
        $schedule->call([\Modules\VoiceRooms\Charisma\CharismaPanelRecords::class, 'takeBack'])
            ->hourly()
            ->name('rooms-charisma-panel-records')
            ->withoutOverlapping();
    }

    /** the dashboards that draw the rooms' statistics: the platform admin's and the scoped ones (a country, a region) */
    public const STATISTICS_PORTALS = ['admin', 'country', 'region'];

    /** the rooms cards of the dashboards (admin, region, country): none without the voice rooms, so their URLs answer 404 */
    public static function registerDashboardCards(): void
    {
        // the busiest mic hour of today beside the base's numbers of the dashboards' stats answer
        \App\Admin\Support\PanelSlots::register('dashboard.stat', 'peakHour', 'voice_rooms', ['value' => fn (\Closure $narrowUsers) => \Modules\VoiceRooms\Services\RoomDashboardCards::peakHourLabel($narrowUsers)]);
        \App\Admin\Support\PanelSlots::register('dashboard.tab', 'rooms', 'voice_rooms', ['label' => 'Rooms', 'icon' => 'fa-home', 'view' => 'voice_rooms::dashboard.rooms_tab', 'order' => 20, 'portals' => self::STATISTICS_PORTALS]);
        // a first screen of the app (Panel > Default App Screen Settings) - a section of the Home tab, offered while the feature's switch is on
        \App\Admin\Support\PanelSlots::register('default_screen.option', 'audio_room', 'voice_rooms', [
            'label' => 'Party (Audio Rooms)',
            // the slot of the app's bottom bar this screen sits in (the icons of the app appearance page)
            'nav_tab' => 1,
            'nav_label' => 'حفلة / Party',
            'home' => true,
            'order' => 10,
            'enabled' => fn () => (\App\Helpers\Common::getSettingValue('audio_room') ?? 1) == 1,
        ]);
        foreach ([
            'roomsActivity' => ['statistics/rooms-activity', 'roomsActivity', 120],
            'distributionRooms' => ['statistics/distribution-rooms', 'distributionRooms', 120],
            'roomStats' => ['statistics/room-stats', 'roomStats', 60],
            'topRoomGifts' => ['statistics/top-room-gifts', 'topRoomGifts', 120],
            'averageActiveRooms' => ['statistics/active-rooms', 'averageActiveRooms', 120],
            'peakHours' => ['statistics/peak-hours', 'peakHours', 60],
            'topUsersData' => ['statistics/top-users-data', 'topUsersData', 120],
            'topUsersVisits' => ['statistics/top-users-visits', 'topUsersVisits', 120],
        ] as $action => [$uri, $method, $ttl]) {
            \App\Admin\Support\PanelSlots::register('dashboard.card', $action, 'voice_rooms', array_filter([
                'uri' => $uri,
                'handler' => fn (\Illuminate\Http\Request $request, \App\Admin\Support\DashboardCardScope $scope) => \Modules\VoiceRooms\Services\RoomDashboardCards::$method($request, $scope),
                'permission' => 'browse-dashboard',
                // the figures are the rooms' counts: a country and a region see theirs (the scope narrows them); the gifted rooms add up gift prices (money): the platform admin's only
                'portals' => $action === 'topRoomGifts' ? ['admin'] : self::STATISTICS_PORTALS,
                'ttl' => $ttl,
                'view' => ['peakHours' => 'voice_rooms::dashboard.peak_hours_card', 'topUsersData' => 'voice_rooms::dashboard.live_hours_chart', 'topUsersVisits' => 'voice_rooms::dashboard.top_users_visits_chart'][$action] ?? null,
            ], fn ($v) => $v !== null));
        }
    }

    /** what the API user resources show of the voice rooms (MyData, V2 UserResource) */
    public static function registerUserPayload(): void
    {
        // the status of the owner's latest PK while it is still running (MyDataResource 'room.is_pk')
        // the rooms found by the app's search, next to the users (the base's search answers the users only)
        \App\Support\UserPayload::extend('search_sources', 'rooms', fn ($user, $resource, array $ctx): array => ['rooms' => ($ctx['version'] ?? 2) === 1
            ? app(\Modules\VoiceRooms\Support\Rooms\RoomDirectory::class)->searchRooms((int) $ctx['user_id'], (string) $ctx['keywords'])
            : app(\Modules\VoiceRooms\Support\Rooms\RoomDirectory::class)->searchRoomsV2((int) $ctx['user_id'], (string) $ctx['keywords'], (array) $ctx['blocked'])]);

        \App\Support\UserPayload::register('owner_room_pk', 'rooms', function (\App\Models\User $u): mixed {
            $ownerRoom = $u->ownerAudioRoom;
            return is_null($ownerRoom?->id) ? 0 : app(\Modules\VoiceRooms\Contracts\RoomPks::class)->runningStatus((int) $ownerRoom->id);
        });

        // the voice rooms' part of the me answer: the room the user owns (has_room, room) and pass_status while it has a password
        \App\Support\UserPayload::extend('my_data', 'rooms', function (\App\Models\User $u, $resource): array {
            // the store answers the default room background (its catalogue); a base without the store has none
            \Modules\VoiceRooms\Support\DefaultRoomBackground::apply();
            $ownerRoom = $u->ownerAudioRoom;
            $uid = @$u->uid;
            $part = [
                'has_room' => (bool) $ownerRoom,
                'room' => [
                    "id" => @$ownerRoom->id ?? 0,
                    "owner_uid" => $uid,
                    "room_name" => @$ownerRoom->room_name ?? '',
                    "room_cover" => @$ownerRoom->room_cover ?? '',
                    "room_background" => @$ownerRoom->final_room_image ?? '',
                    "mode" => @$ownerRoom->mode ?? 0,
                    'giftPrice' => @$ownerRoom->session_string ?? "0",
                    // the status of the owner's latest PK while it is still running
                    "is_pk" => \App\Support\UserPayload::value($resource, 'owner_room_pk', $u, 0),
                    "show_pk" => @$ownerRoom->is_show_pk ?? 0,
                    'password_status' => !(@$ownerRoom->room_pass == ""),
                    'type-number' => @$ownerRoom->room_type ?? 0,
                    'type' => @$ownerRoom->myType ?: new \stdClass(),
                ],
            ];
            $nowRoom = @$u->room;
            if ($nowRoom && $nowRoom->room_pass) {
                $part['pass_status'] = true;
            }

            return $part;
        });

        // where the user is right now (the profile screens, V1 and V2 user resources): `as` says which shape the asking resource wants
        \App\Support\UserPayload::register('now_room', 'rooms', fn (\App\Models\User $u, object $resource, array $ctx): mixed => match ($ctx['as'] ?? 'profile') {
            'v1' => \Modules\VoiceRooms\Support\NowRoomCard::forUserResource($u),
            'plain' => new \Modules\VoiceRooms\Http\Resources\Api\V1\NowRoomResource($u),
            default => \Modules\VoiceRooms\Support\NowRoomCard::forProfile($u),
        });
        \App\Support\UserPayload::register('current_room_id', 'rooms', fn (\App\Models\User $u): ?int => \Modules\VoiceRooms\Support\NowRoomCard::currentRoomId($u));

        // where the user is, in a found user's card (the v1 user search): the room he is in, whether it is his, and whether it has a password
        \App\Support\UserPayload::extend('user_search_v1', 'voice_rooms', fn (\App\Models\User $u): array => ['now_room' => [
            'is_in_room' => @$u->now_room_uid != 0,
            'uid' => @(integer) $u->now_room_uid,
            'is_mine' => @$u->id == $u->now_room_uid,
            'password_status' => (bool) $u->room?->room_pass,
        ]]);

        // does the user's own room (rooms.uid = him) carry a password: the reels' user card ('now_room.password_status')
        \App\Support\UserPayload::register('owner_room_locked', 'rooms', fn (\App\Models\User $u): bool => (bool) \Modules\VoiceRooms\Entities\Room::query()->where('uid', $u->id)->value('room_pass'));

        \App\Support\UserPayload::register('user_room_eager', 'rooms', fn (): array => ['myroom', ...\Modules\VoiceRooms\Support\RoomBackgroundRelations::viaRoom()]);
        // what other features ask of the rooms by key (they hold no room class and answer their own default when the rooms are not installed)
        \App\Support\UserPayload::register('open_room_owner_ids', 'rooms', fn (): array => app(\Modules\VoiceRooms\Support\Rooms\RoomDirectory::class)->openRoomOwnerIds());
        \App\Support\UserPayload::register('owners_rooms', 'rooms', fn (array $ownerIds, $resource, array $ctx): mixed => app(\Modules\VoiceRooms\Support\Rooms\RoomDirectory::class)->ownersRooms($ctx['request'], $ownerIds));
        \App\Support\UserPayload::register('room_pk_status', 'rooms', fn (int $roomId): int => app(\Modules\VoiceRooms\Support\Rooms\RoomDirectory::class)->activePkStatus($roomId));
        \App\Support\UserPayload::register('room_share_card', 'rooms', fn (int $roomId): ?array => app(\Modules\VoiceRooms\Support\Rooms\RoomDirectory::class)->shareCard($roomId));
        \App\Support\UserPayload::register('chat_room_header', 'rooms', fn (?int $nowRoomUid): array => app(\Modules\VoiceRooms\Support\Rooms\RoomsForChat::class)->headerRoom($nowRoomUid));

        // the gifts ask whether a room is in a PK battle and score into it, by key (no battle without the PK add-on)
        \App\Support\UserPayload::register('pk_battle_for_gift', 'rooms', fn (int $roomId): array => app(\Modules\VoiceRooms\Contracts\StreamPkBattles::class)->resolveForGift($roomId));
        \App\Support\UserPayload::register('pk_should_recover', 'rooms', fn (int $roomId): bool => app(\Modules\VoiceRooms\Contracts\StreamPkBattles::class)->shouldSpeculativelyRecover($roomId));
        \App\Support\UserPayload::register('pk_active_battle', 'rooms', fn (int $roomId): ?int => app(\Modules\VoiceRooms\Contracts\StreamPkBattles::class)->activeBattleId($roomId));
        \App\Support\UserPayload::register('pk_battle_by_id', 'rooms', fn (int $battleId): ?int => app(\Modules\VoiceRooms\Contracts\StreamPkBattles::class)->activeBattleById($battleId));
        \App\Support\UserPayload::register('pk_dispatch_score', 'rooms', function (array $args): void {
            app(\Modules\VoiceRooms\Contracts\StreamPkBattles::class)->dispatchScore(...$args);
        });

        // the rooms keys of the V2 user card: the user's room card (it wraps the resource itself, as it always did) and where he is now
        \App\Support\UserPayload::extend('user_v2', 'voice_rooms', fn (\App\Models\User $u, object $resource): array => [
            'room' => new \Modules\VoiceRooms\Http\Resources\Api\V1\UserRoomResource($resource),
            'now_room' => new \Modules\VoiceRooms\Http\Resources\Api\V1\NowRoomResource($u),
        ]);
    }

    /** What the base asks of the voice rooms through FeatureCalls (UserService::roomRanking used to read rooms itself). */
    /**
     * The room's side of the gift ledger: the room a ledger row was sent in, and the rooms tab of the Gift Summary page. The relations the
     * gifts add to a room (gifts, topUserGift) are theirs and land through ModelExtensions('room'). Everything here is offered by name,
     * never by a gift class: a server without the gifts feature has nobody to ask for them.
     */
    public static function registerAreaSources(bool $positionsInstalled): void
    {
        if ($positionsInstalled) {
            \Modules\VoiceRooms\Services\RoomsAreaSources::register();
        }
    }

    /** @param bool|null $ledger whether the gifts feature (its GiftLog) is installed; null asks the class */
    public static function registerGiftRelations(?bool $ledger = null): void
    {
        $ledger ??= class_exists(\Modules\Gifts\Entities\GiftLog::class);

        \App\Support\ModelExtensions::relation('gift_log', 'room', fn ($log) => $log->belongsTo(Room::class, 'room_id'));
        \App\Support\ModelExtensions::relation('gift_log', 'roomOwner', fn ($log) => $log->belongsTo(\App\Models\User::class, 'roomowner_id'));
        // the relations of a room that are the ledger's
        // only while the gifts feature is installed: without its GiftLog class a query that asked for them would die
        if ($ledger) {
            \App\Support\ModelExtensions::relation('room', 'gifts', fn ($room) => $room->hasMany(\Modules\Gifts\Entities\GiftLog::class, 'roomowner_id', 'uid'));
            \App\Support\ModelExtensions::relation('room', 'topUserGift', fn ($room) => $room->hasOne(\Modules\Gifts\Entities\GiftLog::class, 'roomowner_id', 'id')
                ->selectRaw('SUM(giftPrice) as exp, sender_id, roomowner_id')
                ->whereHas('sender')
                ->groupBy('sender_id', 'roomowner_id')
                ->orderByDesc('exp'));
        }

        // the rooms tab of the Gift Summary page (the page draws no room of its own): the gifts feature registers it, asking for this definition
        \App\Support\FeatureCalls::register('rooms.gift_summary_tab', 'rooms', fn (): array => [
            'label' => fn (): string => __('Rooms'),
            'order' => 10,
            'model' => function ($query) {
                $query->select('room_id', \Illuminate\Support\Facades\DB::raw('SUM(giftPrice) as total'))
                    ->whereNotNull('room_id')
                    ->whereHas('room', function ($q) {})
                    // Only what the card shows. Loading the whole row also loaded the
                    // `room_visitor` column, whose accessor (Room::getRoomVisitorAttribute) loads
                    // the room's visitors - one extra query per room when the grid builds its rows.
                    ->with('room:id,room_name,room_cover')
                    ->groupBy('room_id')
                    // explicit, so a page is a stable slice (an unordered GROUP BY may answer in any order)
                    ->orderBy('room_id');
            },
            // [id, name, cover, default image, url] of the room of a row; the page draws the card
            'entity' => function ($row): ?array {
                $room = $row->room;

                return $room ? [$room->id, $room->room_name, $room->room_cover, 'room.jpg', url("admin/rooms/{$room->id}")] : null;
            },
            'filters' => function ($gridFilter) {
                $gridFilter->equal('room_id', __('room'))
                    ->select()
                    ->ajax(route('admin.filter-rooms'));
            },
        ]);
    }

    public static function registerFeatureCalls(): void
    {
        // the room a user owns and whether another user is in it (the VIP wabble pop-up is sent to the room its owner runs): ['id' => room id, 'member' => he owns it or is a visitor], null when the owner has no room
        // a feature tells the rooms a user is inside "this changed" (the frame's messageContent); nobody inside = nothing is sent
        \App\Support\FeatureCalls::register('rooms.frame_to_rooms_of_user', 'rooms', function (int $userId, array $content): void {
            // users.now_room_uid names a room only loosely (voice: rooms.id, live: the owner's id), so room_visitors,
            // the table that says who is inside NOW, has the last word.
            $marker = (int) \App\Models\User::query()->whereKey($userId)->value('now_room_uid');
            if ($marker <= 0) {
                return;
            }
            $candidates = \Modules\VoiceRooms\Entities\Room::query()->where('id', $marker)->orWhere('uid', $marker)->pluck('id')->all();
            $roomIds = $candidates === [] ? [] : \Modules\VoiceRooms\Entities\RoomVisitor::query()
                ->whereIn('room_id', $candidates)->where('user_id', $userId)->pluck('room_id')->all();
            $json = json_encode(['messageContent' => $content], JSON_UNESCAPED_UNICODE);
            foreach ($roomIds as $roomId) {
                dispatchRoomFrame(new \Modules\VoiceRooms\Jobs\SendRoomDataJob((int) $roomId, $userId, [$json]));
            }
        });
        \App\Support\FeatureCalls::register('rooms.push_stream_data', 'rooms', function ($roomName, $payload, $destinationIdentities): void {
            dispatch(new \Modules\VoiceRooms\Jobs\PushStreamDataJob($roomName, $payload, $destinationIdentities));
        });
        \App\Support\FeatureCalls::register('rooms.member_room', 'rooms', function (int $ownerId, int $userId): ?array {
            $room = app(\Modules\VoiceRooms\Domain\Repositories\RoomRepository::class)->findRoomUser($ownerId);
            if (! $room) {
                return null;
            }

            return ['id' => (int) $room->id, 'member' => (int) $room->uid === $userId || app(\Modules\VoiceRooms\Repositories\RoomVisitorRepository::class)->isVisitor((int) $room->id, $userId)];
        });

        // a room's unpaid earnings, for the charge a room's owner makes out of them (the charge feature names no room class)
        \App\Support\FeatureCalls::register('rooms.earnings_open', 'rooms', fn ($roomId): bool => app(\Modules\VoiceRooms\Domain\Repositories\RoomEarningsRepository::class)->searchRoomSalary($roomId) !== null);
        \App\Support\FeatureCalls::register('rooms.earnings_cut', 'rooms', fn ($roomId, $usd) => app(\Modules\VoiceRooms\Domain\Repositories\RoomEarningsRepository::class)->incrementCutAmount($roomId, $usd));
        // the demo economy seeder's room for a host: his own, or a demo one made for him
        \App\Support\FeatureCalls::register('rooms.demo_room', 'rooms', fn (\App\Models\User $host) => Room::where('uid', $host->id)->first() ?? Room::create([
            'numid'     => (string) ($host->uid ?: $host->id),
            'uid'       => $host->id,
            'room_name' => 'Demo Room ' . $host->id,
            'type'      => 'audio',
        ]));
        // the push that shares a room (the group chat's share asks it; without rooms there is nothing to share)
        \App\Support\FeatureCalls::register('rooms.send_share_push', 'rooms', fn (...$args) => \Modules\VoiceRooms\Services\RoomSharePush::send(...$args));
        // the bag's privilege tap (hide my room) sets the room's own flag
        \App\Support\FeatureCalls::register('rooms.set_room_status', 'rooms', fn ($uid, bool $on) => app(\Modules\VoiceRooms\Domain\Repositories\RoomRepository::class)->updateRoomStatus($uid, $on));
        \App\Support\FeatureCalls::register('rooms.audio_room_id', 'rooms', fn ($uid): ?int => Room::where('uid', $uid)->where('type', 'audio')->value('id'));

        // the room a home banner opens (Banners asks once for all the banners of a page): owner id => the card of his audio room
        \App\Support\FeatureCalls::register('rooms.banner_room_cards', 'rooms', function (array $ownerIds): array {
            $rooms = Room::with('myType')->whereIn('uid', $ownerIds)->where('type', 'audio')->get()->keyBy('uid');
            $pkStatus = app(\Modules\VoiceRooms\Contracts\RoomPks::class)->runningStatuses($rooms->pluck('id')->map(fn ($id) => (int) $id)->all());

            return $rooms->map(function (Room $room) use ($pkStatus): array {
                return [
                    'id' => $room->id,
                    'room_name' => $room->room_name ?? '',
                    'room_cover' => $room->room_cover ?? '',
                    'room_background' => $room->final_room_image ?? '',
                    'mode' => $room->mode ?? 0,
                    'giftPrice' => $room->session_string ?? '0',
                    'is_pk' => $pkStatus[$room->id] ?? 0,
                    'show_pk' => $room->is_show_pk ?? 0,
                    'password_status' => ! empty($room->room_pass),
                    'type-number' => $room->room_type ?? 0,
                    'type' => $room->myType,
                ];
            })->all();
        });
    }

    /** The rooms a user follows (the base screen asks for the 'followed-rooms' list and answers [] when no feature gives it). */
    public static function registerUserInfoSections(): void
    {
        \App\Support\UserInfoSections::relations('profile_v2', 'rooms', ['myroom', ...\App\Support\KnownRelations::onRelated(\App\Models\User::class, 'room', ['backgroundImage'], 'room.')]);
        \App\Support\UserInfoSections::relations('my_data', 'rooms', ['ownerAudioRoom' => fn ($q) => $q->with(['myType', ...\App\Support\KnownRelations::onRelated(\App\Models\User::class, 'ownerAudioRoom', ['backgroundImage'])]), 'room:id,room_pass']);
        \App\Support\UserInfoSections::relations('users_details', 'rooms', ['ownerRoom' => fn ($q) => $q->with('owner.country:id,language')]);
        \App\Support\UserInfoSections::relations('profile_data', 'rooms', ['room', 'userDataSetting']);
        \App\Support\UserInfoSections::list('followed-rooms', 'rooms', fn (\App\Models\User $u, array $ctx) => \Modules\VoiceRooms\Http\Resources\Api\V1\RoomResource::collection(app(\Modules\VoiceRooms\Services\FollowedRooms::class)->of((int) $u->id)));
    }

    public static function registerHandleActions(): void
    {
        // Values are the ones HandleActionPolicy listed before the move.
        HandleActionRegistry::register('rooms', [
            'actions' => [
                BanRoomAction::class => ['models' => null, 'permissions' => ['create-close-room']],
                DeleteBansRoom::class => ['models' => null, 'permissions' => ['delete-close-room']],
            ],
            'deletePermissions' => [
                \Modules\VoiceRooms\Entities\RoomLevelTier::class => 'room-vip',
                BanRoom::class => 'close-room',
                Room::class => 'rooms',
                RoomCategory::class => 'categories',
                \Modules\VoiceRooms\Entities\RoomReport::class => 'room-reports',
                ...\Modules\VoiceRooms\Charisma\CharismaRegistrar::deletePermissions(),
            ],
        ]);
        // the room target's own class: asked after every provider has booted, because a class two features claim stops the whole server
        app()->booted(static function (): void {
            if (HandleActionRegistry::listedBy('deletePermissions', RoomTarget::class) === null) {
                HandleActionRegistry::register('rooms', ['deletePermissions' => [RoomTarget::class => 'room-target']]);
            }
        });
    }

    /** what the base needs to know about this feature by name (its switch, its routes, its card): told to the base, not held by it */
    public static function registerFeatureRegistrations(): void
    {
        // the text a person types for a room (its name and announcement, a private comment): the word filter, when it is installed, refuses a listed word there. The chat is not filtered.
        \App\Admin\Support\PanelSlots::register('text.fields', 'voice_rooms', 'voice_rooms', ['routes' => [
            'POST api/rooms/create' => ['room_name', 'room_description'],
            'POST api/rooms/*/edit' => ['room_name', 'room_description'],
            'POST api/rooms/*/send-private-comment' => ['message'],
        ]]);
        \App\Support\FeatureRegistrations::settingSwitch('voice_rooms', 'audio_room', ['label' => 'Audio Rooms Feature', 'icon' => 'fa-microphone', 'default' => true, 'image' => 'images/app_features/audio_room.svg']);
        \App\Support\FeatureRegistrations::appSetting('voice_rooms', 'audio_room');
        \App\Support\FeatureRegistrations::settingDefault('voice_rooms', 'audio_room', '1');
        \App\Support\FeatureRegistrations::writeGate('voice_rooms', 'rooms', ['Room', ['create'], ['admin', 'country', 'region']]);
        \App\Support\FeatureRegistrations::settingDefault('voice_rooms', 'show_welcom_enmation', 'on');
        \Modules\VoiceRooms\Charisma\CharismaRegistrar::settingDefaults();
        // the room keys of the app-check answer (same names and values the base used to put in it)
        \App\Support\VersionPayload::register('zego_feature', 'voice_rooms', fn (): bool => (bool) (\App\Services\SettingsService::getSettingValue('zego_feature') ?? true));
        \App\Support\VersionPayload::register('is_share_with_friends', 'voice_rooms', fn (): bool => (bool) (\App\Services\SettingsService::getSettingValue('share_room_with_friends') ?? true));
        \App\Support\VersionPayload::register('is_show_grid_view', 'voice_rooms', fn (): bool => (bool) \App\Helpers\Common::getConf('show_room') ?? false);
        \App\Support\VersionPayload::register('mic_images', 'voice_rooms', function (): array {
            $images = \App\Models\Config::whereIn('name', ['open_mic_image', 'close_mic_image'])->pluck('value', 'name');

            return ['open' => $images['open_mic_image'] ?? '', 'close' => $images['close_mic_image'] ?? ''];
        });
        // the default background of the rooms in the app-check: the app draws it behind a room that has none of its own (the app listens for this key).
        // The rooms own the key, also on a server that still holds the room backgrounds add-on from before it moved here (older than
        // 1.3.21, installed, open or closed): that add-on registered it first, and taking it over after every provider has booted is what keeps the answer
        // coming from the rooms whatever the order and the add-on's switch (an older add-on that is closed would make the key unanswered).
        app()->booted(static function (): void {
            $answer = fn (): string => \Modules\VoiceRooms\Support\DefaultRoomBackground::get();
            $key = \Modules\VoiceRooms\Support\DefaultRoomBackground::CONFIG_NAME;
            if (method_exists(\App\Support\VersionPayload::class, 'takeOver')) {
                \App\Support\VersionPayload::takeOver($key, 'voice_rooms', $answer);

                return;
            }
            // a base without takeOver (older than the one that has it): the add-on that registered the key first keeps it, and nothing throws
            try {
                \App\Support\VersionPayload::register($key, 'voice_rooms', $answer);
            } catch (\LogicException $taken) {
                \Illuminate\Support\Facades\Log::warning('voice_rooms: ' . $taken->getMessage() . ' (the base has no VersionPayload::takeOver; update room_backgrounds to 1.3.21 or later together with voice_rooms)');
            }
        });
        // the app-check flag of the room PK switch (room PK and stream PK are two independent switches)
        \App\Support\VersionPayload::register('is_pk_room_active', 'voice_rooms', fn (): bool => (bool) \App\Services\AppFeatureService::isEnable('pk_room'));
        \App\Support\VersionPayload::register('audio_room_enabled', 'voice_rooms', fn (): array => ['enable' => (bool) (\App\Services\SettingsService::getSettingValue('audio_room') ?? true), 'metadata' => ['default_screen' => \App\Services\SettingsService::getSettingValue('default_screen') ?? 'audio_room']]);
        \Modules\VoiceRooms\Support\RoomBans::register();
    }
}
