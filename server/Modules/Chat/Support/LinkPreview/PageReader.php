<?php

namespace Modules\Chat\Support\LinkPreview;

final class PageReader
{
    public const TITLE_MAX = 200;

    public const DESCRIPTION_MAX = 300;

    public static function read(string $html, string $pageUrl, string $contentType = ''): ?array
    {
        $html = self::utf8($html, $contentType);
        $html = preg_replace('/(<meta[^>]+charset=["\']?)[\w-]+/i', '${1}utf-8', $html) ?? $html;
        if (trim($html) === '') {
            return null;
        }

        $previous = libxml_use_internal_errors(true);
        $dom = new \DOMDocument();
        $loaded = $dom->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NOBLANKS);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if (! $loaded) {
            return null;
        }

        $meta = [];
        foreach ($dom->getElementsByTagName('meta') as $tag) {
            $key = strtolower(trim($tag->getAttribute('property') ?: $tag->getAttribute('name')));
            $value = $tag->getAttribute('content');
            if ($key !== '' && $value !== '' && ! isset($meta[$key])) {
                $meta[$key] = $value;
            }
        }

        $title = Clean::text($meta['og:title'] ?? $meta['twitter:title'] ?? null, self::TITLE_MAX);
        if ($title === '') {
            $tags = $dom->getElementsByTagName('title');
            $title = Clean::text($tags->length > 0 ? $tags->item(0)->textContent : null, self::TITLE_MAX);
        }
        $description = Clean::text($meta['og:description'] ?? $meta['twitter:description'] ?? $meta['description'] ?? null, self::DESCRIPTION_MAX);

        $image = $meta['og:image:secure_url'] ?? $meta['og:image'] ?? $meta['twitter:image'] ?? $meta['twitter:image:src'] ?? null;
        if ($image === null) {
            foreach ($dom->getElementsByTagName('link') as $link) {
                if (strtolower(trim($link->getAttribute('rel'))) === 'image_src') {
                    $image = $link->getAttribute('href');

                    break;
                }
            }
        }
        $image = $image !== null ? SafeFetcher::absolute(trim($image), $pageUrl) : null;
        $image = Clean::url($image);

        if ($title === '' && $description !== '') {
            $title = Clean::text($description, 80);
        }
        if ($title === '') {
            return null;
        }

        return ['title' => $title, 'description' => $description, 'image' => $image];
    }

    private static function utf8(string $html, string $contentType): string
    {
        $charset = null;
        if (preg_match('/charset=["\']?([\w-]+)/i', $contentType, $m) === 1) {
            $charset = $m[1];
        } elseif (preg_match('/<meta[^>]+charset=["\']?([\w-]+)/i', substr($html, 0, 4096), $m) === 1) {
            $charset = $m[1];
        }
        $charset = strtoupper((string) $charset);
        if ($charset !== '' && $charset !== 'UTF-8' && $charset !== 'UTF8' && preg_match('/^[A-Z0-9_-]{2,30}$/', $charset) === 1) {
            $converted = in_array($charset, array_map('strtoupper', mb_list_encodings()), true)
                ? @mb_convert_encoding($html, 'UTF-8', $charset)
                : @iconv($charset, 'UTF-8//IGNORE', $html);
            if (is_string($converted) && $converted !== '') {
                return $converted;
            }
        }

        return mb_check_encoding($html, 'UTF-8') ? $html : mb_convert_encoding($html, 'UTF-8', 'UTF-8');
    }
}
