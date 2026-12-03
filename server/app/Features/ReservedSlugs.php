<?php

declare(strict_types=1);

namespace App\Features;

/**
 * The names first-party modules hold (their slugs and app switches), signed with the same key as the modules and shipped with the
 * base (app/Features/reserved-slugs.json). The base alone has no Modules/ folder, so without this list an outside feature could take
 * a first-party name there; with it, the name is refused unless the verified signed build of that name is the module asking.
 * Written by `php artisan feature:catalogue --reserve`; never edited by hand (a changed byte does not verify).
 */
final class ReservedSlugs
{
    public const FILE = __DIR__ . '/reserved-slugs.json';

    private const DOMAIN = "appgo-reserved-slugs-v1\n";

    /** @param string[] $slugs @param array<string,string> $switches app switch => owning slug */
    public static function payload(array $slugs, array $switches): string
    {
        sort($slugs, SORT_STRING);
        ksort($switches, SORT_STRING);

        return self::DOMAIN . json_encode(['slugs' => array_values($slugs), 'app_switches' => (object) $switches], JSON_UNESCAPED_SLASHES);
    }

    /**
     * @param string[] $slugs
     * @param array<string,string> $switches
     * @return array<string,mixed> the document to write
     */
    public static function sign(array $slugs, array $switches, #[\SensitiveParameter] string $secretKey): array
    {
        $sk = base64_decode(trim($secretKey), true);
        if ($sk === false || strlen($sk) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
            throw new ReleaseRefused('the signing key is not a valid Ed25519 secret key.');
        }
        $slugs = array_values(array_unique($slugs));
        sort($slugs, SORT_STRING);
        ksort($switches, SORT_STRING);

        return [
            'version' => 1,
            'key_id' => ReleaseSignature::keyId(sodium_crypto_sign_publickey_from_secretkey($sk)),
            'slugs' => $slugs,
            'app_switches' => (object) $switches,
            'signature' => base64_encode(sodium_crypto_sign_detached(self::payload($slugs, $switches), $sk)),
        ];
    }

    /**
     * @return array{slugs:array<string,true>,switches:array<string,string>,problem:?string} a missing file reserves nothing; a file that is
     *         there and does not verify is a problem (the catalogue then refuses every module it cannot verify)
     */
    public static function read(string $file, string $publicKey): array
    {
        $none = ['slugs' => [], 'switches' => [], 'problem' => null];
        if (! is_file($file)) {
            return $none;
        }
        $bad = fn (string $why): array => ['slugs' => [], 'switches' => [], 'problem' => $why];
        $doc = json_decode((string) file_get_contents($file), true, 16);
        if (! is_array($doc) || ($doc['version'] ?? null) !== 1 || ! is_array($doc['slugs'] ?? null) || ! is_array($doc['app_switches'] ?? null)) {
            return $bad(basename($file) . ' is malformed');
        }
        foreach ($doc['slugs'] as $s) {
            if (! is_string($s) || preg_match('/^[a-z][a-z0-9_]*$/D', $s) !== 1) {
                return $bad(basename($file) . ' is malformed');
            }
        }
        foreach ($doc['app_switches'] as $k => $v) {
            if (! is_string($k) || ! is_string($v) || preg_match('/^[a-z][a-z0-9_.]*$/D', $k) !== 1 || preg_match('/^[a-z][a-z0-9_]*$/D', $v) !== 1) {
                return $bad(basename($file) . ' is malformed');
            }
        }
        $sig = is_string($doc['signature'] ?? null) ? base64_decode($doc['signature'], true) : false;
        if ($sig === false || strlen($sig) !== SODIUM_CRYPTO_SIGN_BYTES || ! sodium_crypto_sign_verify_detached($sig, self::payload($doc['slugs'], $doc['app_switches']), $publicKey)) {
            return $bad(basename($file) . ' does not verify against the base public key');
        }

        return ['slugs' => array_fill_keys($doc['slugs'], true), 'switches' => $doc['app_switches'], 'problem' => null];
    }
}
