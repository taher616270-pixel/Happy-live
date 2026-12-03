<?php

namespace App\Admin\Support;

/**
 * Grid cells are built from indented heredocs and templates, so a page of 20
 * rows carried ~28 KB of pure indentation in every pjax fragment (22% of it).
 *
 * A run of whitespace that contains a newline renders exactly like a single newline
 * in normal HTML flow, so squeezing it changes bytes and nothing on screen. Left
 * exactly as they are, because whitespace is content there: <script>, <style>,
 * <pre>, <textarea>, and any cell that sets `white-space: pre*` itself.
 */
final class HtmlWhitespace
{
    private const KEEP = '~<(script|style|pre|textarea)\b[^>]*>.*?</\1\s*>~is';

    public static function squeeze(?string $html): string
    {
        $html = (string) $html;

        if ($html === '' || !str_contains($html, "\n") || preg_match('~white-space\s*:\s*pre~i', $html)) {
            return $html;
        }

        $kept = [];
        $html = preg_replace_callback(self::KEEP, function ($m) use (&$kept) {
            $kept[] = $m[0];

            return "\x01" . (count($kept) - 1) . "\x01";
        }, $html);

        $html = trim((string) preg_replace('~[ \t]*\r?\n[ \t\r\n]*~', "\n", $html));

        return preg_replace_callback('~\x01(\d+)\x01~', fn ($m) => $kept[(int) $m[1]], $html);
    }

    /**
     * The indentation of inline JavaScript, for the scripts where it cannot be content: a newline run between tokens
     * is one newline, and the newline itself stays (so `//` comments and automatic semicolons behave as before). A script
     * with a template literal (backtick) or a backslash line continuation is left byte for byte, and so is any
     * <script> that is not plain JavaScript (a template, JSON) or has a src.
     */
    public static function squeezeScripts(?string $html): string
    {
        return (string) preg_replace_callback('~(<script\b(?![^>]*\bsrc=)[^>]*>)(.*?)(</script\s*>)~is', function ($m) {
            $type = preg_match('~\btype\s*=\s*["\']?([^"\'\s>]+)~i', $m[1], $t) ? strtolower($t[1]) : '';

            if (($type !== '' && !in_array($type, ['text/javascript', 'application/javascript'], true))
                || str_contains($m[2], '`')
                || preg_match('~\\\\\r?\n~', $m[2])) {
                return $m[0];
            }

            return $m[1] . preg_replace('~[ \t]*\r?\n[ \t\r\n]*~', "\n", $m[2]) . $m[3];
        }, (string) $html);
    }

    /**
     * The layout's own markup (header, sidebar and their <style> blocks) is the same on every page and carried
     * ~120 KB of indentation and ~20 KB of CSS comments in each full document.
     *
     * Like squeeze(), but the <style> blocks are squeezed too: in CSS a newline run is one whitespace token and a comment
     * is none. <script>, <pre> and <textarea> stay exactly as they are.
     */
    public static function squeezeLayout(?string $html): string
    {
        $html = self::squeezeScripts($html);

        $html = (string) preg_replace_callback('~(<style\b[^>]*>)(.*?)(</style\s*>)~is', function ($m) {
            // A backslash + newline inside a CSS string is a continuation whose next line's spaces are content.
            if (preg_match('~\\\\\r?\n~', $m[2])) {
                return $m[0];
            }

            // Strings and url(...) are matched first so a comment-looking sequence inside them survives.
            $css = (string) preg_replace_callback(
                '~("(?:\\\\.|[^"\\\\])*"|\'(?:\\\\.|[^\'\\\\])*\'|url\([^)]*\))|((?<=\S)/\*.*?\*/(?=\S))|/\*.*?\*/~s',
                // between two tokens a comment still separates them: a/**/b is two tokens, not `ab`
                fn ($c) => ($c[1] ?? '') !== '' ? $c[1] : (($c[2] ?? '') !== '' ? ' ' : ''),
                $m[2]
            );
            $css = trim((string) preg_replace('~[ \t]*\r?\n[ \t\r\n]*~', "\n", $css));

            return $m[1] . "\n" . $css . "\n" . $m[3];
        }, $html);

        $kept = [];
        $keep = function ($m) use (&$kept) {
            $kept[] = $m[0];

            return "\x01" . (count($kept) - 1) . "\x01";
        };
        $html = (string) preg_replace_callback('~<(script|style|pre|textarea)\b[^>]*>.*?</\1\s*>~is', $keep, $html);

        // `white-space: pre*` on any remaining element makes its whitespace content: leave the markup as it is.
        if (!preg_match('~white-space\s*:\s*pre~i', $html)) {
            // A tag whose quoted attribute value holds a newline: the value is data, not layout.
            $html = (string) preg_replace_callback(
                '~<[a-zA-Z][^\s>/]*(?:"[^"]*"|\'[^\']*\'|[^>"\'])*>~',
                fn ($m) => preg_match('~"[^"]*\n[^"]*"|\'[^\']*\n[^\']*\'~', $m[0]) ? $keep($m) : $m[0],
                $html
            );

            $html = (string) preg_replace('~[ \t]*\r?\n[ \t\r\n]*~', "\n", $html);
        }

        return (string) preg_replace_callback('~\x01(\d+)\x01~', fn ($m) => $kept[(int) $m[1]], $html);
    }
}
