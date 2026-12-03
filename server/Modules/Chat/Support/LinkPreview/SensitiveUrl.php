<?php

namespace Modules\Chat\Support\LinkPreview;

final class SensitiveUrl
{
    private const WORDS = [
        'token', 'auth', 'authorization', 'bearer', 'key', 'apikey', 'rlkey', 'secret', 'sig', 'signature', 'hmac', 'code', 'otp', 'pin', 'reset', 'verify', 'verification',
        'confirm', 'confirmation', 'magic', 'session', 'sessionid', 'sessid', 'jsessionid', 'phpsessid', 'sid', 'password', 'passwd', 'pwd', 'jwt', 'ticket',
        'invite', 'invitation', 'activate', 'activation', 'unsubscribe', 'credential', 'credentials', 'nonce',
    ];

    private const INSIDE = ['token', 'secret', 'password', 'passwd', 'signature', 'session', 'sessid', 'apikey', 'rlkey', 'credential'];

    private const SHORT = ['t', 'k', 'h', 'c', 'e', 'x'];

    private const GATES = ['reset', 'verify', 'verification', 'confirm', 'confirmation', 'activate', 'activation', 'magic', 'unsubscribe', 'invite', 'invitation', 'password', 'passwd'];

    private const DOORS = ['login', 'signin', 'sign_in', 'auth', 'join', 'accept', 'claim', 'redeem', 'sso'];

    private const UUID = '/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}/i';

    public static function looksLikeSecret(string $url): bool
    {
        $parts = parse_url($url);
        if ($parts === false) {
            return true;
        }

        foreach (['query', 'fragment'] as $section) {
            $text = (string) ($parts[$section] ?? '');
            if ($section === 'fragment' && ! str_contains($text, '=')) {
                continue;
            }
            foreach (preg_split('/[&;]/', $text) ?: [] as $pair) {
                if (self::pairIsSecret($pair)) {
                    return true;
                }
            }
        }

        $afterDoor = false;
        foreach (explode('/', (string) ($parts['path'] ?? '')) as $raw) {
            $pieces = explode(';', $raw);
            $segment = urldecode(array_shift($pieces));
            foreach ($pieces as $matrix) {
                if (self::pairIsSecret($matrix)) {
                    return true;
                }
            }
            if ($segment === '') {
                continue;
            }
            if ($afterDoor || self::segmentIsSecret($segment)) {
                return true;
            }
            $afterDoor = in_array(self::singular(self::plain($segment)), self::DOORS, true);
        }

        return false;
    }

    private static function plain(string $name): string
    {
        $name = preg_replace('/([a-z0-9])([A-Z])/', '$1_$2', $name) ?? $name;
        $name = preg_replace('/([A-Z]+)([A-Z][a-z])/', '$1_$2', $name) ?? $name;

        return trim((string) preg_replace('/[^a-z0-9]+/', '_', strtolower($name)), '_');
    }

    private static function singular(string $plain): string
    {
        return strlen($plain) > 3 && str_ends_with($plain, 's') && ! str_ends_with($plain, 'ss') ? substr($plain, 0, -1) : $plain;
    }

    private static function pairIsSecret(string $pair): bool
    {
        $name = urldecode((string) strstr($pair . '=', '=', true));
        $value = urldecode((string) substr((string) strstr($pair, '='), 1));

        if ($name !== '' && self::nameIsSecret(self::plain($name), $value)) {
            return true;
        }

        return $value !== '' && self::shapeIsSecret($value);
    }

    private static function nameIsSecret(string $plain, string $value): bool
    {
        if ($plain === '') {
            return false;
        }
        foreach (explode('_', $plain) as $word) {
            if (in_array(self::singular($word), self::WORDS, true) || in_array($word, self::WORDS, true)) {
                return true;
            }
        }
        $squashed = str_replace('_', '', $plain);
        foreach (self::INSIDE as $glued) {
            if (str_contains($squashed, $glued)) {
                return true;
            }
        }
        if (in_array($plain, self::SHORT, true)) {
            return strlen($value) >= 4 && preg_match('/^[A-Za-z0-9_\-]+$/', $value) === 1 && preg_match('/\d/', $value) === 1 && preg_match('/[A-Za-z]/', $value) === 1
                && preg_match('/^(\d+h)?(\d+m)?(\d+s?)?$/i', $value) !== 1;
        }

        return false;
    }

    private static function segmentIsSecret(string $segment): bool
    {
        $plain = self::plain($segment);
        $words = explode('_', $plain);
        if (in_array(self::singular($plain), self::WORDS, true) || in_array($plain, self::WORDS, true)) {
            return true;
        }
        if (in_array(self::singular($words[0]), self::GATES, true) && count($words) > 1 || in_array(self::singular($plain), self::GATES, true)) {
            return true;
        }

        return self::shapeIsSecret($segment);
    }

    private static function shapeIsSecret(string $text): bool
    {
        if (preg_match(self::UUID, $text) === 1) {
            return true;
        }
        if (strlen($text) >= 24 && preg_match('/^[A-Za-z0-9_\-.~]+$/', $text) === 1
            && preg_match('/[A-Z]/', $text) === 1 && preg_match('/[a-z]/', $text) === 1 && preg_match('/[0-9]/', $text) === 1) {
            return true;
        }
        if (strlen($text) >= 32 && ctype_xdigit($text)) {
            return true;
        }
        foreach (preg_split('/[^A-Za-z0-9]+/', $text) ?: [] as $piece) {
            if (strlen($piece) >= 20 && preg_match('/\d/', $piece) === 1 && preg_match('/[A-Za-z]/', $piece) === 1 && self::entropy($piece) >= 3.0) {
                return true;
            }
        }

        return false;
    }

    private static function entropy(string $text): float
    {
        $bits = 0.0;
        $length = strlen($text);
        foreach (count_chars($text, 1) as $count) {
            $p = $count / $length;
            $bits -= $p * log($p, 2);
        }

        return $bits;
    }
}
