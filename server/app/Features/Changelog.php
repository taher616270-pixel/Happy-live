<?php

declare(strict_types=1);

namespace App\Features;

/**
 * The CHANGELOG.md of a feature or add-on module. One block per released version, newest first:
 *
 *   ## [1.0.1] - YYYY-MM-DD
 *   - what changed, in the words a buyer reads
 *   - another change
 *
 * The block above the newest release may be `## [Unreleased]` (no date): what changed since the last release, written by every branch under it so a merge
 * of two branches only adds lines (the CHANGELOG.md of a module merges as `union`, see .gitattributes). It is not a release: problems() refuses it unless the caller allows it (the
 * release signing never does), and the catalogue never lists it. A later phase of the dev channel turns it into one dated block.
 *
 * Anything above the first `## [` line is free text and ignored; a bullet is a line starting with "- " or "* ". The version is a
 * plain semver (major.minor.patch) and the date is YYYY-MM-DD: a block that does not match is not a release and is reported by
 * problems(), so a typo cannot silently drop a version from what the market shows.
 */
final class Changelog
{
    /** the heading of the work not released yet */
    public const UNRELEASED = 'Unreleased';

    public const SEMVER = '/^(0|[1-9]\d*)\.(0|[1-9]\d*)\.(0|[1-9]\d*)$/D';

    /** @return list<array{version:string,date:string,notes:list<string>}> as written, newest first */
    public static function parse(string $markdown): array
    {
        $out = [];
        $current = null;
        foreach (preg_split('/\R/u', $markdown) ?: [] as $line) {
            if (preg_match('/^##\s*\[Unreleased\](?:\s*-\s*\d{4}-\d{2}-\d{2})?\s*$/iu', $line) === 1) {
                if ($current !== null) {
                    $out[] = $current;
                }
                $current = ['version' => self::UNRELEASED, 'date' => '', 'notes' => []];

                continue;
            }
            if (preg_match('/^##\s*\[([^\]]+)\]\s*-\s*(\d{4}-\d{2}-\d{2})\s*$/u', $line, $m) === 1) {
                if ($current !== null) {
                    $out[] = $current;
                }
                $current = ['version' => $m[1], 'date' => $m[2], 'notes' => []];

                continue;
            }
            if (str_starts_with($line, '## ')) {
                if ($current !== null) {
                    $out[] = $current;
                }
                $current = null;   // a heading that is not a release ends the block

                continue;
            }
            if ($current !== null && preg_match('/^\s*[-*]\s+(.+?)\s*$/u', $line, $m) === 1) {
                $current['notes'][] = $m[1];
            }
        }
        if ($current !== null) {
            $out[] = $current;
        }

        return $out;
    }

    /**
     * @param  bool  $allowUnreleased  the file may open with `## [Unreleased]` (a branch and the dev build do; the release signing never does)
     * @return list<string> what is wrong with the file (empty when every block is a valid, dated, non-empty release in descending order)
     */
    public static function problems(string $markdown, bool $allowUnreleased = false): array
    {
        $problems = [];
        $releases = self::parse($markdown);
        $unreleased = 0;
        foreach (array_values($releases) as $i => $r) {
            if ($r['version'] !== self::UNRELEASED) {
                continue;
            }
            $unreleased++;
            if (! $allowUnreleased) {
                $problems[] = '[Unreleased] is not a release: it has no version and no date yet (the release step of the dev channel, phase 2, gives it both) and is never signed';
            } elseif ($unreleased > 1) {
                $problems[] = '[Unreleased] appears twice';
            } elseif ($i !== 0) {
                $problems[] = '[Unreleased] must be the first block, above the newest release';
            }
        }
        $releases = array_values(array_filter($releases, fn (array $r): bool => $r['version'] !== self::UNRELEASED));
        if ($releases === []) {
            return [...$problems, 'no release block: write "## [1.0.0] - YYYY-MM-DD" and its changes'];
        }
        $seen = [];
        $previous = null;
        foreach ($releases as $r) {
            if (preg_match(self::SEMVER, $r['version']) !== 1) {
                $problems[] = "[{$r['version']}] is not a major.minor.patch version";

                continue;
            }
            if (isset($seen[$r['version']])) {
                $problems[] = "[{$r['version']}] appears twice";
            }
            $seen[$r['version']] = true;
            if (! checkdate((int) substr($r['date'], 5, 2), (int) substr($r['date'], 8, 2), (int) substr($r['date'], 0, 4))) {
                $problems[] = "[{$r['version']}] has an impossible date {$r['date']}";
            }
            if ($r['notes'] === []) {
                $problems[] = "[{$r['version']}] lists no change";
            }
            if ($previous !== null && version_compare($r['version'], $previous, '>=')) {
                $problems[] = "[{$r['version']}] is not older than the block above it (newest first)";
            }
            $previous = $r['version'];
        }

        return $problems;
    }

    /** the fingerprint of one released block (version, date and every note): what the release ledger keeps so a released changelog cannot be rewritten */
    public static function blockHash(array $release): string
    {
        return hash('sha256', json_encode([$release['version'], $release['date'], array_values($release['notes'])], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /** @return array{version:string,date:string,notes:list<string>}|null the block of one version */
    public static function release(string $markdown, string $version): ?array
    {
        foreach (self::parse($markdown) as $r) {
            if ($r['version'] === $version) {
                return $r;
            }
        }

        return null;
    }

    /** @return list<array{version:string,date:string,notes:list<string>}> the releases only: what a catalogue or a market lists (the Unreleased block is never one) */
    public static function releases(string $markdown): array
    {
        return array_values(array_filter(self::parse($markdown), fn (array $r): bool => $r['version'] !== self::UNRELEASED));
    }

    /** @return array{version:string,date:string,notes:list<string>}|null the work not released yet */
    public static function unreleased(string $markdown): ?array
    {
        foreach (self::parse($markdown) as $r) {
            if ($r['version'] === self::UNRELEASED) {
                return $r;
            }
        }

        return null;
    }
}
