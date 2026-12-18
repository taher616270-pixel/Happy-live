<?php

declare(strict_types=1);

namespace App\Support;

use App\Services\SettingsService;
use Closure;

/**
 * home_screen: the screen the app opens on, chosen by the admin (Settings > Default App Screen) among the features that say "I have a home page".
 *
 *   if (class_exists(\App\Support\HomeScreens::class)) {   // a base from before this has none: the feature still runs, the old key still answers
 *       HomeScreens::register('live', 'live', ['label' => 'Live Broadcast', 'order' => 20, 'enabled' => fn (): bool => ...]);
 *   }
 *
 * The four screens and the feature that may register each are fixed here (TABLE): an id outside it, or a feature that is not its owner, is refused. The app
 * has the same table (the id `room` is its `home` tab); a test of each side keeps them equal.
 *
 * The answer the app reads (app-check key `home_screen`) is {id, source, available}:
 *  - stored: the admin's choice (setting `home_screen`) while that feature is registered and open;
 *  - legacy: no choice, but the older setting `default_screen` names one of the four (audio_room, live, moments, reel);
 *  - first:  neither, so the first open feature by `order`. A phone that still keeps the older key `audio_room_enabled.metadata.default_screen` reads that first;
 *  - none:   no feature registers a home page: id null, and the app opens on the base's own screen.
 * `enabled` closures answer from the switch cache (FeatureSwitch), never a query of their own: app-check is the hottest endpoint.
 */
final class HomeScreens
{
    /** the admin's choice */
    public const SETTING = 'home_screen';

    /** the setting the panel page wrote before this (still read, never written) */
    public const LEGACY_SETTING = 'default_screen';

    /**
     * id => [the feature slug that registers it, the value the older setting and the older app-check key call it].
     *
     * @var array<string,array{0:string,1:string}>
     */
    public const TABLE = [
        'room' => ['voice_rooms', 'audio_room'],
        'live' => ['live', 'live'],
        'moment' => ['moments', 'moments'],
        'reels' => ['reel', 'reel'],
    ];

    /** @var array<string,array{owner:string,label:string,order:int,enabled:Closure}> */
    private static array $screens = [];

    /** @param array{label:string, order:int, enabled:Closure():bool} $screen */
    public static function register(string $id, string $owner, array $screen): void
    {
        // a wrong registration is refused with a line in the log, never a throw: a feature that gets it wrong must not stop the app from booting
        if (! isset(self::TABLE[$id])) {
            \Illuminate\Support\Facades\Log::error("home screen '{$id}' of '{$owner}' is not registered: the ids are " . implode(', ', array_keys(self::TABLE)));

            return;
        }
        if (self::TABLE[$id][0] !== $owner) {
            \Illuminate\Support\Facades\Log::error("home screen '{$id}' is not registered: it belongs to the feature '" . self::TABLE[$id][0] . "', not '{$owner}'");

            return;
        }
        self::$screens[$id] = [
            'owner' => $owner,
            'label' => (string) $screen['label'],
            'order' => (int) $screen['order'],
            'enabled' => $screen['enabled'],
        ];
    }

    /** @return array<string,string> id => label of the registered screens that are open, by order */
    public static function available(): array
    {
        // a closure that throws is a closed screen (and a line in the log): app-check answers on every opening of the app and must not fail for one feature
        $open = array_filter(self::$screens, static function (array $s, string $id): bool {
            try {
                return (bool) ($s['enabled'])();
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning("home screen '{$id}': its enabled() threw, so it is closed: " . $e->getMessage());

                return false;
            }
        }, ARRAY_FILTER_USE_BOTH);
        uasort($open, static fn (array $a, array $b): int => $a['order'] <=> $b['order']);

        return array_map(static fn (array $s): string => $s['label'], $open);
    }

    /** @return array{id:?string, source:string, available:list<string>} */
    public static function resolve(): array
    {
        $available = array_keys(self::available());

        $stored = SettingsService::getSettingValue(self::SETTING);
        if (is_string($stored) && in_array($stored, $available, true)) {
            return ['id' => $stored, 'source' => 'stored', 'available' => $available];
        }

        $older = SettingsService::getSettingValue(self::LEGACY_SETTING);
        $id = is_string($older) ? self::idOfLegacy($older) : null;
        if ($id !== null && in_array($id, $available, true)) {
            return ['id' => $id, 'source' => 'legacy', 'available' => $available];
        }

        return $available === []
            ? ['id' => null, 'source' => 'none', 'available' => []]
            : ['id' => $available[0], 'source' => 'first', 'available' => $available];
    }

    /** the value the older app-check key `audio_room_enabled.metadata.default_screen` answers (phones that still read it), from the answer above */
    public static function legacyValue(): string
    {
        $id = self::resolve()['id'];

        return $id === null ? self::TABLE['room'][1] : self::TABLE[$id][1];
    }

    public static function idOfLegacy(string $value): ?string
    {
        foreach (self::TABLE as $id => [, $legacy]) {
            if ($legacy === $value) {
                return $id;
            }
        }

        return null;
    }

    /** test seam */
    public static function flush(): void
    {
        self::$screens = [];
    }
}
