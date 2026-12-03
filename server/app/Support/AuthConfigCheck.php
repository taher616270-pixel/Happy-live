<?php

namespace App\Support;

use App\Helpers\Common;

/**
 * Read-only inventory of the sign-in configuration of THIS install, for
 * appgo:auth-check (run after every deploy).
 *
 * Each installed sign-in add-on registers one row (register()) that answers one
 * question: is the setting the server needs to accept that sign-in there? A row
 * reads exactly what the login code reads, so a pass here means the login code
 * will not answer "... sign-in is not configured". The base itself has no
 * provider to check: with no add-on installed there are no rows.
 *
 * It never returns a value, only key names and a status: a check that printed
 * a provider token would put it in every deploy log.
 *
 * The caller says which optional providers this client ships (--require): a row
 * fails only for a provider listed there, otherwise a blank one is reported as
 * optional, never as a failure.
 */
final class AuthConfigCheck
{
    /** @var list<callable(): array{provider: string, status: string, keys: list<string>, note: string}> rows an installed sign-in add-on adds, each given the providers this client ships */
    private static array $extra = [];

    /** an add-on says how to read its own row; run() appends it after the base's providers */
    public static function register(callable $row): void
    {
        // a provider boots once per application instance (every test boots its own): the same row is never listed twice
        if (! in_array($row, self::$extra, true)) {
            self::$extra[] = $row;
        }
    }

    public const OK = 'ok';
    public const MISSING = 'missing';   // required and not configured: fails the check
    public const OPTIONAL = 'optional'; // not configured, and not required for this client
    public const OFF = 'off';           // the provider is switched off on this install

    /**
     * @param  list<string>  $require extra providers this client ships: provider names a sign-in add-on registered
     * @return list<array{provider: string, status: string, keys: list<string>, note: string}>
     */
    public static function run(array $require = []): array
    {
        $require = array_map('strtolower', array_map('trim', $require));

        return [
            ...array_map(fn (callable $row): array => $row($require), self::$extra),
        ];
    }

    /** @param  list<array{status: string}>  $rows */
    public static function failed(array $rows): bool
    {
        foreach ($rows as $row) {
            if ($row['status'] === self::MISSING) {
                return true;
            }
        }

        return false;
    }

    public static function filled($value): bool
    {
        return $value !== null && trim((string) $value) !== '';
    }

    public static function setting(string $key): bool
    {
        return self::filled(Common::getSettingValue($key));
    }

    /** a key-checked provider row; a blank key is a failure only when the caller says this client ships the provider */
    public static function keyed(string $provider, array $keys, callable $read, bool $required): array
    {
        if (self::filled($read())) {
            return ['provider' => $provider, 'status' => self::OK, 'keys' => [], 'note' => ''];
        }

        return [
            'provider' => $provider,
            'status' => $required ? self::MISSING : self::OPTIONAL,
            'keys' => $keys,
            'note' => $required ? 'listed as shipped by this client' : 'not set; only needed if this client ships ' . $provider . ' sign-in',
        ];
    }
}
