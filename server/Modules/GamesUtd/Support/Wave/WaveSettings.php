<?php

declare(strict_types=1);

namespace Modules\GamesUtd\Support\Wave;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Modules\GamesUtd\Support\Studios\StudioAddresses;
use Modules\GamesUtd\Support\Studios\StudioNumbers;

/**
 * The settings of the second studio: its environment (test or prod), the provider's key for each, the secret that
 * signs its game tokens, and the limits. One encrypted JSON document in f_games_utd__studios.settings; nothing of it
 * reaches a page, a log or an answer.
 *
 * The signing secret is made on this server the first time it is needed and never leaves it.
 */
final class WaveSettings
{
    public const CODE = 'wave';

    /** The life of a token; the app asks for a new one (a new launch) before it ends. */
    public const TOKEN_MINUTES = 30;

    /**
     * The default limits, in coins, until the admin changes them. They are low on purpose: a held win can still be
     * paid by hand.
     *
     * The first four are per player. The studio_* ones cover ALL players of the studio, in the last hour and in the
     * day (from 00:00 GMT), measured as wins (paid or held) minus bets: past `hold` every new win is held, past
     * `block` the studio goes into FULL HOLD until an admin lifts it.
     */
    public const DEFAULT_CAPS = [
        'max_single_win' => 1000000,
        'max_net_win_per_day' => 3000000,
        'rate_per_minute' => 120,
        'win_without_bet_minutes' => 10,
        'studio_hold_hour' => 3000000,
        'studio_block_hour' => 9000000,
        'studio_hold_day' => 10000000,
        'studio_block_day' => 30000000,
    ];

    /** The (hold, block) pair of each window. A block below its hold is refused. */
    private const WINDOW_PAIRS = [['studio_hold_hour', 'studio_block_hour'], ['studio_hold_day', 'studio_block_day']];

    private const HEADER_PATTERN = '/^[A-Za-z][A-Za-z0-9-]{0,63}$/D';

    private const KEY_PATTERN = '/^[A-Za-z0-9_-]{6,64}$/D';

    /** @return array<string,mixed> */
    private static function document(): array
    {
        $raw = StudioNumbers::settingsDocument(self::CODE);
        if ($raw === null) {
            return [];
        }
        try {
            $data = json_decode(Crypt::decryptString($raw), true);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('The saved settings of a games studio cannot be read, so it counts as closed. Was APP_KEY changed?', \App\Support\FailureForLog::of($e));

            return [];
        }

        return is_array($data) ? $data : [];
    }

    /** @param array<string,mixed> $doc */
    private static function store(array $doc): void
    {
        StudioNumbers::saveSettingsDocument(self::CODE, Crypt::encryptString((string) json_encode($doc)));
    }

    /** A test server is the one whose host is named in GAMES_UTD_TEST_HOST; none is by default. */
    public static function serverIsInternalTest(): bool
    {
        $test = strtolower(trim((string) config('games_utd.test_host')));

        return $test !== '' && strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST)) === $test;
    }

    /** 'test' or 'prod'; a test server is always 'test'. */
    public static function env(): string
    {
        if (self::serverIsInternalTest()) {
            return 'test';
        }

        return (self::document()['env'] ?? 'test') === 'prod' ? 'prod' : 'test';
    }

    public static function appKey(?string $env = null): ?string
    {
        $env ??= self::env();
        $key = self::document()[$env === 'prod' ? 'prod_app_key' : 'test_app_key'] ?? null;

        return is_string($key) && preg_match(self::KEY_PATTERN, $key) === 1 ? $key : null;
    }

    /** The key of the current environment: the launch link carries it, and the studio is closed without it. */
    public static function activeAppKey(): ?string
    {
        return self::appKey(self::env());
    }

    /** For the panel: which keys are saved, never the keys. */
    public static function status(): array
    {
        return [
            'env' => self::env(),
            'test_key_saved' => self::appKey('test') !== null,
            'prod_key_saved' => self::appKey('prod') !== null,
            'internal_test' => self::serverIsInternalTest(),
            'caps' => self::caps(),
            'source' => self::source(),
            'full_hold' => self::fullHold(),
        ];
    }

    /**
     * Where a call may come from. Both checks are off by default, and the studio opens only with one of them set
     * (WaveSourceGuard). `enforce` with an empty list refuses EVERY call. A saved local address, or a saved secret that
     * is an app key, counts as not saved: an older version accepted both.
     * `body_header` names the header of the body signature; its secret is never returned, only whether one is saved.
     *
     * @return array{enforce:bool,allowed_ips:list<string>,body_signed:bool,body_header:string}
     */
    public static function source(): array
    {
        $doc = self::document();
        $ips = array_values(array_filter(
            is_array($doc['allowed_ips'] ?? null) ? $doc['allowed_ips'] : [],
            fn ($ip): bool => is_string($ip) && ! StudioAddresses::isLocal($ip),
        ));

        return [
            'enforce' => ($doc['enforce_source'] ?? false) === true,
            'allowed_ips' => $ips,
            'body_signed' => self::bodySecret() !== null,
            'body_header' => is_string($doc['body_header'] ?? null) ? $doc['body_header'] : '',
        ];
    }

    /**
     * FULL HOLD: every new win is held for the admin while play goes on. Only an admin lifts it (`liftFullHold`).
     * `lifted_at` is when that last happened, and the block counts again from then; `lifted_by` is who did it.
     *
     * @return array{on:bool,reason:?string,since:?int,lifted_at:?int,lifted_by:?int}
     */
    public static function fullHold(): array
    {
        $doc = self::document();
        $hold = is_array($doc['full_hold'] ?? null) ? $doc['full_hold'] : null;
        $lift = is_array($doc['full_hold_lifted'] ?? null) ? $doc['full_hold_lifted'] : [];

        return [
            'on' => $hold !== null,
            'reason' => is_string($hold['reason'] ?? null) ? $hold['reason'] : null,
            'since' => is_int($hold['at'] ?? null) ? $hold['at'] : null,
            'lifted_at' => is_int($lift['at'] ?? null) ? $lift['at'] : null,
            'lifted_by' => is_int($lift['by'] ?? null) ? $lift['by'] : null,
        ];
    }

    /** @return bool true when this call is the one that put the studio in full hold (a second call at once finds it on and changes nothing) */
    public static function putInFullHold(string $reason): bool
    {
        $changed = DB::transaction(function () use ($reason): bool {
            self::lockRow();
            $doc = self::document();
            if (isset($doc['full_hold'])) {
                return false;
            }
            $doc['full_hold'] = ['reason' => $reason, 'at' => now()->getTimestamp()];
            self::store($doc);

            return true;
        });
        StudioNumbers::forgetState(self::CODE);

        return $changed;
    }

    /** @return bool false when it was not on (nothing is written) */
    public static function liftFullHold(int $adminId): bool
    {
        $changed = DB::transaction(function () use ($adminId): bool {
            self::lockRow();
            $doc = self::document();
            if (! isset($doc['full_hold'])) {
                return false;
            }
            unset($doc['full_hold']);
            $doc['full_hold_lifted'] = ['at' => now()->getTimestamp(), 'by' => $adminId];
            self::store($doc);

            return true;
        });
        StudioNumbers::forgetState(self::CODE);

        return $changed;
    }

    /** The limits, and the full hold as a function the wallet calls after it has locked the studio's row. */
    public static function walletCaps(): array
    {
        return self::caps() + ['full_hold_state' => static function (): array {
            $hold = self::fullHold();

            return ['full_hold' => $hold['on'], 'full_hold_lifted_at' => $hold['lifted_at']];
        }];
    }

    /** The secret of the body signature: saved = every call must carry one. */
    public static function bodySecret(): ?string
    {
        $doc = self::document();
        $secret = $doc['body_secret'] ?? null;

        return is_string($secret) && strlen($secret) >= 16 && ! self::secretIsAnAppKey($doc) ? $secret : null;
    }

    /** An app key goes out in every launch link, so it cannot sign the studio's calls. */
    private static function secretIsAnAppKey(array $doc): bool
    {
        return in_array($doc['body_secret'] ?? false, [$doc['test_app_key'] ?? null, $doc['prod_app_key'] ?? null], true);
    }

    /** @return array{max_single_win:int,max_net_win_per_day:int,rate_per_minute:int,win_without_bet_minutes:int,studio_hold_hour:int,studio_block_hour:int,studio_hold_day:int,studio_block_day:int} */
    public static function caps(): array
    {
        $saved = self::document()['caps'] ?? [];
        $caps = [];
        foreach (self::DEFAULT_CAPS as $name => $default) {
            $value = is_array($saved) ? ($saved[$name] ?? null) : null;
            $caps[$name] = is_int($value) && $value >= 1 ? $value : $default;
        }

        return $caps;
    }

    /**
     * The signing secret, made on the first call and kept. The row is locked while it is made, so two first calls
     * keep one secret.
     */
    public static function secret(): string
    {
        $secret = self::document()['secret'] ?? null;
        if (is_string($secret) && strlen($secret) >= 32) {
            return $secret;
        }

        return DB::transaction(function (): string {
            if (StudioNumbers::row(self::CODE) !== null) {
                DB::table('f_games_utd__studios')->where('provider_code', self::CODE)->lockForUpdate()->first();
            }
            $doc = self::document();
            if (is_string($doc['secret'] ?? null) && strlen($doc['secret']) >= 32) {
                return $doc['secret'];
            }
            $doc['secret'] = bin2hex(random_bytes(32));
            self::store($doc);

            return $doc['secret'];
        });
    }

    /** A new secret ends every token made with the old one. */
    public static function rotateSecret(): void
    {
        DB::transaction(function (): void {
            self::lockRow();
            $doc = self::document();
            $doc['secret'] = bin2hex(random_bytes(32));
            self::store($doc);
        });
        StudioNumbers::forgetState(self::CODE);
        (new \Modules\GamesUtd\Services\Wave\WaveTokenService())->closeAll();
    }

    /**
     * Holds the studio's row while its settings are read, changed and written, so two saves never overwrite each
     * other.
     */
    private static function lockRow(): void
    {
        if (StudioNumbers::row(self::CODE) !== null) {
            DB::table('f_games_utd__studios')->where('provider_code', self::CODE)->lockForUpdate()->first();
        }
    }

    /**
     * Saves what the panel sent, all of it or nothing, with the studio's row locked. An empty key keeps the saved
     * one. The production key is refused on a test server, and the two keys must differ. Every limit is a whole
     * number above zero, and a block is never below its hold.
     *
     * @param array{env?:mixed,test_app_key?:mixed,prod_app_key?:mixed,caps?:mixed,allowed_ips?:mixed,enforce_source?:mixed,body_secret?:mixed,body_secret_clear?:mixed,body_header?:mixed,saved_from?:mixed} $input `saved_from` = the address of the admin, refused inside the list
     * @throws InvalidArgumentException a message key the panel shows
     */
    public static function save(array $input): void
    {
        DB::transaction(function () use ($input): void {
            self::lockRow();
            self::apply($input);
        });
        StudioNumbers::forgetState(self::CODE); // after the commit, so a reader inside the transaction does not cache the old document
    }

    /** @param array<string,mixed> $input */
    private static function apply(array $input): void
    {
        $doc = self::document();
        if (self::secretIsAnAppKey($doc)) {
            unset($doc['body_secret'], $doc['body_header']); // saved by an older version; it must not stop this save
        }

        $env = $input['env'] ?? ($doc['env'] ?? 'test');
        if (! in_array($env, ['test', 'prod'], true)) {
            throw new InvalidArgumentException('The environment must be test or prod.');
        }

        foreach (['test_app_key', 'prod_app_key'] as $field) {
            $value = $input[$field] ?? null;
            if ($value === null || $value === '') {
                continue;
            }
            if (! is_string($value) || preg_match(self::KEY_PATTERN, $value) !== 1) {
                throw new InvalidArgumentException('The key is not in the shape the provider gives.');
            }
            $doc[$field] = $value;
        }

        if (self::serverIsInternalTest() && ($env === 'prod' || isset($input['prod_app_key']) && $input['prod_app_key'] !== '')) {
            throw new InvalidArgumentException('The production key is not accepted on a test server.');
        }
        if (isset($doc['test_app_key'], $doc['prod_app_key']) && hash_equals((string) $doc['test_app_key'], (string) $doc['prod_app_key'])) {
            throw new InvalidArgumentException('The test key and the production key must be different.');
        }
        $doc['env'] = $env;

        if (isset($input['caps']) && is_array($input['caps'])) {
            $caps = is_array($doc['caps'] ?? null) ? $doc['caps'] : [];
            foreach (array_keys(self::DEFAULT_CAPS) as $name) {
                $value = $input['caps'][$name] ?? null;
                if ($value === null || $value === '') {
                    continue;
                }
                if (! is_numeric($value) || (int) $value < 1 || (string) (int) $value !== trim((string) $value)) {
                    throw new InvalidArgumentException('A limit must be a whole number above zero.');
                }
                $caps[$name] = (int) $value;
            }
            foreach (self::WINDOW_PAIRS as [$hold, $block]) {
                if (($caps[$block] ?? self::DEFAULT_CAPS[$block]) < ($caps[$hold] ?? self::DEFAULT_CAPS[$hold])) {
                    throw new InvalidArgumentException('The blocking limit must not be below the holding limit.');
                }
            }
            $doc['caps'] = $caps;
        }

        if (array_key_exists('allowed_ips', $input) && $input['allowed_ips'] !== null) {
            $doc['allowed_ips'] = StudioAddresses::clean($input['allowed_ips'], is_string($input['saved_from'] ?? null) ? $input['saved_from'] : null);
        }
        if (array_key_exists('enforce_source', $input) && $input['enforce_source'] !== null) {
            $doc['enforce_source'] = filter_var($input['enforce_source'], FILTER_VALIDATE_BOOLEAN);
        }

        $header = $input['body_header'] ?? null;
        if (is_string($header) && $header !== '') {
            if (preg_match(self::HEADER_PATTERN, $header) !== 1) {
                throw new InvalidArgumentException('The header name is not valid.');
            }
            $doc['body_header'] = $header;
        }
        $secret = $input['body_secret'] ?? null;
        if ($secret !== null && $secret !== '') {
            if (! is_string($secret) || preg_match('/^[\x21-\x7E]{16,128}$/D', $secret) !== 1) {
                throw new InvalidArgumentException('The signing secret must be 16 to 128 characters with no spaces.');
            }
            $doc['body_secret'] = $secret;
        }
        if (filter_var($input['body_secret_clear'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            unset($doc['body_secret'], $doc['body_header']);
        }
        if (self::secretIsAnAppKey($doc)) {
            throw new InvalidArgumentException('The signing secret must be different from the app keys. Ask the studio for a secret of its own.');
        }
        if (isset($doc['body_secret']) && ! isset($doc['body_header'])) {
            throw new InvalidArgumentException('Name the header the signature comes in.');
        }

        if (! is_string($doc['secret'] ?? null) || strlen($doc['secret']) < 32) {
            $doc['secret'] = bin2hex(random_bytes(32));
        }

        self::store($doc);
    }
}
