<?php

namespace App\Admin\Support;

/**
 * The one check every href of the panel kit goes through. A link that comes from a user's data ("javascript:alert(1)", "data:text/html,...",
 * "java\tscript:...") must never reach an href: only http(s) addresses and relative ones (a path, ?query, #fragment; never "//host") pass; anything else is null,
 * and the caller draws plain text instead of a link.
 */
final class SafeUrl
{
    public static function of(mixed $url): ?string
    {
        if (! is_string($url) && ! (is_object($url) && method_exists($url, '__toString'))) {
            return null;
        }
        $url = (string) $url;
        // a browser ignores tabs, newlines and control characters inside the scheme, so the check looks at the url without them
        $bare = preg_replace('/[\x00-\x20\x7F]+/u', '', $url);
        if ($bare === null || $bare === '') {
            return null;
        }
        // "//host/x" (and "/\host/x": a browser reads a backslash as a slash) is an address on another site that borrows the page's scheme: not a relative one
        if (preg_match('~^[/\\\\]{2}~', $bare)) {
            return null;
        }
        if (preg_match('/^[A-Za-z][A-Za-z0-9+.\-]*:/', $bare)) {
            return preg_match('/^https?:/i', $bare) ? $url : null;
        }

        return $url;
    }
}
