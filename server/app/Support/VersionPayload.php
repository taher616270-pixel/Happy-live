<?php

declare(strict_types=1);

namespace App\Support;

use Closure;

/**
 * version_payload: how a FEATURE adds its part to the cold-start check (POST api/config/app-check) without VersionController
 * naming the feature.
 *
 *   VersionPayload::register('combo', 'owner', fn (): array => ComboSettings::payload());
 *
 * and the controller, which owns the shape of its response:
 *
 *   'some_key' => VersionPayload::value('some_key', (object) []),
 *
 * Rules (the same as UserPayload):
 *  - the DEFAULT is the controller's, written at the call site; it is returned only when NO feature registered the key (the feature
 *    is not installed), never as a fallback for a failure;
 *  - a key is registered once: another owner taking a registered key is a LogicException at boot; the same owner again (a provider
 *    booting twice in one process) replaces quietly; the one exception is a key a feature TOOK OVER (takeOver()): a later register of that
 *    key by any other owner is ignored with one warning, in whatever order the providers boot;
 *  - the closure's exception reaches the caller; its return value is used as is, `null` and `[]` included;
 *  - the answer is public, so a key is SENT only when it is announced: `register($key, $owner, $fn, public: true)` (or it is one of the
 *    LEGACY_PUBLIC_KEYS of features older than this rule); any other key is registered but never answered (one error in the log), whatever its name;
 *    and a secret-looking name is refused or dropped on top of that (isSecretName());
 *  - the closure keeps no state: the worker lives for thousands of requests, and app-check is the hottest endpoint there is, so a
 *    closure reads what it needs once per call and nothing more.
 */
final class VersionPayload
{
    /**
     * The keys the answer carried from features that were written BEFORE a key had to be announced (`register(..., public: true)`): every key the
     * features registered on 2026-12-12, read from the code of all the feature repos. A key is sent only when it is announced (public: true) or listed
     * here; the list is closed, a new key announces itself. `utd_stream_app_key` is not on it (a key of that name is a secret, see isSecretName()).
     *
     * @var list<string>
     */
    public const LEGACY_PUBLIC_KEYS = [
        'active_mode', 'audio_room_enabled', 'badges_agency', 'cache_update.emoji', 'cache_update.gifts', 'cache_update.host_agency',
        'cache_update.room_boom_videos', 'charisma_badge', 'default_room_background', 'gift_combo', 'host_agency_status', 'images',
        'is_games_active', 'is_pk_live_active', 'is_pk_room_active', 'is_share_with_friends', 'is_show_grid_view', 'is_show_host_levels',
        'is_show_room_activity', 'is_show_shipping_agencies', 'limit_chat_message', 'live_status', 'lucky_gift', 'mall_types', 'mic_images',
        'moment_status', 'reel_status', 'room_background_upload', 'room_boom', 'room_modes', 'theme', 'themes_version', 'utd_stream_app_id',
        'utd_stream_host', 'voice_rooms', 'youtube_status', 'zego_feature',
    ];

    /** @var array<string,array{owner:string,fn:Closure,public:bool}> */
    private static array $parts = [];

    /**
     * The ONLY moves of a key that takeOver() accepts: key => [the owner that held it => the owner that takes it]. A new line is a decision of the base
     * (a feature, even a third party's, cannot take a key of another from its owner by asking), written here with the reason.
     *
     *  - default_room_background: the room backgrounds add-on answered it before 1.3.21; the voice rooms own it from 1.5.205.
     *
     * @var array<string,array<string,string>>
     */
    private const TAKE_OVERS = [
        'default_room_background' => ['room_backgrounds' => 'voice_rooms'],
    ];

    /** @var array<string,string> key => the owner that took it over: no other owner's register() reaches it */
    private static array $taken = [];

    /** @var array<string,true> the "owner:key" pairs already warned about */
    private static array $warned = [];

    /**
     * The cold-start check answers EVERYONE, signed in or not, so nothing a feature adds may be a secret. A name is secret when one of its words is
     * secret / password / passwd / token / credential(s) / signature / salt / hmac, its last word is sign (app_sign), or it ends in app_key, api_key,
     * server_key, signing_key, access_key, private_key, shared_key, secret_key, auth_key, license_key or encryption_key (camelCase and kebab-case are
     * split first: clientSecret, api-key) (the publishable-looking `utd_stream_app_key` of the voice rooms was one). Such a key is refused at register (ignored, one warning in the log: a
     * feature older than this rule must not stop a server booting) and a key of that name inside an answer is dropped, at any depth.
     */
    public static function isSecretName(string $name): bool
    {
        // split camelCase (clientSecret, APIKey) and kebab-case (api-key) into words BEFORE lower-casing, or `clientsecret` hides the word
        $name = strtolower(str_replace('-', '_', (string) preg_replace('/(?<=[a-z0-9])(?=[A-Z])|(?<=[A-Z])(?=[A-Z][a-z])/', '_', $name)));

        return (bool) preg_match('/(^|[_.])(secret|secrets|password|passwd|token|tokens|credential|credentials|signature|signatures|salt|hmac)([_.]|$)|(^|[_.])sign$|(app|api|server|signing|access|private|shared|secret|auth|license|encryption)_?key$/D', $name);
    }

    private static function isPublic(string $key): bool
    {
        $part = self::$parts[$key];
        if ($part['public'] || in_array($key, self::LEGACY_PUBLIC_KEYS, true)) {
            return true;
        }
        self::warnOnce('unannounced:' . $part['owner'] . ':' . $key, "version payload '{$key}': registered by '{$part['owner']}' but not announced, so it is not sent (register it with public: true)");

        return false;
    }

    /**
     * $value with every key of a secret-looking name dropped, at any depth, whatever it is: an array, or an object the response would serialise
     * (JsonSerializable: a JsonResource, a model, a collection; Arrayable; Traversable; any other object by its public properties). An object comes
     * back as the array it serialises to. The JSON keeps its shape: an object or a map the filter empties is still {}, and a list or an empty
     * array (an empty Collection included) is still []. A scalar or null is returned as is.
     * The controller of the public cold-start answer passes its whole answer through it (the extras of the features included).
     */
    public static function withoutSecrets(mixed $value, string $where): mixed
    {
        if ($value instanceof \UnitEnum) {
            return $value; // json_encode writes its value (or refuses a pure enum), as before
        }
        // the JSON shape to keep: an object (a plain object, or a map with keys) stays {} when the filter empties it; a list, an empty array and
        // whatever serialises to one (an empty Collection or resource collection) stay []
        $map = false;
        if ($value instanceof \JsonSerializable) {
            $value = $value->jsonSerialize();
        } elseif ($value instanceof \Illuminate\Contracts\Support\Arrayable) {
            $value = $value->toArray();
        } elseif ($value instanceof \Traversable) {
            $value = iterator_to_array($value);
        } elseif (is_object($value)) {
            $value = get_object_vars($value);
            $map = true;
        }
        if (! is_array($value)) {
            return is_object($value) ? self::withoutSecrets($value, $where) : $value;
        }
        $map = $map || ($value !== [] && ! array_is_list($value));
        $out = [];
        foreach ($value as $k => $v) {
            if (is_string($k) && self::isSecretName($k)) {
                self::warnOnce('inside:' . $where . ':' . $k, "version payload '{$where}': the key '{$k}' looks like a secret and is not sent");

                continue;
            }
            $out[$k] = self::withoutSecrets($v, $where);
        }

        return $map && $out === [] ? (object) [] : $out;
    }

    private static function warnOnce(string $id, string $message): void
    {
        if (! isset(self::$warned[$id])) {
            self::$warned[$id] = true;
            \Illuminate\Support\Facades\Log::error($message);
        }
    }

    /** @param Closure(): mixed $fn */
    public static function register(string $key, string $owner, Closure $fn, bool $public = false): void
    {
        if (! preg_match('/^[a-z][a-z0-9_]*(\.[a-z][a-z0-9_]*)?$/D', $key)) {
            throw new \InvalidArgumentException("not a version payload key: {$key}");
        }
        if (self::isSecretName($key)) {
            self::warnOnce('register:' . $owner . ':' . $key, "version payload '{$key}': the registration by '{$owner}' is ignored, the name looks like a secret and this answer is public");

            return;
        }
        if (isset(self::$taken[$key]) && self::$taken[$key] !== $owner) {
            // an older feature registering what a newer one took over (the boot order decides who comes first): its closure never runs
            if (! isset(self::$warned[$owner . ':' . $key])) {
                self::$warned[$owner . ':' . $key] = true;
                \Illuminate\Support\Facades\Log::warning("version payload '{$key}': the registration by '{$owner}' is ignored, '" . self::$taken[$key] . "' took the key over");
            }

            return;
        }
        if (isset(self::$parts[$key]) && self::$parts[$key]['owner'] !== $owner) {
            throw new \LogicException("version payload '{$key}' is already registered by '" . self::$parts[$key]['owner'] . "' (second registration by '{$owner}')");
        }
        self::$parts[$key] = ['owner' => $owner, 'fn' => $fn, 'public' => $public];
    }

    /**
     * The key moves to $owner whoever held it, and stays there whichever of the two providers boots first: a feature that took over what an older
     * version of another feature registers (the voice rooms and the default room background, which the room backgrounds add-on answered before 1.3.21).
     * Only a move listed in TAKE_OVERS is accepted, any other is a LogicException. The older closure never runs: a register() of the key by another owner, before or after this call, is ignored with one warning in the log (it is
     * not a LogicException), so the older owner's switch no longer decides whether the key is answered. A key nobody took over keeps the rule above.
     *
     * @param Closure(): mixed $fn
     */
    public static function takeOver(string $key, string $owner, Closure $fn): void
    {
        if (! in_array($owner, self::TAKE_OVERS[$key] ?? [], true)) {
            throw new \LogicException("version payload '{$key}': '{$owner}' may not take it over (the moves the base allows are listed in VersionPayload::TAKE_OVERS)");
        }
        unset(self::$parts[$key]);
        self::$taken[$key] = $owner;
        self::register($key, $owner, $fn);
    }

    public static function value(string $key, mixed $default = null): mixed
    {
        $part = self::has($key) && self::isPublic($key) ? self::$parts[$key] : null;

        return $part === null ? $default : self::withoutSecrets(($part['fn'])(), $key);
    }

    /**
     * The context the controller passes along ('request', 'signed_in') reaches every closure; a closure that needs none declares none.
     *
     * @param array<string,mixed> $ctx
     * @return array<string, mixed> every registered top-level key with its value, in registration order
     */
    public static function all(array $ctx = []): array
    {
        $out = [];
        foreach (self::$parts as $key => $part) {
            if (! str_contains($key, '.') && \App\Support\FeatureSwitch::ownerOn($part['owner']) && self::isPublic($key)) {
                $out[$key] = self::withoutSecrets(($part['fn'])($ctx), $key);
            }
        }

        return $out;
    }

    /**
     * The keys a feature adds INSIDE a block the base owns ('cache_update.some_key'): parent => [key => value].
     *
     * @return array<string, array<string, mixed>>
     */
    public static function nested(array $ctx = []): array
    {
        $out = [];
        foreach (self::$parts as $key => $part) {
            if (str_contains($key, '.') && \App\Support\FeatureSwitch::ownerOn($part['owner']) && self::isPublic($key)) {
                [$parent, $child] = explode('.', $key, 2);
                $out[$parent][$child] = self::withoutSecrets(($part['fn'])($ctx), $key);
            }
        }

        return $out;
    }

    public static function has(string $key): bool
    {
        return isset(self::$parts[$key]) && \App\Support\FeatureSwitch::ownerOn(self::$parts[$key]['owner']);
    }

    /** who registered what: for the boot report and the tests */
    public static function registered(): array
    {
        return array_map(fn ($p) => $p['owner'], self::$parts);
    }

    /** tests only */
    public static function flush(): void
    {
        self::$parts = [];
        self::$taken = [];
        self::$warned = [];
    }
}
