<?php

namespace Modules\Chat\Support;

final class ShareWire
{
    public static function looksLikeShare(?string $body): bool
    {
        return $body !== null && self::definitionOf($body) !== null;
    }

    public static function parse(?string $body): ?array
    {
        $found = $body === null ? null : self::definitionOf($body);
        if ($found === null) {
            return null;
        }
        [$type, $share] = $found;
        $parts = explode(':', $body);
        if (count($parts) < 5 || end($parts) !== $share['end']) {
            return null;
        }
        $id = trim($parts[count($parts) - 2]);
        if (!ctype_digit($id)) {
            return null;
        }
        $title = trim(str_replace("\n", '', implode(':', array_slice($parts, 2, count($parts) - 4))));

        return ['type' => $type, 'title' => $title, 'id' => (int) $id];
    }

    public static function previewText(?string $body): ?string
    {
        $found = $body === null ? null : self::definitionOf($body);
        if ($found === null) {
            return null;
        }
        $label = __($found[1]['label']);
        $title = self::parse($body)['title'] ?? '';

        return $title === '' ? "🔗 {$label}" : "🔗 {$label} · {$title}";
    }

    public static function displayText(?string $body): ?string
    {
        return self::previewText($body) ?? $body;
    }

    private static function definitionOf(string $body): ?array
    {
        foreach (MessageTypes::shares() as $type => $share) {
            if (str_starts_with($body, $share['prefix'])) {
                return [$type, $share];
            }
        }

        return null;
    }
}
