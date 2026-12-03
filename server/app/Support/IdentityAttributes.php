<?php

declare(strict_types=1);

namespace App\Support;

use App\Contracts\IdentityAttributeSink;
use App\Contracts\IdentityAttributeSource;
use App\Jobs\PushIdentityAttributesJob;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The identity of a user (what a feature says about them) as a flat map of short string attributes. Features register a SOURCE (what to read)
 * and a SINK (who receives it); the base knows neither by name.
 *
 *   forToken($userId, $sink)  the whole map, checked against the limits of the engine that receives it, for the token
 *   changed($userId)          after the commit that changed a value: pushes the whole map to every sink, once per 5 seconds per user
 *
 * Limits are the engine's own (one bad key makes it refuse the whole token): key ^[a-z][a-z0-9_]{0,7}$, string values, 24 keys, 128 bytes a value,
 * 1024 bytes in all (keys and values). What breaks them is dropped and logged, never sent (a name over 128 bytes is cut at a character instead). The engine merges
 * what it gets and "" deletes a key, so the push sends "" for each key that has no value now (pushPayload); the token (forToken) carries values only.
 */
final class IdentityAttributes
{
    public const SWITCH_KEY = 'identity_attributes_send';
    public const MAX_KEYS = 24;
    public const MAX_VALUE_BYTES = 128;
    public const MAX_TOTAL_BYTES = 1024;
    public const DEBOUNCE_SECONDS = 5;
    public const RESERVED = ['avatar', 'name'];

    /** @var array<string,array{owner:string,source:IdentityAttributeSource}> key => source */
    private static array $sources = [];

    /** @var array<string,IdentityAttributeSink> owner => sink */
    private static array $sinks = [];

    public static function source(string $owner, IdentityAttributeSource $source): void
    {
        try {
            $key = $source->key();
        } catch (Throwable $e) {
            Log::error('identity attributes: a source could not name its key, not registered', ['owner' => $owner, 'exception' => $e]);

            return;
        }

        if (in_array($key, self::RESERVED, true)) {
            throw new \LogicException("identity attribute '{$key}' belongs to the base (second registration by '{$owner}')");
        }
        $taken = self::$sources[$key]['owner'] ?? null;
        if ($taken !== null && $taken !== $owner) {
            throw new \LogicException("identity attribute '{$key}' is already registered by '{$taken}' (second registration by '{$owner}')");
        }
        self::$sources[$key] = ['owner' => $owner, 'source' => $source];
    }

    public static function sink(string $owner, IdentityAttributeSink $sink): void
    {
        self::$sinks[$owner] = $sink;
    }

    /** @return array<string,IdentityAttributeSink> */
    public static function sinks(): array
    {
        return self::$sinks;
    }

    public static function sendEnabled(): bool
    {
        return (string) \App\Helpers\Common::getSettingValue(self::SWITCH_KEY) === '1';
    }

    /** the map for a token; [] while sending is off here or at the receiver */
    public static function forToken(int $userId, ?IdentityAttributeSink $sink = null): array
    {
        $attrs = self::snapshot($userId, $sink);
        if ($attrs !== []) {
            // lets a later "reached 0 sessions" answer be read as "the user was still connecting", not "was never connected"
            try {
                Cache::put(self::mintedKey($userId), 1, 120);
            } catch (Throwable $e) {
                Log::warning('identity attributes: could not mark the token', ['user_id' => $userId, 'exception' => $e]);
            }
        }

        return $attrs;
    }

    /** the current state, validated; one read per source, however many keys the user has */
    public static function snapshot(int $userId, ?IdentityAttributeSink $sink = null): array
    {
        return self::collect($userId, $sink)['kept'];
    }

    /**
     * What the push job sends: the current map, and "" for every key of this server that has no value now. The engine MERGES what it is sent, and "" deletes
     * a key: without this a name or a picture that was emptied, or a key that left the map (it broke a limit now), would stay on the viewers' screens as it was.
     * The request keeps the limits too (the values first, then the deletions that still fit). [] while sending is off here or at the receiver, or the user is gone.
     *
     * @return array<string,string>
     */
    public static function pushPayload(int $userId, ?IdentityAttributeSink $sink = null): array
    {
        $read = self::collect($userId, $sink);
        if (! $read['found']) {
            return [];
        }

        $payload = $read['kept'];
        $bytes = self::bytes($payload);
        foreach (self::knownKeys() as $key) {
            if (array_key_exists($key, $payload)) {
                continue;
            }
            if (count($payload) >= self::MAX_KEYS || $bytes + strlen($key) > self::MAX_TOTAL_BYTES) {
                break;
            }
            $payload[$key] = '';
            $bytes += strlen($key);
        }

        return $payload;
    }

    /** @return list<string> the keys this server can send: the base ones, then the features' in the order they registered */
    private static function knownKeys(): array
    {
        return array_values(array_unique(array_merge(['name', 'avatar'], array_keys(self::$sources))));
    }

    /** @return array{kept:array<string,string>,found:bool} */
    private static function collect(int $userId, ?IdentityAttributeSink $sink): array
    {
        if (! self::sendEnabled() || ($sink !== null && ! $sink->isEnabled())) {
            return ['kept' => [], 'found' => false];
        }

        $found = false;
        $candidates = [];
        try {
            $user = User::query()->find($userId);
            if ($user !== null) {
                $found = true;
                // a name over the limit is cut at a character, not dropped: the viewers see the beginning of it
                $name = (string) $user->name;
                $candidates['name'] = strlen($name) > self::MAX_VALUE_BYTES ? mb_strcut($name, 0, self::MAX_VALUE_BYTES, 'UTF-8') : $name;
                $avatar = Avatar::of($user);
                if ($avatar !== null && $avatar !== '') {
                    $candidates['avatar'] = $avatar;
                }
            }
        } catch (Throwable $e) {
            Log::error('identity attributes: the base attributes could not be read', ['user_id' => $userId, 'exception' => $e]);
        }

        foreach (self::$sources as $key => $row) {
            try {
                $values = $row['source']->valuesFor([$userId]);
            } catch (Throwable $e) {
                Log::error('identity attributes: a source threw, its key is left out', ['key' => $key, 'owner' => $row['owner'], 'exception' => $e]);

                continue;
            }
            if (array_key_exists($userId, $values)) {
                $candidates[$key] = $values[$userId];
            }
        }

        return ['kept' => self::validate($candidates), 'found' => $found];
    }

    /**
     * @param array<array-key,mixed> $candidates
     * @return array<string,string>
     */
    public static function validate(array $candidates): array
    {
        $kept = [];
        foreach ($candidates as $key => $value) {
            $key = (string) $key;
            if (preg_match('/\A[a-z][a-z0-9_]{0,7}\z/D', $key) !== 1) {
                self::drop($key, 'invalid_key');
            } elseif (! is_string($value) || $value === '' || ! mb_check_encoding($value, 'UTF-8')) {
                self::drop($key, 'invalid_value');
            } elseif (strlen($value) > self::MAX_VALUE_BYTES) {
                self::drop($key, 'value_too_large');
            } else {
                $kept[$key] = $value;
            }
        }

        // what does not fit goes from the end: the base keys come first, then the features in the order they registered
        while (count($kept) > self::MAX_KEYS) {
            $key = array_key_last($kept);
            unset($kept[$key]);
            self::drop((string) $key, 'too_many_keys');
        }
        while ($kept !== [] && self::bytes($kept) > self::MAX_TOTAL_BYTES) {
            $key = array_key_last($kept);
            unset($kept[$key]);
            self::drop((string) $key, 'too_large');
        }

        return $kept;
    }

    /** call from the write that changed anything in the map of $userId; the push is scheduled after the commit; never throws */
    public static function changed(int $userId): void
    {
        try {
            AfterCommit::guarded(static function () use ($userId): void {
                if (! self::sendEnabled()) {
                    return;
                }
                if (! Cache::add(self::pendingKey($userId), 1, self::DEBOUNCE_SECONDS)) {
                    return;
                }
                PushIdentityAttributesJob::dispatch($userId)->delay(3);
            }, 'identity attributes: could not schedule the push', ['user_id' => $userId]);
        } catch (Throwable $e) {
            Log::error('identity attributes: changed() failed', ['user_id' => $userId, 'exception' => $e]);
        }
    }

    public static function pendingKey(int $userId): string
    {
        return "idattr:pending:{$userId}";
    }

    public static function mintedKey(int $userId): string
    {
        return "idattr:minted:{$userId}";
    }

    /** @param array<string,string> $attrs */
    private static function bytes(array $attrs): int
    {
        $n = 0;
        foreach ($attrs as $k => $v) {
            $n += strlen((string) $k) + strlen($v);
        }

        return $n;
    }

    private static function drop(string $key, string $why): void
    {
        Log::error('identity attributes: dropped before sending', ['key' => substr($key, 0, 32), 'why' => $why]);
    }
}
