<?php

declare(strict_types=1);

namespace App\Features;

/**
 * The signature a first-party module carries (Modules/X/signature.json, outside the content hash): the folder, the content
 * hash, the version, the release ledger, and an Ed25519 signature over all of it. The base only holds the PUBLIC key
 * (app/Features/signing.pub); the private one lives outside the repository (FEATURE_SIGNING_KEY names its file), so nobody
 * who has the code can make a module that verifies. Checking is local: no network.
 */
final class ReleaseSignature
{
    public const FILE = 'signature.json';

    private const DOMAIN = "appgo-feature-signature-v1\n";

    /** test seam: the retired-keys file read instead of app/Features/signing-retired.pub */
    public static ?string $retiredFile = null;

    /** the bytes that are signed: every field except the signature, in a fixed order */
    public static function payload(array $d): string
    {
        $fields = [
            'slug' => $d['slug'] ?? null,
            'module' => $d['module'] ?? null,
            'feature_version' => $d['feature_version'] ?? null,
            'sha256' => $d['sha256'] ?? null,
            'releases' => $d['releases'] ?? null,
            'changelog' => $d['changelog'] ?? null,
        ];
        // a signature that names its key signs the name too (stripping it breaks the signature); documents signed before key ids existed verify as they always did
        if (array_key_exists('key_id', $d)) {
            $fields['key_id'] = $d['key_id'];
        }

        return self::DOMAIN . json_encode($fields, JSON_UNESCAPED_SLASHES);
    }

    /** the short id of a public key (first 16 hex characters of its sha256): which key a signature was made with, for the day the key is rotated (docs/feature-signing-key-rotation.md) */
    public static function keyId(string $publicKey): string
    {
        return substr(hash('sha256', $publicKey), 0, 16);
    }

    /** @return array<string,mixed> the document to write: the fields plus the signature of $secretKey (base64 of the 64-byte sodium key) */
    public static function sign(string $slug, string $module, string $version, string $sha256, array $releases, array $changelog, #[\SensitiveParameter] string $secretKey): array
    {
        $sk = base64_decode(trim($secretKey), true);
        if ($sk === false || strlen($sk) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
            throw new ReleaseRefused('the signing key is not a valid Ed25519 secret key.');
        }
        $keyId = self::keyId(sodium_crypto_sign_publickey_from_secretkey($sk));
        $d = ['version' => 1, 'slug' => $slug, 'module' => $module, 'feature_version' => $version, 'sha256' => $sha256, 'releases' => (object) $releases, 'changelog' => (object) $changelog, 'key_id' => $keyId];
        $payload = self::payload(['slug' => $slug, 'module' => $module, 'feature_version' => $version, 'sha256' => $sha256, 'releases' => $releases, 'changelog' => $changelog, 'key_id' => $keyId]);
        $d['signature'] = base64_encode(sodium_crypto_sign_detached($payload, $sk));

        return $d;
    }

    /** the private key from the file FEATURE_SIGNING_KEY names, only when it is the pair of $publicKey; never echoed */
    public static function secretKeyFromEnv(string $publicKey): string
    {
        $path = (string) getenv('FEATURE_SIGNING_KEY');
        if ($path === '' || ! is_file($path)) {
            throw new ReleaseRefused('no signing key: set FEATURE_SIGNING_KEY to the file that holds the private key (kept outside the repository).');
        }
        return self::pairOf(trim((string) file_get_contents($path)), $publicKey);
    }

    /** the secret itself is a redacted parameter here, so no stack trace or log of a failure here can carry it */
    private static function pairOf(#[\SensitiveParameter] string $secret, string $publicKey): string
    {
        $sk = base64_decode($secret, true);
        if ($sk === false || strlen($sk) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES || ! hash_equals($publicKey, sodium_crypto_sign_publickey_from_secretkey($sk))) {
            throw new ReleaseRefused('the signing key in FEATURE_SIGNING_KEY is not the pair of app/Features/signing.pub.');
        }

        return $secret;
    }

    /** the raw 32-byte public key the base trusts (fail closed when the file is missing or not a key) */
    public static function publicKey(?string $file = null): string
    {
        $file ??= __DIR__ . '/signing.pub';
        $raw = is_file($file) ? base64_decode(trim((string) file_get_contents($file)), true) : false;
        if ($raw === false || strlen($raw) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
            throw new \RuntimeException("The signing public key {$file} is missing or malformed: refusing to continue (fail closed).");
        }

        return $raw;
    }

    /**
     * The public keys this base no longer signs with but still verifies (app/Features/signing-retired.pub, one base64 key per
     * line): a module signed before a key rotation stays valid until its next release, which is signed with the current key.
     * A signature that names its key (key_id) is matched against that retired key only; one from before key ids existed is tried
     * against every retired key. The secret of a retired key is never used again.
     *
     * @return list<string> raw 32-byte keys
     */
    public static function retiredPublicKeys(?string $file = null): array
    {
        $file ??= self::$retiredFile ?? __DIR__ . '/signing-retired.pub';
        if (! is_file($file)) {
            return [];
        }
        $keys = [];
        foreach (preg_split('/\R/', (string) file_get_contents($file)) ?: [] as $line) {
            $raw = base64_decode(trim($line), true);
            if ($raw !== false && strlen($raw) === SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
                $keys[] = $raw;
            }
        }

        return $keys;
    }

    /** $sig over $payload by the current key, or by the retired key the document names */
    private static function verifies(string $sig, string $payload, string $publicKey, ?string $keyId): bool
    {
        if (sodium_crypto_sign_verify_detached($sig, $payload, $publicKey)) {
            return true;
        }
        // a document that names a key is matched against that retired key only; one signed before key ids existed is tried against every retired key
        foreach (self::retiredPublicKeys() as $retired) {
            if (($keyId === null || self::keyId($retired) === $keyId) && sodium_crypto_sign_verify_detached($sig, $payload, $retired)) {
                return true;
            }
        }

        return false;
    }

    /** why $doc (the decoded signature.json found in folder $folder) is not a valid signature by $publicKey (or by a retired key it names), or null when it is */
    public static function problem(mixed $doc, string $publicKey, string $folder): ?string
    {
        $hex = '/^[0-9a-f]{64}$/D';
        if (! is_array($doc) || ($doc['version'] ?? null) !== 1 || ! is_string($doc['slug'] ?? null) || preg_match('/^[a-z][a-z0-9_]*$/D', $doc['slug']) !== 1) {
            return 'malformed signature.json';
        }
        if (($doc['module'] ?? null) !== $folder) {
            return "it was signed for the folder '" . (is_string($doc['module'] ?? null) ? $doc['module'] : '?') . "', not '{$folder}'";
        }
        if (! is_string($doc['feature_version'] ?? null) || preg_match(Changelog::SEMVER, $doc['feature_version']) !== 1 || ! is_string($doc['sha256'] ?? null) || preg_match($hex, $doc['sha256']) !== 1) {
            return 'malformed signature.json';
        }
        foreach (['releases', 'changelog'] as $map) {
            if (! is_array($doc[$map] ?? null)) {
                return 'malformed signature.json';
            }
            foreach ($doc[$map] as $v => $h) {
                if (! is_string($v) || preg_match(Changelog::SEMVER, $v) !== 1 || ! is_string($h) || preg_match($hex, $h) !== 1) {
                    return 'malformed signature.json';
                }
            }
        }
        $sig = is_string($doc['signature'] ?? null) ? base64_decode($doc['signature'], true) : false;
        if ($sig === false || strlen($sig) !== SODIUM_CRYPTO_SIGN_BYTES || ! self::verifies($sig, self::payload($doc), $publicKey, is_string($doc['key_id'] ?? null) ? $doc['key_id'] : null)) {
            $named = array_key_exists('key_id', $doc) && $doc['key_id'] !== self::keyId($publicKey) ? ' (it names key ' . (is_string($doc['key_id']) ? $doc['key_id'] : '?') . ', this base trusts ' . self::keyId($publicKey) . ')' : '';

            return 'the signature does not verify against the base public key' . $named;
        }

        return null;
    }

    // ------------------------------------------------------------------ the dev channel: a build of the team's playground, never a release

    /** the dev build's own file, next to signature.json: a base on the release channel never reads it */
    public const DEV_FILE = 'signature.dev.json';

    /** a different domain from DOMAIN: a dev signature is not a release signature whatever bytes it is carried in */
    private const DEV_DOMAIN = "appgo-feature-signature-dev-v1\n";

    /** the bytes a dev build signs: the folder, the version it grew from (the last release), the content hash and the build counter */
    public static function devPayload(array $d): string
    {
        return self::DEV_DOMAIN . json_encode([
            'channel' => 'dev',
            'slug' => $d['slug'] ?? null,
            'module' => $d['module'] ?? null,
            'base_version' => $d['base_version'] ?? null,
            'sha256' => $d['sha256'] ?? null,
            'build' => $d['build'] ?? null,
            'key_id' => $d['key_id'] ?? null,
        ], JSON_UNESCAPED_SLASHES);
    }

    /**
     * The dev build document of $module: signed by the DEV key (a different key from the release one, kept by the team and its development server only).
     * No release ledger: a dev build is replaced by the next one, a release is never.
     *
     * @return array<string,mixed>
     */
    public static function signDev(string $slug, string $module, string $baseVersion, string $sha256, int $build, #[\SensitiveParameter] string $devSecretKey): array
    {
        $sk = base64_decode(trim($devSecretKey), true);
        if ($sk === false || strlen($sk) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
            throw new ReleaseRefused('the dev signing key is not a valid Ed25519 secret key.');
        }
        if ($build < 1) {
            throw new ReleaseRefused('a dev build number starts at 1.');
        }
        $d = ['version' => 1, 'channel' => 'dev', 'slug' => $slug, 'module' => $module, 'base_version' => $baseVersion, 'sha256' => $sha256, 'build' => $build, 'key_id' => self::keyId(sodium_crypto_sign_publickey_from_secretkey($sk))];
        $d['signature'] = base64_encode(sodium_crypto_sign_detached(self::devPayload($d), $sk));

        return $d;
    }

    /** test seam: the dev public key file read instead of app/Features/signing-dev.pub */
    public static ?string $devKeyFile = null;

    /** the raw 32-byte public key of the dev channel (app/Features/signing-dev.pub); missing or malformed = fail closed (no dev build verifies) */
    public static function devPublicKey(?string $file = null): ?string
    {
        $file ??= self::$devKeyFile ?? __DIR__ . '/signing-dev.pub';
        $raw = is_file($file) ? base64_decode(trim((string) file_get_contents($file)), true) : false;

        return $raw !== false && strlen($raw) === SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES ? $raw : null;
    }

    /** the dev private key from the file FEATURE_DEV_SIGNING_KEY names, only when it is the pair of $devPublicKey; never echoed */
    public static function devSecretKeyFromEnv(string $devPublicKey): string
    {
        $path = (string) getenv('FEATURE_DEV_SIGNING_KEY');
        if ($path === '' || ! is_file($path)) {
            throw new ReleaseRefused('no dev signing key: set FEATURE_DEV_SIGNING_KEY to the file that holds the dev private key (kept outside the repository).');
        }

        try {
            return self::pairOf(trim((string) file_get_contents($path)), $devPublicKey);
        } catch (ReleaseRefused) {
            throw new ReleaseRefused('the key in FEATURE_DEV_SIGNING_KEY is not the pair of app/Features/signing-dev.pub.');
        }
    }

    /** why $doc (the decoded signature.dev.json found in folder $folder) is not a dev build signed by $devPublicKey, or null when it is */
    public static function devProblem(mixed $doc, ?string $devPublicKey, string $folder): ?string
    {
        if ($devPublicKey === null) {
            return 'this base has no dev public key (app/Features/signing-dev.pub): no dev build can be trusted';
        }
        if (! is_array($doc) || ($doc['version'] ?? null) !== 1 || ($doc['channel'] ?? null) !== 'dev' || ! is_string($doc['slug'] ?? null) || preg_match('/^[a-z][a-z0-9_]*$/D', $doc['slug']) !== 1) {
            return 'malformed ' . self::DEV_FILE;
        }
        if (($doc['module'] ?? null) !== $folder) {
            return "it was signed for the folder '" . (is_string($doc['module'] ?? null) ? $doc['module'] : '?') . "', not '{$folder}'";
        }
        if (! is_string($doc['base_version'] ?? null) || preg_match(Changelog::SEMVER, $doc['base_version']) !== 1
            || ! is_string($doc['sha256'] ?? null) || preg_match('/^[0-9a-f]{64}$/D', $doc['sha256']) !== 1
            || ! is_int($doc['build'] ?? null) || $doc['build'] < 1 || ! is_string($doc['key_id'] ?? null)) {
            return 'malformed ' . self::DEV_FILE;
        }
        $sig = is_string($doc['signature'] ?? null) ? base64_decode($doc['signature'], true) : false;
        if ($doc['key_id'] !== self::keyId($devPublicKey) || $sig === false || strlen($sig) !== SODIUM_CRYPTO_SIGN_BYTES || ! sodium_crypto_sign_verify_detached($sig, self::devPayload($doc), $devPublicKey)) {
            return 'the dev signature does not verify against the dev public key';
        }

        return null;
    }

    // ------------------------------------------------------------------ the local fork: a server owner's own change to one of our released modules

    /**
     * A server that holds the source (a customer who took the code) may change a released first-party module and keep running it: the owner signs
     * the changed folder with a key of their own (app/Features/signing-local.pub; the private one outside the checkout, FEATURE_LOCAL_SIGNING_KEY names
     * it) into signature.local.json, next to our signature.json, which stays as it was. Our base never ships a local key, so on a base of ours
     * nothing local is trusted. A local build only stands for a fork of a version WE released in that very folder (FirstPartyCatalogue checks it): it
     * can never take a first-party name we did not sign there. A market update brings our signature.json back with our content; the old local
     * signature no longer matches that content and counts for nothing.
     */
    public const LOCAL_FILE = 'signature.local.json';

    /** a domain of its own: a local signature is neither a release nor a dev one, whatever key made it */
    private const LOCAL_DOMAIN = "appgo-feature-signature-local-v1\n";

    /** where the server owner's public key lives (none in our base) */
    public const LOCAL_KEY_FILE = 'signing-local.pub';

    /** test seam: the local public key file read instead of app/Features/signing-local.pub */
    public static ?string $localKeyFile = null;

    /** the bytes a local build signs: the folder, the released version it forks, the content hash, the build counter and the key */
    public static function localPayload(array $d): string
    {
        return self::LOCAL_DOMAIN . json_encode([
            'channel' => 'local',
            'slug' => $d['slug'] ?? null,
            'module' => $d['module'] ?? null,
            'base_version' => $d['base_version'] ?? null,
            'sha256' => $d['sha256'] ?? null,
            'build' => $d['build'] ?? null,
            'key_id' => $d['key_id'] ?? null,
        ], JSON_UNESCAPED_SLASHES);
    }

    /** @return array<string,mixed> the signature.local.json of $module: the fork of release $baseVersion, signed with the server owner's key */
    public static function signLocal(string $slug, string $module, string $baseVersion, string $sha256, int $build, #[\SensitiveParameter] string $localSecretKey): array
    {
        $sk = base64_decode(trim($localSecretKey), true);
        if ($sk === false || strlen($sk) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
            throw new ReleaseRefused('the local signing key is not a valid Ed25519 secret key.');
        }
        if ($build < 1) {
            throw new ReleaseRefused('a local build number starts at 1.');
        }
        $d = ['version' => 1, 'channel' => 'local', 'slug' => $slug, 'module' => $module, 'base_version' => $baseVersion, 'sha256' => $sha256, 'build' => $build, 'key_id' => self::keyId(sodium_crypto_sign_publickey_from_secretkey($sk))];
        $d['signature'] = base64_encode(sodium_crypto_sign_detached(self::localPayload($d), $sk));

        return $d;
    }

    /** the file of the server owner's public key: app/Features/signing-local.pub */
    public static function localKeyPath(): string
    {
        return self::$localKeyFile ?? __DIR__ . '/' . self::LOCAL_KEY_FILE;
    }

    /** the raw 32-byte public key of the server owner (app/Features/signing-local.pub); missing or malformed = null: no local build verifies */
    public static function localPublicKey(?string $file = null): ?string
    {
        $file ??= self::localKeyPath();
        $raw = is_file($file) ? base64_decode(trim((string) file_get_contents($file)), true) : false;

        return $raw !== false && strlen($raw) === SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES ? $raw : null;
    }

    /** the local private key from the file FEATURE_LOCAL_SIGNING_KEY names, only when it is the pair of $localPublicKey; never echoed */
    public static function localSecretKeyFromEnv(?string $localPublicKey): string
    {
        if ($localPublicKey === null) {
            throw new ReleaseRefused('this server has no local public key (app/Features/' . self::LOCAL_KEY_FILE . '): create the pair first with php artisan feature:local-key <file outside the checkout>.');
        }
        $path = (string) getenv('FEATURE_LOCAL_SIGNING_KEY');
        if ($path === '' || ! is_file($path)) {
            throw new ReleaseRefused('no local signing key: set FEATURE_LOCAL_SIGNING_KEY to the file that holds the local private key (kept outside the checkout).');
        }

        try {
            return self::pairOf(trim((string) file_get_contents($path)), $localPublicKey);
        } catch (ReleaseRefused) {
            throw new ReleaseRefused('the key in FEATURE_LOCAL_SIGNING_KEY is not the pair of app/Features/' . self::LOCAL_KEY_FILE . '.');
        }
    }

    /** why $doc (the decoded signature.local.json found in folder $folder) is not a local build signed by $localPublicKey, or null when it is */
    public static function localProblem(mixed $doc, ?string $localPublicKey, string $folder): ?string
    {
        if ($localPublicKey === null) {
            return 'this server has no local public key (app/Features/' . self::LOCAL_KEY_FILE . '): no local build can be trusted';
        }
        if (! is_array($doc) || ($doc['version'] ?? null) !== 1 || ($doc['channel'] ?? null) !== 'local' || ! is_string($doc['slug'] ?? null) || preg_match('/^[a-z][a-z0-9_]*$/D', $doc['slug']) !== 1) {
            return 'malformed ' . self::LOCAL_FILE;
        }
        if (($doc['module'] ?? null) !== $folder) {
            return "it was signed for the folder '" . (is_string($doc['module'] ?? null) ? $doc['module'] : '?') . "', not '{$folder}'";
        }
        if (! is_string($doc['base_version'] ?? null) || preg_match(Changelog::SEMVER, $doc['base_version']) !== 1
            || ! is_string($doc['sha256'] ?? null) || preg_match('/^[0-9a-f]{64}$/D', $doc['sha256']) !== 1
            || ! is_int($doc['build'] ?? null) || $doc['build'] < 1 || ! is_string($doc['key_id'] ?? null)) {
            return 'malformed ' . self::LOCAL_FILE;
        }
        $sig = is_string($doc['signature'] ?? null) ? base64_decode($doc['signature'], true) : false;
        if ($doc['key_id'] !== self::keyId($localPublicKey) || $sig === false || strlen($sig) !== SODIUM_CRYPTO_SIGN_BYTES || ! sodium_crypto_sign_verify_detached($sig, self::localPayload($doc), $localPublicKey)) {
            return 'the local signature does not verify against the local public key';
        }

        return null;
    }
}
