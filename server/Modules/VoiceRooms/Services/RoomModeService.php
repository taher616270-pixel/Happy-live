<?php

namespace Modules\VoiceRooms\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * Single source of truth for room modes: the numeric-mode → stream-name map
 * (previously copy-pasted in 4 places with drifting subsets), the youtube_status
 * gate for Cinema mode (previously enforced on only ONE of the three
 * mode-change paths, so the app could bypass the admin switch through
 * rooms/{id}/edit or room-create) and the per-mode admin switch.
 */
class RoomModeService
{
    public const CINEMA = 5;

    /** One cache entry for all the name/image rows; see meta(). */
    private const META_CACHE_KEY = 'room_modes_meta';

    /**
     * The layout an audio room prefers to fall back to. A PREFERENCE, not a
     * guarantee: the owner may switch it off, so every read goes through
     * defaultMode(), which drops to another open layout instead of handing
     * back a mode the API would then refuse.
     */
    public const DEFAULT_AUDIO = '3';

    /**
     * What rooms.mode holds on a live stream. It is NOT a mode: live streams
     * have no room or seat modes, only their normal view plus PK (owner,
     * 2026-09-17), so no switch on the Room Modes page reaches them. It used to
     * be catalogue mode 0 with its own switch, which the app never registered
     * and which had no effect on anything a viewer sees.
     */
    public const LIVE_ROOM = '0';

    /**
     * Every mode the product ships, keyed by the value stored in rooms.mode.
     *
     *  - `name`   the string broadcast to the room as `roomMode` (kit mode id).
     *  - `seats`  seats the mode's picker card draws. The room owner's seat is
     *             extra, which is why RoomObserver allocates seats+1 microphones.
     *  - `layout` true for a seat arrangement (picked on create / switched in
     *             room), false for a feature that runs inside a room.
     *  - `switch` every mode may be switched off. The invariant is a COUNT, not
     *             a named mode: at least one `layout` mode stays on, because a
     *             room has to have a seat arrangement to fall back to. Owner
     *             decision 2026-09-16 -- pinning modes 0 and 3 open meant the
     *             owner could not close the one layout he did not want.
     *
     * These are audio-room modes only. The ids are not contiguous: 0 was the
     * live-stream copy of mode 3 (see LIVE_ROOM), and 4 was Game, a mode that
     * was never built (owner, 2026-09-16). Do not reuse either - isBlocked()
     * refuses them, and any id outside this list, on every writer of rooms.mode.
     */
    public const MODES = [
        '1' => ['name' => 'party',     'seats' => 16, 'layout' => true,  'label' => '16 Seats',                   'switch' => true],
        '2' => ['name' => 'seats12',   'seats' => 12, 'layout' => true,  'label' => '12 Seats',                   'switch' => true],
        '3' => ['name' => 'topCenter', 'seats' => 9,  'layout' => true,  'label' => '9 Seats',                    'switch' => true],
        '5' => ['name' => 'cinema',    'seats' => 9,  'layout' => false, 'label' => 'Cinema',                    'switch' => true],
        '6' => ['name' => 'seats2',    'seats' => 2,  'layout' => true,  'label' => 'Date - 2 seats',            'switch' => true],
        '7' => ['name' => 'seats22',   'seats' => 22, 'layout' => true,  'label' => '22 Seats',                   'switch' => true],
        '8' => ['name' => 'eight',     'seats' => 8,  'layout' => true,  'label' => 'Arab Majlis',                'switch' => true],
        '9' => ['name' => 'seats8',    'seats' => 8,  'layout' => true,  'label' => 'Couples (CP) - 8 seats',    'switch' => true],
        '10' => ['name' => 'star20',   'seats' => 20, 'layout' => true,  'label' => '20 Seats',                   'switch' => true],
        '11' => ['name' => 'star30',   'seats' => 30, 'layout' => true,  'label' => '30 Seats',                   'switch' => true],
        '12' => ['name' => 'star40',   'seats' => 40, 'layout' => true,  'label' => '40 Seats',                   'switch' => true],
    ];

    /**
     * The add-on that owns each non-default mode. A mode with an owner exists only while that add-on is installed: its provider
     * calls register() at boot. The default layout ('3') is the feature's own and is always there.
     */
    public const ADDON = [
        '1' => 'room_mode_party',
        '2' => 'room_mode_12',
        '5' => 'room_cinema',
        '6' => 'room_mode_date',
        '7' => 'room_mode_22',
        '8' => 'room_mode_8',
        '9' => 'room_mode_cp',
        '10' => 'room_mode_star20',
        '11' => 'room_mode_star30',
        '12' => 'room_mode_star40',
    ];

    /** @var array<string, true> modes whose add-on is installed */
    private static array $installed = [];

    public static function register(int|string $mode): void
    {
        self::$installed[(string) $mode] = true;
    }

    /** The catalogue of the modes that exist on this server (the default layout plus every installed add-on's mode). */
    public static function modes(): array
    {
        return array_filter(
            self::MODES,
            fn (string $id) => ! isset(self::ADDON[$id]) || isset(self::$installed[$id]),
            ARRAY_FILTER_USE_KEY
        );
    }

    public static function name(int|string $mode): string
    {
        return match ((string) $mode) {
            '1' => 'party',
            '2' => 'seats12',
            '5' => 'cinema',
            '6' => 'seats2',
            '7' => 'seats22',
            '8' => 'eight',
            '9' => 'seats8',
            '10' => 'star20',
            '11' => 'star30',
            '12' => 'star40',
            default => 'topCenter',
        };
    }

    /** settings-table key of a mode's admin switch (keeps the existing naming). */
    public static function settingKey(int|string $mode): string
    {
        return 'room_mode_' . $mode;
    }

    /** settings-table key of a mode's admin-set display name. */
    public static function nameKey(int|string $mode): string
    {
        return 'room_mode_name_' . $mode;
    }

    /** settings-table key of a mode's admin-uploaded card image. */
    public static function imageKey(int|string $mode): string
    {
        return 'room_mode_image_' . $mode;
    }

    /** settings-table key of a mode's own mic picture; $which is 'open' or 'close' (#759). */
    public static function micKey(int|string $mode, string $which): string
    {
        return 'room_mode_mic_' . $which . '_' . $mode;
    }

    /** The modes the panel may switch, in catalogue order. */
    public static function switchable(): array
    {
        return array_filter(self::modes(), fn(array $m) => $m['switch']);
    }

    /**
     * Name/image rows for every mode in ONE query, not two cache reads per
     * mode: this feeds the app config payload, which lists the whole catalogue
     * on every cold start. The switches keep their own per-key cache
     * (enabled()) because the room paths ask about a single mode at a time.
     *
     * An empty array is a legitimate cached value here - it is what an install
     * that never uploaded anything has - so it must be cacheable, hence the
     * array (never null) return.
     */
    public static function meta(): array
    {
        return Cache::rememberForever(self::META_CACHE_KEY, function (): array {
            if (!Schema::hasTable('settings')) {
                return [];
            }

            $keys = [];
            foreach (array_keys(self::modes()) as $id) {
                $keys[] = self::nameKey($id);
                $keys[] = self::imageKey($id);
                $keys[] = self::micKey($id, 'open');
                $keys[] = self::micKey($id, 'close');
            }

            return Setting::whereIn('key', $keys)->pluck('value', 'key')->toArray();
        });
    }

    public static function forgetMeta(): void
    {
        Cache::forget(self::META_CACHE_KEY);
    }

    /** The admin-typed name, '' when none was set. */
    public static function customName(int|string $mode): string
    {
        return trim((string) (self::meta()[self::nameKey($mode)] ?? ''));
    }

    /** Stored path of the mode's card image, or null when none was uploaded. */
    public static function image(int|string $mode): ?string
    {
        $path = trim((string) (self::meta()[self::imageKey($mode)] ?? ''));

        return $path !== '' ? $path : null;
    }

    /** Stored path of the mode's OWN mic picture ($which 'open'|'close'), or null when the admin set none. */
    public static function micImage(int|string $mode, string $which): ?string
    {
        $path = trim((string) (self::meta()[self::micKey($mode, $which)] ?? ''));

        return $path !== '' ? $path : null;
    }

    /**
     * The mic picture a seat of this mode draws, by the fallback the owner asked for (#759):
     * the mode's own picture, else the global one (configs open_mic_image / close_mic_image, the Microphone
     * settings tab), else '' - and '' means the app keeps its bundled seat picture (AssetsManager.seat / lockSeat).
     * Same format as the top-level `mic_images` of app-check: a stored path the app resolves itself.
     *
     * @param array<string,string> $global configs values keyed open_mic_image / close_mic_image
     */
    public static function micImageWithFallback(int|string $mode, string $which, array $global): string
    {
        return self::micImage($mode, $which) ?? trim((string) ($global[$which . '_mic_image'] ?? ''));
    }

    /**
     * The whole catalogue as the app config payload publishes it.
     *
     * `name` and `image` are '' - never null, never a fallback - for a mode
     * the owner did not name or give a picture: the empty string is the app's
     * signal to keep its own translated name and card. The catalogue `label`
     * is English panel text; published as `name` it read as the owner's name
     * and replaced the translation (voice-room/meow-live-app#27).
     */
    public static function catalogue(): array
    {
        $out = [];
        $global = \App\Models\Config::whereIn('name', ['open_mic_image', 'close_mic_image'])->pluck('value', 'name')->toArray();

        foreach (array_keys(self::modes()) as $id) {
            $out[] = [
                'id'      => (int) $id,
                'name'    => self::customName($id),
                'image'   => getImagePath(self::image($id)) ?? '',
                'enabled' => self::enabled($id),
                // Per mode: own picture, else the global one, else '' (the app's bundled picture). See micImageWithFallback().
                'mic_images' => [
                    'open'  => self::micImageWithFallback($id, 'open', $global),
                    'close' => self::micImageWithFallback($id, 'close', $global),
                ],
            ];
        }

        return $out;
    }

    /**
     * The mode as the panel's room profile names it: the translated label of a mode of the catalogue; 0 (the old live copy of mode 3) and 4 (game),
     * which rooms may still hold, by their seat count as they always showed; a dash for any other number.
     */
    public static function profileLabel(int|string|null $mode): string
    {
        $info = self::MODES[(string) $mode] ?? null;
        if ($info !== null) {
            return (string) __($info['label']);
        }

        $old = is_numeric($mode) ? ([0 => 10, 4 => 4][(int) $mode] ?? null) : null;

        return $old !== null ? $old . ' ' . __('seats') : '—';
    }

    public static function seats(int|string $mode): ?int
    {
        return self::modes()[(string) $mode]['seats'] ?? null;
    }

    /**
     * Highest guest mic `position` MicService::upMic2()/downMic() actually let
     * a user occupy on this mode — position 0 stays the room owner's, never a
     * guest's. This is NOT self::modes()['seats']: that table drives the mode
     * picker card and already disagrees with what upMic2() enforces (mode 3:
     * card says 9 seats, upMic2() has only ever accepted positions 1-8) — a
     * drift that predates this method and is out of scope to reconcile here.
     * This map is copied verbatim from MicService::upMic2()/downMic() (the
     * actual write-path gate) so a caller that needs "what positions can a
     * guest really be sitting at" — e.g. splitting a PK's two sides — reads
     * the same boundary the seat writer enforces, not the picker's label.
     */
    public const MAX_GUEST_MIC_POSITION = [
        '0' => 8, '1' => 15, '2' => 11, '3' => 8, '4' => 3,
        '5' => 7, '6' => 1, '7' => 21, '8' => 7, '9' => 7,
        '10' => 19, '11' => 29, '12' => 39,
    ];

    public static function maxGuestMicPosition(int|string|null $mode): int
    {
        return self::MAX_GUEST_MIC_POSITION[(string) $mode] ?? 8;
    }

    /**
     * A mode is on unless an admin explicitly switched it off, so an install
     * that never opened this page keeps the behaviour it shipped with. Values
     * outside the catalogue are not this gate's business - the callers that
     * accept them already validate them.
     */
    public static function enabled(int|string $mode): bool
    {
        $key = (string) $mode;

        if (!isset(self::modes()[$key]) || !self::modes()[$key]['switch']) {
            return true;
        }

        $value = getSettingCash(self::settingKey($key));

        return $value === null ? true : (bool) (int) $value;
    }

    /** Switchable modes that are currently on. */
    public static function enabledSwitchableIds(): array
    {
        return array_values(array_filter(
            array_keys(self::switchable()),
            fn($id) => self::enabled($id)
        ));
    }

    /**
     * The modes a room can be saved in and a guest's token carries: the seat layouts, and the cinema while its add-on is installed. The cinema is not a seat
     * arrangement of its own (layoutIds() leaves it out: it must never count as the last open layout), but the engine and the app have a layout '5' for it,
     * so a guest who mints first for an emptied room must get the cinema, not the default layout.
     *
     * @return list<string>
     */
    public static function savedModeIds(): array
    {
        $ids = array_map('strval', self::layoutIds());
        if (isset(self::modes()[(string) self::CINEMA])) {
            $ids[] = (string) self::CINEMA;
        }

        return $ids;
    }

    /** Modes that are a seat arrangement, not a feature running inside a room. */
    public static function layoutIds(): array
    {
        return array_keys(array_filter(self::modes(), fn(array $m) => $m['layout']));
    }

    /**
     * Owner rule (2026-09-16): every mode has a switch, and the LAST OPEN
     * LAYOUT is the one that cannot be closed.
     *
     * It is a layout, not just any mode, because a room must have a seat
     * arrangement to sit in. Cinema runs INSIDE a room, so a save that
     * left only it on would leave the picker with nothing to offer and
     * defaultMode() with nowhere to fall back to. Before today the default
     * layouts were pinned open to get this guarantee, which cost the owner the ability
     * to close a default layout he did not want -- the count gives the same
     * guarantee without naming a mode.
     *
     * Asked about the state a save WOULD produce ($desired is [id => bool] over
     * every mode). It does NOT care what the install looks like today: an
     * earlier version let a save through whenever the install was ALREADY
     * layout-less, which published `active_mode: []` -- and the app reads an
     * empty list as "no restriction", the exact opposite of what the owner
     * asked for. A save that ends with no layout is refused, full stop.
     */
    public static function closesTheLastMode(array $desired): bool
    {
        return !array_filter(
            self::layoutIds(),
            fn($id) => $desired[$id] ?? self::enabled($id)
        );
    }

    /**
     * Enabled mode ids, as the app config payload publishes them.
     *
     * Never empty. The app reads an empty `active_mode` as "no restriction", so
     * publishing [] to mean "everything is closed" says the OPPOSITE of what
     * the owner set. closesTheLastMode() stops the panel from creating that
     * state, but rows can arrive from outside the panel (a seeder, a DB edit, a
     * half-applied migration), and this payload is on the app's cold-start
     * path - it has to be safe on its own. The floor is the same mode
     * defaultMode() lands on in that situation, so the list the app is told
     * about and the layout it gets downgraded to agree.
     */
    public static function enabledIds(): array
    {
        $ids = [];

        foreach (array_keys(self::modes()) as $id) {
            if (self::enabled($id)) {
                $ids[] = (int) $id;
            }
        }

        return $ids ?: [(int) self::DEFAULT_AUDIO];
    }

    /**
     * The layout an audio room falls back to.
     *
     * DEFAULT_AUDIO first, then the open layout CLOSEST to it in seat count.
     * Returning a closed mode here would be worse than the bug it replaces: the
     * caller hands it to the engine as a downgrade target, and the API would
     * refuse the very mode it just fell back to.
     *
     * Closest-by-seats, not first-in-catalogue: the caller also sends the
     * fallback's seat count to the engine, and a room stored with ten
     * microphones handed `seat_count: 2` is a room whose seats disagree with
     * its own layout.
     *
     * The final DEFAULT_AUDIO is unreachable while closesTheLastMode() holds,
     * and is here so an install that predates that guard still gets one.
     */
    public static function defaultMode(): string
    {
        if (self::enabled(self::DEFAULT_AUDIO)) {
            return self::DEFAULT_AUDIO;
        }

        $open = array_values(array_filter(self::layoutIds(), fn($id) => self::enabled($id)));

        if (!$open) {
            return self::DEFAULT_AUDIO;
        }

        $want = self::seats(self::DEFAULT_AUDIO) ?? 0;
        usort($open, fn($a, $b) => abs((self::seats($a) ?? 0) - $want)
            <=> abs((self::seats($b) ?? 0) - $want));

        return (string) $open[0];
    }

    /** Admin switch: Enable youtube Feature (settings.youtube_status). */
    public static function youtubeEnabled(): bool
    {
        return (bool) (getSettingCash('youtube_status') ?? true);
    }

    /**
     * True when this mode change must be rejected: a mode outside the
     * catalogue, Cinema while YouTube is off, or any mode the owner switched
     * off in the panel.
     *
     * The catalogue check lives HERE, not in enabled(): enabled() answers
     * "did the owner close it" and says yes to ids it does not know, and none
     * of the writers of rooms.mode validates the value itself. Before this, a
     * request with mode=4 (removed) or mode=42 was written straight into the
     * room on create, edit, change_room_mode and change-mic-mode.
     *
     * mixed, and only a real integer or a string of digits gets past: an
     * int|string parameter let PHP coerce 3.5 to 3 before the body ran, so the
     * catalogue check passed and MySQL stored 4 (6.5 stored 7 with 7 closed);
     * true/false passed as 1/0; and an array was a TypeError, a 500 on all four
     * writers.
     */
    public static function isBlocked(mixed $mode): bool
    {
        if (!is_int($mode) && !(is_string($mode) && ctype_digit($mode))) {
            return true;
        }

        if (!isset(self::modes()[(string) $mode])) {
            return true;
        }

        if ((string) $mode === (string) self::CINEMA && !self::youtubeEnabled()) {
            return true;
        }

        return !self::enabled($mode);
    }
}
