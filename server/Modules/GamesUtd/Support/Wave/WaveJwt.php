<?php

declare(strict_types=1);

namespace Modules\GamesUtd\Support\Wave;

/**
 * HS256 tokens, made and checked here only. The header must be exactly the one this class writes, so the algorithm is
 * never read from the token. The signature is compared in constant time, and the audience and the expiry are
 * required.
 */
final class WaveJwt
{
    public const AUDIENCE = 'wave';

    private const HEADER = ['alg' => 'HS256', 'typ' => 'JWT'];

    /** @param array<string,mixed> $claims */
    public static function sign(array $claims, string $secret): string
    {
        $head = self::b64((string) json_encode(self::HEADER));
        $body = self::b64((string) json_encode($claims));

        return $head . '.' . $body . '.' . self::b64(hash_hmac('sha256', $head . '.' . $body, $secret, true));
    }

    /**
     * @return array<string,mixed>|null the claims of a token that is whole, signed with the secret, for the audience and not past its end; null otherwise
     */
    public static function verify(string $token, string $secret, ?int $now = null): ?array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3 || strlen($token) > 2048) {
            return null;
        }
        [$head, $body, $sig] = $parts;

        if (self::unb64($head) !== (string) json_encode(self::HEADER)) {
            return null;
        }
        $expected = self::b64(hash_hmac('sha256', $head . '.' . $body, $secret, true));
        if (! hash_equals($expected, $sig)) {
            return null;
        }

        $claims = json_decode((string) self::unb64($body), true);
        if (! is_array($claims)) {
            return null;
        }
        if (($claims['aud'] ?? null) !== self::AUDIENCE || ! is_int($claims['exp'] ?? null) || $claims['exp'] <= ($now ?? time())) {
            return null;
        }
        if (! is_string($claims['sub'] ?? null) || preg_match('/^[1-9][0-9]{0,17}$/D', $claims['sub']) !== 1) {
            return null;
        }
        if (! is_string($claims['jti'] ?? null) || preg_match('/^[0-9a-f]{32,64}$/D', $claims['jti']) !== 1) {
            return null;
        }

        return $claims;
    }

    private static function b64(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    private static function unb64(string $text): ?string
    {
        if (preg_match('/^[A-Za-z0-9_-]*$/D', $text) !== 1) {
            return null;
        }
        $raw = base64_decode(strtr($text, '-_', '+/'), true);

        return $raw === false ? null : $raw;
    }
}
