<?php

declare(strict_types=1);

namespace Modules\AdvancedLogin\Support;

/** The masked forms an account's number or email is shown in: enough for the owner to recognise it, never the whole value. */
final class LinkHint
{
    public static function phone(?string $phone): ?string
    {
        $phone = trim((string) $phone);
        if ($phone === '') {
            return null;
        }
        $length = mb_strlen($phone);
        if ($length <= 5) {
            return str_repeat('•', $length);
        }
        // never more than half of the number, and five at most (a short number shows less than a long one)
        $shown = min(5, intdiv($length, 2));
        $tail = $shown >= 4 ? 2 : 1;

        return mb_substr($phone, 0, $shown - $tail) . str_repeat('•', max(3, $length - $shown)) . mb_substr($phone, -$tail);
    }

    public static function email(?string $email): ?string
    {
        $email = trim((string) $email);
        if ($email === '' || ! str_contains($email, '@')) {
            return null;
        }
        [$local, $domain] = explode('@', $email, 2);

        // never the whole local part, and at most half of it: a one-letter address shows none of it
        return mb_substr($local, 0, min(2, intdiv(mb_strlen($local), 2))) . '•••@' . $domain;
    }
}
