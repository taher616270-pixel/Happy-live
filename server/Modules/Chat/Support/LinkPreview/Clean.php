<?php

namespace Modules\Chat\Support\LinkPreview;

final class Clean
{
    public static function text(?string $raw, int $max): string
    {
        if ($raw === null || $raw === '') {
            return '';
        }
        if (! mb_check_encoding($raw, 'UTF-8')) {
            $raw = mb_convert_encoding($raw, 'UTF-8', 'UTF-8');
        }
        $text = strip_tags(self::withoutHidden($raw));
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = strip_tags(self::withoutHidden($text));
        $text = str_replace(['<', '>'], '', self::withoutHidden($text));
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? '');
        if (mb_strlen($text) > $max) {
            $text = rtrim(mb_substr($text, 0, $max - 1)) . '…';
        }

        return $text;
    }

    private static function withoutHidden(string $text): string
    {
        return preg_replace('/[\x{0000}-\x{0008}\x{000B}\x{000C}\x{000E}-\x{001F}\x{007F}-\x{009F}\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2060}-\x{2069}\x{FEFF}\x{FFF9}-\x{FFFB}]/u', '', $text) ?? '';
    }

    public static function url(?string $raw): ?string
    {
        $raw = trim((string) $raw);
        if ($raw === '' || strlen($raw) > HostGuard::MAX_URL_LENGTH || preg_match('/[\x00-\x20\x7f\\\\]/', $raw) === 1) {
            return null;
        }

        return preg_match('~^https?://[^/?#]+~i', $raw) === 1 ? $raw : null;
    }
}
