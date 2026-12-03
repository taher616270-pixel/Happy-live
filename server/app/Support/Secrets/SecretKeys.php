<?php

namespace App\Support\Secrets;

/**
 * The one list of the settings keys that hold a secret. Three sources feed it, so a key is named once whoever reads it:
 *  - the base's own (SettingsGuard::BASE_SECRETS, the sign-in provider secrets the base keeps);
 *  - every enabled feature's feature.json (slots.data.secrets.settings), read before any provider boots;
 *  - SettingsGuard::secrets(), which routes here (a feature that has not moved its declaration to feature.json yet).
 *
 * RETIRED holds the keys of payment add-ons the project no longer ships: their rows can still sit on an old server and stay secret.
 * Keys are compared lowercase (settings.key is case-insensitive in MySQL; SettingsGuard::KEY_PATTERN keeps the spellings to one).
 */
final class SecretKeys
{
    /** the base's own secrets */
    public const BASE = ['pusher_secret', 'pusher_encryption_master_key'];

    /** secret keys of payment add-ons that were removed (PaymentGateways 2026_11_03_100000) */
    public const RETIRED = ['paytabs_server_key', 'paysky_api_key', 'zinipay_api_key'];

    /** @var array<string, list<string>> owner => keys declared from code */
    private static array $declared = [];

    /** @var list<string>|null the keys of the enabled features' feature.json, read once */
    private static ?array $manifests = null;

    /** @var list<array>|null the manifests to read instead of the registry's (a test) */
    private static ?array $source = null;

    /**
     * @param list<string> $keys
     */
    public static function declare(string $owner, array $keys): void
    {
        self::$declared[$owner] = array_values(array_unique(array_map('strtolower', $keys)));
    }

    /** @return list<string> every secret settings key, lowercase */
    public static function all(): array
    {
        return array_values(array_unique(array_merge(self::BASE, self::RETIRED, self::manifestKeys(), ...array_values(self::$declared))));
    }

    public static function isSecret(string $key): bool
    {
        return in_array(strtolower($key), self::all(), true);
    }

    /** @return list<string> the keys the enabled features declare in feature.json */
    public static function manifestKeys(): array
    {
        if (self::$manifests !== null) {
            return self::$manifests;
        }

        $keys = [];
        try {
            foreach (self::$source ?? \App\Features\FeatureRegistry::make()->all() as $manifest) {
                foreach ((array) ($manifest['slots']['data']['secrets']['settings'] ?? []) as $key) {
                    if (is_string($key) && $key !== '') {
                        $keys[] = strtolower($key);
                    }
                }
            }
        } catch (\Throwable) {
            // a registry that cannot be read (asked too early, a broken feature.json) leaves the base's own list for now and is asked again
            return [];
        }

        return self::$manifests = array_values(array_unique($keys));
    }

    /** @param list<array>|null $manifests tests only */
    public static function useManifests(?array $manifests): void
    {
        self::$source = $manifests;
        self::$manifests = null;
    }

    /** the lists are read once per process: a test (or a module switched on later) starts clean */
    public static function flush(): void
    {
        self::$declared = [];
        self::$manifests = null;
        self::$source = null;
    }
}
