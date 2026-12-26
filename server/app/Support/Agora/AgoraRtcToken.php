<?php

namespace App\Support\Agora;

/**
 * Agora AccessToken2 (version 007) RTC token builder.
 *
 * Implements the same wire format as Agora's official open-source generator
 * (AgoraIO/Tools, DynamicKey/AgoraDynamicKey/php: AccessToken2 + Util +
 * ServiceRtc), reduced to the one service the voice rooms need. The App
 * Certificate signs the token on the server and never ships to the app.
 */
final class AgoraRtcToken
{
    private const VERSION = '007';
    private const SERVICE_RTC = 1;
    private const PRIVILEGE_JOIN_CHANNEL = 1;
    private const PRIVILEGE_PUBLISH_AUDIO = 2;
    private const PRIVILEGE_PUBLISH_VIDEO = 3;
    private const PRIVILEGE_PUBLISH_DATA = 4;

    /**
     * @param  bool  $publisher  true: may publish audio (host / on a seat);
     *                           false: audience, join + subscribe only.
     */
    public static function build(
        string $appId,
        string $appCertificate,
        string $channelName,
        int $uid,
        bool $publisher,
        int $ttlSeconds,
    ): string {
        if (!self::isUuid($appId) || !self::isUuid($appCertificate) || $channelName === '' || $uid <= 0) {
            return '';
        }

        $issueTs = time();
        $salt = random_int(1, 99999999);
        $expire = max(60, $ttlSeconds);
        $privilegeExpire = $issueTs + $expire;

        $privileges = [self::PRIVILEGE_JOIN_CHANNEL => $privilegeExpire];
        if ($publisher) {
            $privileges[self::PRIVILEGE_PUBLISH_AUDIO] = $privilegeExpire;
            $privileges[self::PRIVILEGE_PUBLISH_VIDEO] = $privilegeExpire;
            $privileges[self::PRIVILEGE_PUBLISH_DATA] = $privilegeExpire;
        }
        ksort($privileges);

        // ServiceRtc pack: type, privilege map, channel name, uid (0 = wildcard, never used here).
        $service = self::packUint16(self::SERVICE_RTC)
            . self::packUint16(count($privileges));
        foreach ($privileges as $privilege => $privilegeTs) {
            $service .= self::packUint16($privilege) . self::packUint32($privilegeTs);
        }
        $service .= self::packString($channelName) . self::packString((string) $uid);

        $data = self::packString($appId)
            . self::packUint32($issueTs)
            . self::packUint32($expire)
            . self::packUint32($salt)
            . self::packUint16(1)
            . $service;

        // Signing key derivation, exactly as the official generator:
        // hh = HMAC-SHA256(data=certificate, key=packUint32(issueTs));
        // signing = HMAC-SHA256(data=hh, key=packUint32(salt)).
        $hh = hash_hmac('sha256', $appCertificate, self::packUint32($issueTs), true);
        $signing = hash_hmac('sha256', $hh, self::packUint32($salt), true);
        $signature = hash_hmac('sha256', $data, $signing, true);

        return self::VERSION . base64_encode(zlib_encode(self::packString($signature) . $data, ZLIB_ENCODING_DEFLATE));
    }

    private static function isUuid(string $value): bool
    {
        return strlen($value) === 32 && ctype_xdigit($value);
    }

    private static function packUint16(int $x): string
    {
        return pack('v', $x);
    }

    private static function packUint32(int $x): string
    {
        return pack('V', $x);
    }

    private static function packString(string $str): string
    {
        return self::packUint16(strlen($str)) . $str;
    }
}
