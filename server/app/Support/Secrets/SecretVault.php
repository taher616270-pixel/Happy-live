<?php

namespace App\Support\Secrets;

use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Log;

/**
 * Encrypts and decrypts the secrets of the settings table.
 *
 * Envelope: `enc:v1:` + Encrypter::encryptString("<settings key>\0<value>") (AES-256-GCM, SECRETS_KEY). The key name sits inside the ciphertext,
 * so a cipher copied from one row to another (an attacker with write access to the table) does not open there: the read checks the name.
 *
 * Reading never throws and never hands back the ciphertext: a value that cannot be opened (wrong key, cut payload, another row's cipher) is
 * null, and the key name (never the value) is logged once in ten minutes. A plain text value is read as it is (phase 1 reads both forms).
 */
final class SecretVault
{
    public const PREFIX = 'enc:v1:';

    private const LOG_EVERY = 600;

    /** @var array<string, int> key => when it was last logged */
    private static array $logged = [];

    private static ?Encrypter $encrypter = null;

    private static ?string $builtFor = null;

    public static function isEnvelope(mixed $value): bool
    {
        return is_string($value) && str_starts_with($value, self::PREFIX);
    }

    /** a value is written as an envelope: not blank, not the untouched-box placeholder, not already an envelope */
    public static function needsEncrypting(mixed $value): bool
    {
        return is_string($value)
            && trim($value) !== ''
            && $value !== \App\Support\SettingsGuard::SECRET_PLACEHOLDER
            && ! self::isEnvelope($value);
    }

    /** @throws \RuntimeException when there is no key to encrypt with (production without SECRETS_KEY) */
    public static function encrypt(string $key, string $value): string
    {
        return self::PREFIX . self::encrypter()->encryptString(strtolower($key) . "\0" . $value);
    }

    /**
     * @param ?string $key the row's key. Without it nothing opens: the name inside the envelope is what is checked, so a value read alone
     *                     (select/pluck of the one column) could be a cipher moved from another row.
     * @return ?string the secret, or null when it cannot be opened
     */
    public static function decrypt(?string $key, string $envelope): ?string
    {
        if (! self::isEnvelope($envelope)) {
            return $envelope;
        }
        if ($key === null) {
            self::unreadable(null);

            return null;
        }

        try {
            $plain = self::encrypter()->decryptString(substr($envelope, strlen(self::PREFIX)));
        } catch (\Throwable) {
            self::unreadable($key);

            return null;
        }

        $at = strpos($plain, "\0");
        if ($at === false || ! hash_equals(strtolower($key), substr($plain, 0, $at))) {
            self::unreadable($key);

            return null;
        }

        return substr($plain, $at + 1);
    }

    /**
     * A stored value as the code reads it. Plain text is read as it is. An envelope is opened with the name of its row, whether or not the key is
     * declared at that moment; one that does not open, or comes with no name, reads null.
     */
    public static function reveal(?string $key, mixed $stored): mixed
    {
        if (! self::isEnvelope($stored)) {
            return $stored;
        }

        // an envelope is opened with the name of its row and is never handed back as text: not even when the key is not declared yet (a provider that
        // has not run, a module that is switched off) - that reads null, not the ciphertext taken for the secret
        return self::decrypt($key, $stored);
    }

    /** the keys in use, newest first: SECRETS_KEY, then SECRETS_PREVIOUS_KEYS */
    private static function encrypter(): Encrypter
    {
        $signature = json_encode([config('secrets.key'), config('secrets.previous_keys'), config('app.key'), (bool) config('secrets.derive_from_app_key')]);
        if (self::$encrypter !== null && self::$builtFor === $signature) {
            return self::$encrypter;
        }

        $keys = [];
        $current = config('secrets.key');
        if (is_string($current) && trim($current) !== '') {
            $keys[] = self::decodeKey($current);
        } elseif (config('secrets.derive_from_app_key') && app()->environment(['local', 'testing'])) {
            // asked for explicitly (a local install, the tests): a key derived from APP_KEY, never the APP_KEY itself
            $app = (string) config('app.key');
            $app = str_starts_with($app, 'base64:') ? (string) base64_decode(substr($app, 7), true) : $app;
            $keys[] = hash_hkdf('sha256', $app === '' ? 'meow-no-app-key' : $app, 32, 'meow.secrets.v1');
        } else {
            throw new \RuntimeException('SECRETS_KEY is not set: nothing is encrypted or opened without its own key (SECRETS_DERIVE_FROM_APP_KEY=true derives one from APP_KEY, in local and testing only)');
        }
        foreach (array_filter(array_map('trim', explode(',', (string) config('secrets.previous_keys')))) as $previous) {
            $keys[] = self::decodeKey($previous);
        }

        $encrypter = new Encrypter(array_shift($keys), 'aes-256-gcm');
        if ($keys !== []) {
            $encrypter->previousKeys($keys);
        }
        self::$builtFor = $signature;

        return self::$encrypter = $encrypter;
    }

    /** @throws \RuntimeException when a key is not base64 of 32 bytes (the boot calls it: a wrong key stops the server at start, not at the first save) */
    public static function checkKey(string $key): void
    {
        self::decodeKey($key);
    }

    private static function decodeKey(string $key): string
    {
        $raw = base64_decode(str_starts_with($key, 'base64:') ? substr($key, 7) : $key, true);
        if ($raw === false || strlen($raw) !== 32) {
            throw new \RuntimeException('SECRETS_KEY must be base64 of 32 bytes (openssl rand -base64 32)');
        }

        return $raw;
    }

    private static function unreadable(?string $key): void
    {
        $name = $key === null ? '(value read alone)' : strtolower($key);
        $now = time();
        if (isset(self::$logged[$name]) && $now - self::$logged[$name] < self::LOG_EVERY) {
            return;
        }
        self::$logged[$name] = $now;
        Log::warning('A secret setting cannot be opened: its envelope does not match SECRETS_KEY (or is cut, or belongs to another key). It reads as empty.', ['key' => $name]);
    }

    /** the key and the log memo are per process: a test starts clean */
    public static function flush(): void
    {
        self::$encrypter = null;
        self::$builtFor = null;
        self::$logged = [];
    }
}
