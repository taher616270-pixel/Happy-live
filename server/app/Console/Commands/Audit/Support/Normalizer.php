<?php

namespace App\Console\Commands\Audit\Support;

/**
 * Turns one observation into a form that two runs of the same code agree on.
 *
 * Without this, every before/after comparison is red: a CSRF token, a session
 * id, `now()` in a WHERE clause and an auto-increment fixture id all change
 * between two runs of *identical* code. A tool that reports a difference every
 * time teaches its reader to ignore it, and then it is worse than nothing.
 *
 * The rule that governs what may be normalised
 * --------------------------------------------
 * Erase only what varies for a reason unrelated to the code under test.
 *
 * This is a real limit, not a formality. The most dangerous change in the
 * coming refactor is a tenant-scope predicate going missing, and that shows up
 * in a query as a literal id inside a WHERE. So integers are NOT blanket-
 * normalised: `where area column = 7` must stay `7`, or the tool would erase the
 * one signal it was built to catch. Only values whose *shape* proves they are
 * run-scoped noise - dates, unix timestamps, long hex, the fixture's own admin
 * id - are replaced.
 *
 * Every rule below is a placeholder in angle brackets so the output says what
 * was removed rather than hiding it.
 */
final class Normalizer
{
    /** Values that are this run's, not this code's: filled in by the caller. */
    private array $runScoped = [];

    /**
     * The shortest number that is distinctive enough to erase by value.
     *
     * A fixture id is only safe to substitute if it cannot collide with an
     * ordinary literal. It can, and it did: a run against a freshly emptied
     * admin_permissions table got id 1 back from insertGetId, registered "1" as
     * run-scoped, and the trace came out full of `limit <PROBE_PERMISSION_ID>`,
     * `is_host = <PROBE_PERMISSION_ID>` and the IP `127.0.0.<PROBE_PERMISSION_ID>`.
     * Every `1` in every query on the portal was erased - including the ones
     * inside scope predicates, which is the one thing this tool must never do.
     *
     * Four digits is above every enum, flag, page number, limit and IP octet
     * these queries contain. Ids below it are not substituted at all, which is
     * safe because PortalProbe reuses a fixed fixture row: the id is the same
     * in both runs of a comparison, so there is nothing to normalise away.
     */
    private const MIN_SUBSTITUTABLE_NUMBER = 1000;

    /**
     * Register a literal that belongs to this run only - a fixture row id, a
     * generated e-mail. Longest first so ids that are prefixes of other ids
     * cannot corrupt each other.
     */
    public function addRunScopedValue(string|int|null $value, string $placeholder): void
    {
        $value = (string) $value;

        if ($value === '' || $value === '0') {
            return;
        }

        if (ctype_digit($value) && (int) $value < self::MIN_SUBSTITUTABLE_NUMBER) {
            return;
        }

        $this->runScoped[$value] = $placeholder;

        uksort($this->runScoped, fn ($a, $b) => strlen((string) $b) <=> strlen((string) $a));
    }

    /**
     * SQL text plus its bindings, rendered as one comparable line.
     *
     * Bindings are inlined rather than dropped: `select * from users where
     * area column = ?` is identical for every area, and the whole point is to
     * notice when a scope value changes or the predicate disappears.
     */
    public function query(string $sql, array $bindings): string
    {
        $rendered = $this->text($sql);

        $parts = [];
        foreach ($bindings as $binding) {
            $parts[] = $this->binding($binding);
        }

        // Collapse the whitespace laravel's grammar leaves behind so an
        // identical query formatted differently is not read as a change.
        $rendered = trim((string) preg_replace('/\s+/', ' ', $rendered));

        return $parts === [] ? $rendered : $rendered . ' -- [' . implode(', ', $parts) . ']';
    }

    /** One bound value, normalised. */
    public function binding(mixed $binding): string
    {
        if ($binding === null) {
            return 'NULL';
        }

        if (is_bool($binding)) {
            return $binding ? 'true' : 'false';
        }

        if ($binding instanceof \DateTimeInterface) {
            return '<DATE>';
        }

        if (is_object($binding)) {
            $binding = method_exists($binding, '__toString') ? (string) $binding : get_class($binding);
        }

        return $this->text((string) $binding);
    }

    /**
     * The shared scrubbing pass. Applied to SQL, to bindings and to HTML, so a
     * timestamp is erased the same way wherever it is found.
     */
    public function text(string $value): string
    {
        foreach ($this->runScoped as $literal => $placeholder) {
            // Bounded by non-word characters so replacing id 5 does not eat the
            // 5 inside 1500.
            $value = (string) preg_replace(
                '/(?<![0-9A-Za-z_])' . preg_quote($literal, '/') . '(?![0-9A-Za-z_])/',
                $placeholder,
                $value
            );
        }

        return (string) preg_replace(
            [
                // ISO-ish datetimes, with or without T/Z/fractions.
                '/\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}:\d{2}(\.\d+)?(Z|[+-]\d{2}:?\d{2})?/',
                // Bare dates.
                '/\d{4}-\d{2}-\d{2}/',
                // Bare clock times.
                '/(?<![\d.])\d{2}:\d{2}:\d{2}(?![\d.])/',
                // Unix timestamps, seconds and milliseconds, in a plausible
                // window (2001-2033). Narrow on purpose: a bare 10-digit
                // integer that is NOT a timestamp is left alone.
                '/(?<![\d.])1[0-9]{9}(\d{3})?(?![\d.])/',
                // Long hex: uids, session ids, hashes, laravel-admin widget ids.
                '/(?<![0-9A-Za-z])[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}(?![0-9A-Za-z])/i',
                '/(?<![0-9A-Za-z])[0-9a-f]{32,}(?![0-9A-Za-z])/i',
                // CSRF tokens and other 40-char base62 blobs laravel emits.
                '/(?<![0-9A-Za-z])[0-9A-Za-z]{40}(?![0-9A-Za-z])/',
            ],
            [
                '<DATETIME>',
                '<DATE>',
                '<TIME>',
                '<TS>',
                '<ID>',
                '<HEX>',
                '<TOKEN>',
            ],
            $value
        );
    }

    /**
     * HTML reduced to what a behaviour comparison should care about.
     *
     * Order matters here: the volatile attributes are removed by name first,
     * because their values are exactly the sort of blob the generic rules would
     * otherwise report as `<TOKEN>` in one run and a literal in the next when
     * the length happens to differ by one.
     */
    public function html(string $html): string
    {
        $html = (string) preg_replace(
            [
                // CSRF, in every shape laravel-admin emits it.
                '/(name=(["\'])_token\2\s+value=)(["\']).*?\3/i',
                '/(<meta\s+name=(["\'])csrf-token\2\s+content=)(["\']).*?\3/i',
                '/([\'"]?_token[\'"]?\s*[:=]\s*)([\'"]).*?\2/i',
                // pjax bookkeeping: version stamps and the container marker.
                '/(<meta\s+http-equiv=(["\'])x-pjax-version\2\s+content=)(["\']).*?\3/i',
                '/([?&]_pjax=)[^"\'&\s]*/i',
                '/([?&]_=)\d+/',
                // CSP / inline-script nonces.
                '/\snonce=(["\']).*?\1/i',
                // Asset cache-busting.
                '/([?&](?:v|ver|version)=)[^"\'&\s]*/i',
                // laravel-admin builds element ids from uniqid() on several
                // widgets; the id is decoration, the markup around it is not.
                '/\bid=(["\'])([A-Za-z_-]*?)[0-9a-f]{13,}\1/i',
                // The same uniqid() also lands in CLASS names and in jQuery
                // selectors inside inline scripts - `6a97d75d44a02-filter-btn`,
                // `.grid-6a97d75d44a02`. Two runs of an unchanged screen differ
                // only there, at identical byte length, which is the hardest
                // kind of false alarm to explain. uniqid() is 13 lowercase hex
                // characters with more_entropy=false, but this codebase's grid
                // row-action ids use more_entropy=true (17 hex digits observed, e.g.
                // `grid-row-action-6a983a620417f1228`) - open-ended so any length
                // {13,} still catches, bounded by non-alphanumerics either side.
                '/(?<![0-9A-Za-z])[0-9a-f]{13,}(?![0-9A-Za-z])/',
            ],
            [
                '$1$3<CSRF>$3',
                '$1$3<CSRF>$3',
                '$1$2<CSRF>$2',
                '$1$3<PJAX_VERSION>$3',
                '$1<PJAX>',
                '$1<CACHEBUST>',
                ' nonce="<NONCE>"',
                '$1<ASSET_VERSION>',
                'id=$1$2<ID>$1',
                '<ID>',
            ],
            $html
        );

        $html = $this->text($html);

        // Whitespace between tags is blade-formatting noise, not behaviour.
        $html = (string) preg_replace('/>\s+</', '><', $html);

        return trim((string) preg_replace('/[ \t]+/', ' ', $html));
    }
}
