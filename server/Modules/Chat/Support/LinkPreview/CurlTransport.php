<?php

namespace Modules\Chat\Support\LinkPreview;

final class CurlTransport implements Transport
{
    public const USER_AGENT = 'Mozilla/5.0 (compatible; LinkPreviewBot/1.0)';

    public function get(Target $target, string $accept, array $types, int $maxBytes, float $seconds): ?array
    {
        $ch = curl_init($target->url);
        if ($ch === false) {
            return null;
        }

        $status = 0;
        $location = null;
        $type = '';
        $body = '';
        $truncated = false;
        $refused = false;

        $resolveIp = str_contains($target->ip, ':') ? '[' . $target->ip . ']' : $target->ip;
        $options = [
            CURLOPT_HTTPGET => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_RESOLVE => [$target->host . ':' . $target->port . ':' . $resolveIp],
            CURLOPT_PROXY => '',
            CURLOPT_CONNECTTIMEOUT_MS => (int) min(2000, max(200, $seconds * 1000)),
            CURLOPT_TIMEOUT_MS => (int) max(300, $seconds * 1000),
            CURLOPT_USERAGENT => self::USER_AGENT,
            CURLOPT_HTTPHEADER => ['Accept: ' . $accept, 'Accept-Language: en-US,en;q=0.8,ar;q=0.6'],
            CURLOPT_ENCODING => '',
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HEADERFUNCTION => function ($ch, string $line) use (&$status, &$location, &$type, &$refused, $target): int {
                if (! self::samePeer((string) curl_getinfo($ch, CURLINFO_PRIMARY_IP), $target->ip)) {
                    $refused = true;

                    return 0;
                }
                $trim = trim($line);
                if (preg_match('#^HTTP/\S+\s+(\d{3})#', $trim, $m) === 1) {
                    $status = (int) $m[1];
                    $location = null;
                    $type = '';
                } elseif (stripos($trim, 'location:') === 0) {
                    $location = trim(substr($trim, 9));
                } elseif (stripos($trim, 'content-type:') === 0) {
                    $type = trim(substr($trim, 13));
                }

                return strlen($line);
            },
            CURLOPT_WRITEFUNCTION => function ($ch, string $chunk) use (&$status, &$type, &$body, &$truncated, &$refused, $types, $maxBytes): int {
                if ($status < 200 || $status >= 300) {
                    return 0;
                }
                if (! in_array(self::mime($type), $types, true)) {
                    $refused = true;

                    return 0;
                }
                $room = $maxBytes - strlen($body);
                if (strlen($chunk) > $room) {
                    $body .= substr($chunk, 0, max(0, $room));
                    $truncated = true;

                    return 0;
                }
                $body .= $chunk;

                return strlen($chunk);
            },
        ];
        if (class_exists(\Composer\CaBundle\CaBundle::class)) {
            $options[CURLOPT_CAINFO] = \Composer\CaBundle\CaBundle::getSystemCaRootBundlePath();
        }
        curl_setopt_array($ch, $options);

        curl_exec($ch);
        curl_close($ch);

        if ($refused || $status === 0) {
            return null;
        }

        return ['status' => $status, 'location' => $location, 'type' => $type, 'body' => $body, 'truncated' => $truncated];
    }

    private static function samePeer(string $connected, string $expected): bool
    {
        $a = @inet_pton($connected);
        $b = @inet_pton($expected);

        return $a !== false && $b !== false && $a === $b;
    }

    public static function mime(string $contentType): string
    {
        return strtolower(trim(explode(';', $contentType)[0]));
    }
}
