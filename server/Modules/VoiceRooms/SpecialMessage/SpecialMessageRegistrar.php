<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\SpecialMessage;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Route;
use Nwidart\Modules\Facades\Module;

/**
 * The special message is a part of the rooms, not an add-on: its switch (the app_features row `special_message`, a legacy switch of
 * the rooms), its price (`configs.special_message_coin`) and its paid route are the rooms' own.
 *
 * A server that still has the old add-on module (`Modules/SpecialMessage`) installed and on keeps it answering until that module is taken off: the
 * rooms then register none of it, so one send is one route and one charge. Same row, same price: nothing moves when the old module goes.
 */
final class SpecialMessageRegistrar
{
    public const OLD_MODULE = 'SpecialMessage';

    /** tests replace how the old module is looked for */
    public static ?\Closure $oldModuleProbe = null;

    public static function oldAddonActive(): bool
    {
        if (self::$oldModuleProbe !== null) {
            return (bool) (self::$oldModuleProbe)();
        }

        return Module::has(self::OLD_MODULE) && Module::isEnabled(self::OLD_MODULE);
    }

    /** the provider's boot() */
    public static function boot(Application $app): void
    {
        if (self::oldAddonActive()) {
            return;
        }
        // the price the app may ask through POST config/keys-values (a public price, not a secret)
        \App\Support\UserPayload::extend('public_config_keys', 'voice_rooms_special_message', fn (): array => ['special_message_coin' => true]);
        // the message flies over every screen: the word filter, when it is installed, refuses a listed word in it (422) before anything is charged
        \App\Admin\Support\PanelSlots::register('text.fields', 'voice_rooms_special_message', 'voice_rooms', ['routes' => ['POST api/special-message' => ['message']]]);
        // the enter-room answer carries the price
        \App\Support\FeatureCalls::register('special_message.price', 'voice_rooms', fn (): int => SpecialMessageService::price());
        if (! $app->routesAreCached()) {
            Route::prefix('api')->middleware('api')->group(module_path('VoiceRooms', 'Routes/special_message.php'));
        }
    }
}
