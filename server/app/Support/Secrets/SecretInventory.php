<?php

namespace App\Support\Secrets;

/**
 * The inventory of the secrets of the project (adam's review, 11-09) and what is still undeclared: the vault encrypts only the keys a feature.json
 * declares in slots.data.secrets, so a server that turns the encryption on while a secret of this list is undeclared would keep it in the clear.
 * Production refuses that (the boot, secrets:encrypt --apply) until the list of the undeclared is empty.
 */
final class SecretInventory
{
    /** module folder => the settings keys that hold a secret (not the identifiers: twilio_account_sid, firebase project ids, the public utd_stream app_key) */
    public const SETTINGS = [
        'PaymentStripe' => ['stripe_secret_key', 'stripe_test_secret_key', 'stripe_webhook_secret'],
        'PaymentPayPal' => ['paypal_client_secret'],
        'PaymentOpay' => ['opay_secret_key'],
        'PaymentCashFree' => ['cashfree_secret_key'],
        'PaymentCodapay' => ['codapay_api_key'],
        'PaymentNowPayments' => ['nowpayments_api_key', 'nowpayments_ipn_secret'],
        'PaymentGooglePlay' => ['google_pay_service_account'],
        'LoginPhone' => ['twilio_auth_token', 'whatsapp_access_token'],
        'LoginFacebook' => ['facebook_app_secret'],
        'LoginSnapchat' => ['snapchat_client_secret'],
        'LoginTiktok' => ['tiktok_client_secret'],
        'LoginX' => ['x_client_secret'],
        'RoomCinema' => ['youtube_api_key'],
        'Live' => ['live.utd_stream.server_secret', 'live.utd_stream.callback_secret'],
        'VoiceRooms' => ['voice_rooms.utd_stream.server_secret', 'voice_rooms.utd_stream.callback_secret'],
    ];

    /** module folder => table.column of a secret that is not in the settings table */
    public const COLUMNS = [
        'GamesUtd' => ['game_provider_settings.app_key'],
    ];

    /**
     * Keys the code marks as secret in the panel that are identifiers or the base's own, so they are not in the inventory
     * (decided by the owner/salim 11-09: account sids, public app ids; the base keeps its own list in SecretKeys).
     */
    public const MARKED_BUT_NOT_SECRET = ['twilio_account_sid', 'firebase_web_api_key'];

    /** @var string|null the Modules folder to read instead of the project's (a test) */
    private static ?string $modulesPath = null;

    public static function useModulesPath(?string $path): void
    {
        self::$modulesPath = $path;
    }

    /** @var string|null the cache file to use instead of bootstrap/cache/secrets-undeclared.json (a test) */
    private static ?string $cacheFile = null;

    public static function useCacheFile(?string $path): void
    {
        self::$cacheFile = $path;
    }

    private static function cacheFile(): string
    {
        return self::$cacheFile ?? base_path('bootstrap/cache/secrets-undeclared.json');
    }

    /**
     * What the verdict depends on, read from the disk: for each module of the inventory, whether its folder is there and the hash of the content of
     * its feature.json, and the inventory itself. The content, not the stat: a file edited to the same size with its mtime put back (touch) is still
     * a different file, and on Windows the ctime is the creation time. The files are few and small and the page cache serves them. A feature that is
     * installed, upgraded, removed or edited changes it, with or without feature:clear.
     */
    private static function fingerprint(): string
    {
        $modulesPath = self::$modulesPath ?? base_path('Modules');
        $parts = [json_encode([self::SETTINGS, self::COLUMNS])];
        $modules = array_unique(array_merge(array_keys(self::SETTINGS), array_keys(self::COLUMNS)));
        sort($modules);
        clearstatcache();
        foreach ($modules as $module) {
            $manifest = "{$modulesPath}/{$module}/feature.json";
            $parts[] = $module . ':' . (is_dir("{$modulesPath}/{$module}") ? (is_file($manifest) ? (string) hash_file('sha256', $manifest) : 'no-manifest') : 'absent');
        }

        return hash('sha256', implode("|", $parts));
    }

    /**
     * [undeclared()] with a verdict kept in bootstrap/cache: the boot asks on every request, and reading the sixteen feature.json of the inventory
     * each time is not free on php-fpm. Only a clean verdict ("nothing undeclared") is kept, and only together with the fingerprint of the files it
     * was read from: a kept verdict that does not match the disk now, or is not what this method wrote, is not believed. A refusal is never kept
     * (a server that refuses must be able to run feature:clear and fix it). feature:clear, the installer, the remover, the upgrade and
     * feature:cache remove it as well; the deploy-time command secrets:encrypt reads the files fresh.
     *
     * @return array<string, list<string>>
     */
    public static function undeclaredCached(): array
    {
        $file = self::cacheFile();
        $fingerprint = self::fingerprint();
        if (is_file($file)) {
            $frozen = json_decode((string) file_get_contents($file), true);
            if (is_array($frozen) && ($frozen['fingerprint'] ?? null) === $fingerprint && ($frozen['undeclared'] ?? null) === []) {
                return [];
            }
        }
        $missing = self::undeclared();
        if ($missing === [] && is_dir(dirname($file))) {
            @file_put_contents($file, json_encode(['fingerprint' => $fingerprint, 'undeclared' => []]), LOCK_EX);
        } elseif (is_file($file)) {
            @unlink($file);
        }

        return $missing;
    }

    public static function clearCache(): bool
    {
        $file = self::cacheFile();

        return is_file($file) && @unlink($file);
    }

    /**
     * @return array<string, list<string>> module => the inventory pairs its feature.json does not declare. A module folder that exists with no
     *                                     feature.json declares nothing; a module that is not in the tree says nothing.
     */
    public static function undeclared(?string $modulesPath = null): array
    {
        $modulesPath ??= self::$modulesPath ?? base_path('Modules');
        $missing = [];
        foreach ([self::SETTINGS, self::COLUMNS] as $inventory) {
            foreach ($inventory as $module => $keys) {
                if (! is_dir("{$modulesPath}/{$module}")) {
                    continue;
                }
                $declared = self::declaredBy("{$modulesPath}/{$module}/feature.json");
                foreach ($keys as $key) {
                    if (! isset($declared[strtolower($key)])) {
                        $missing[$module][] = $key;
                    }
                }
            }
        }
        ksort($missing);

        return $missing;
    }

    /** @return array<string, true> "key" and "table.column" of slots.data.secrets, lower case */
    public static function declaredBy(string $featureJson): array
    {
        $m = is_file($featureJson) ? json_decode((string) file_get_contents($featureJson), true) : null;
        $s = is_array($m) ? ($m['slots']['data']['secrets'] ?? []) : [];
        $out = [];
        foreach ((array) ($s['settings'] ?? []) as $key) {
            $out[strtolower((string) $key)] = true;
        }
        foreach ((array) ($s['columns'] ?? []) as $c) {
            $out[strtolower((string) ($c['table'] ?? '') . '.' . (string) ($c['column'] ?? ''))] = true;
        }

        return $out;
    }

    /**
     * @return array<string, list<string>> module => the settings keys its code marks as secret: SettingsGuard::secrets('x', ['a', 'b']) and a panel field
     *                                     with 'key' => 'a' ... 'secret' => true (literals only)
     */
    public static function markedInCode(?string $modulesPath = null): array
    {
        $modulesPath ??= base_path('Modules');
        $found = [];
        foreach (glob("{$modulesPath}/*", GLOB_ONLYDIR) ?: [] as $dir) {
            $module = basename($dir);
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                $path = str_replace(DIRECTORY_SEPARATOR, '/', $file->getPathname());
                if ($file->getExtension() !== 'php' || preg_match('#/(Tests|vendor|node_modules|market)/#', $path)) {
                    continue;
                }
                $src = (string) file_get_contents($path);
                if (preg_match_all('/SettingsGuard::secrets\(\s*[^,]+,\s*\[([^\]]*)\]/s', $src, $m)) {
                    foreach ($m[1] as $list) {
                        if (preg_match_all('/[\x27"]([A-Za-z0-9_.\-]+)[\x27"]/', $list, $k)) {
                            $found[$module] ??= [];
                            array_push($found[$module], ...array_map('strtolower', $k[1]));
                        }
                    }
                }
                if (preg_match_all('/[\x27"]secret[\x27"]\s*=>\s*true/', $src, $m, PREG_OFFSET_CAPTURE)) {
                    foreach ($m[0] as [, $off]) {
                        $before = substr($src, max(0, $off - 400), min($off, 400));
                        if (preg_match_all('/[\x27"]key[\x27"]\s*=>\s*[\x27"]([A-Za-z0-9_.\-]+)[\x27"]/', $before, $k) && $k[1] !== []) {
                            $found[$module][] = strtolower(end($k[1]));
                        }
                    }
                }
            }
            if (isset($found[$module])) {
                $found[$module] = array_values(array_unique($found[$module]));
            }
        }
        ksort($found);

        return $found;
    }
}
