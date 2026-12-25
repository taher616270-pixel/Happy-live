<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Charisma;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Nwidart\Modules\Facades\Module;
use Modules\VoiceRooms\Gifts\Events\RoomCharismaCredited;

/**
 * The charisma is a setting of the rooms, not an add-on: its switch (the app_features row `charizma`, a legacy switch of the rooms),
 * its levels screen and table (`charisma_levels`), its routes and its running totals are the rooms' own.
 *
 * A server that still has the old add-on module (`Modules/Charizma`) installed and on keeps it serving the charisma until that module is taken off:
 * the rooms then register none of it, so a gift is credited once, a route is declared once and the panel screen has one controller. Same table, same
 * columns, same Redis hashes, same switch row: nothing moves when the old module goes.
 */
final class CharismaRegistrar
{
    public const OLD_MODULE = 'Charizma';

    /** tests replace how the old module is looked for */
    public static ?\Closure $oldModuleProbe = null;

    public static function oldAddonActive(): bool
    {
        if (self::$oldModuleProbe !== null) {
            return (bool) (self::$oldModuleProbe)();
        }

        return Module::has(self::OLD_MODULE) && Module::isEnabled(self::OLD_MODULE);
    }

    /** the provider's register(): the store's Redis connection and the middleware of the levels routes */
    public static function register(Application $app): void
    {
        if (self::oldAddonActive()) {
            return;
        }
        // the durable Redis connection the totals live on (the base config/database.php names no feature); a connection already merged is kept
        $redis = (array) $app['config']->get('database.redis', []);
        if (! isset($redis['fairluck'])) {
            $app['config']->set('database.redis.fairluck', (require module_path('VoiceRooms', 'Config/redis.php'))['fairluck']);
        }
        $app['router']->aliasMiddleware('charisma.badge', \Modules\VoiceRooms\Charisma\Http\CharismaBadgeMiddleware::class);
    }

    /** asked by the provider's registerFeatureRegistrations(): the installer plants the default settings before the rooms boot, so a default declared in boot() is not planted by the first install */
    public static function settingDefaults(): void
    {
        if (! self::oldAddonActive()) {
            \App\Support\FeatureRegistrations::settingDefault('voice_rooms', 'charisma_badge', '1');
        }
    }

    /** the provider's boot() */
    public static function boot(Application $app): void
    {
        if (self::oldAddonActive()) {
            return;
        }
        \App\Admin\Support\PanelSlots::register('app_feature.row', 'charizma', 'voice_rooms', ['name' => 'Charisma', 'slug' => 'charizma', 'image' => 'images/app_features/charizma.svg']);
        // the levels screen's menu row is drawn only while the charisma_badge setting is on (read when the menu draws, not at boot)
        \App\Admin\Support\PanelSlots::register('menu.row_gate', 'charisma-levels', 'voice_rooms', ['visible' => fn (): bool => (bool) \App\Services\SettingsService::getSettingValue('charisma_badge')]);
        \App\Support\FeatureRegistrations::appSetting('voice_rooms', 'charisma_badge');
        \App\Support\FeatureRegistrations::cardImage('voice_rooms', 'charizma', 'images/app_features/charizma.svg');
        // the flag the app reads in the version check
        \App\Support\VersionPayload::register('charisma_badge', 'voice_rooms', fn (): bool => (bool) (\App\Services\SettingsService::getSettingValue('charisma_badge') ?? false));
        // the receivers of a gift in a room earn charisma
        Event::listen(RoomCharismaCredited::class, CreditRoomCharisma::class);
        if (! $app->routesAreCached()) {
            Route::prefix('api')->middleware('api')->group(module_path('VoiceRooms', 'Routes/charisma.php'));
        }
    }

    /** the panel's delete permission of the levels screen, for the rooms' handle actions (none while the old module answers for it) */
    public static function deletePermissions(): array
    {
        return self::oldAddonActive() ? [] : [CharismaLevel::class => 'charisma-levels'];
    }
}
