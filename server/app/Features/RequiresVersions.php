<?php

declare(strict_types=1);

namespace App\Features;

use Composer\Semver\Semver;
use Composer\Semver\VersionParser;

/**
 * The version half of `requires`: a feature writes `gifts@^1.4` and this is the one place that compares it with the version of that feature on disk
 * (`version` of its feature.json, the code that runs). The comparison is composer/semver, not a parser of ours.
 *
 * Three callers say the same sentence: the installer's plan and feature:upgrade (refuse before anything is written), feature:validate (a constraint that
 * does not parse), and the registry at boot (report only until config('features.enforce_requires_versions') is on: then the feature is left out and the app
 * boots without it, never a throw).
 *
 * KNOWN: violations that already existed the day this was added (an installed feature asks for `mall@^1` and mall is 2.x). A known one is a warning, any other
 * is an error. The list only shrinks: RequiresVersionsBaselineTest fails for an entry that is fixed but still listed.
 *
 * Skipped on purpose (nothing here may stop a load): a dependency that is not on disk (the missing-dependency rule says that), a version with a suffix
 * (`-dev`, `+build`) or that does not parse, and a constraint that does not parse (feature:validate says that: bad_requires_version).
 */
final class RequiresVersions
{
    /** said at the end of the sentence of a violation of the known list (appgo:watch-disk does not count those as an error) */
    public const KNOWN_NOTE = ' (known: it is on the list of violations that exist already)';

    /** test seam: the known-violations file read instead of the packaged one */
    public static ?string $baselineFile = null;

    /** @var array<string,list<array<string,string>>> */
    private static array $baseline = [];

    /** @return array{0:string,1:?string} [slug, constraint or null] of a `requires` entry */
    public static function split(string $requirement): array
    {
        $p = explode('@', $requirement, 2);

        return [$p[0], isset($p[1]) && $p[1] !== '' ? $p[1] : null];
    }

    /** why a version constraint cannot be read, or null */
    public static function constraintProblem(string $constraint): ?string
    {
        try {
            (new VersionParser())->parseConstraints($constraint);
        } catch (\Throwable $e) {
            return $e->getMessage();
        }

        return null;
    }

    /** the version of a manifest when it can be compared (a plain x.y.z), else null */
    public static function versionOf(array $manifest): ?string
    {
        $v = $manifest['version'] ?? null;

        return is_string($v) && preg_match('/^\d+\.\d+\.\d+$/D', $v) === 1 ? $v : null;
    }

    /**
     * @param array<string,string|null> $versions slug => version of the feature on disk
     * @return list<array{feature:string,requires:string,dep:string,constraint:string,have:string,sentence:string}>
     */
    public static function unmet(string $slug, array $manifest, array $versions): array
    {
        $out = [];
        foreach ((array) ($manifest['requires'] ?? []) as $r) {
            if (! is_string($r) || str_starts_with($r, 'base:')) {
                continue;
            }
            [$dep, $constraint] = self::split($r);
            $have = $versions[$dep] ?? null;
            if ($constraint === null || $have === null || self::constraintProblem($constraint) !== null) {
                continue;
            }
            if (! Semver::satisfies($have, $constraint)) {
                $out[] = [
                    'feature' => $slug,
                    'requires' => $r,
                    'dep' => $dep,
                    'constraint' => $constraint,
                    'have' => $have,
                    'sentence' => "{$slug} needs {$dep}@{$constraint}, but {$dep} {$have} is what is on disk. Update {$dep} (and everything that goes with it) in the same release.",
                ];
            }
        }

        return $out;
    }

    /**
     * @param array<string,string|null> $versions slug => version of the feature on disk
     * @return array{errors:list<string>,warnings:list<string>} a known violation is a warning, a new one an error
     */
    public static function problems(string $slug, array $manifest, array $versions): array
    {
        $errors = [];
        $warnings = [];
        foreach (self::unmet($slug, $manifest, $versions) as $u) {
            if (self::isKnown($u['feature'], $u['requires'])) {
                $warnings[] = $u['sentence'] . self::KNOWN_NOTE;
            } else {
                $errors[] = $u['sentence'];
            }
        }

        return ['errors' => $errors, 'warnings' => $warnings];
    }

    /**
     * The `optional` entries with a constraint (`x@^2`) that the feature on disk does not meet: the feature loads, the optional part does not work. Said, never refused.
     *
     * @param array<string,string|null> $versions slug => version of the feature on disk
     * @return list<string> sentences
     */
    public static function optionalUnmet(string $slug, array $manifest, array $versions): array
    {
        $out = [];
        foreach ((array) ($manifest['optional'] ?? []) as $r) {
            if (! is_string($r) || str_starts_with($r, 'base:')) {
                continue;
            }
            [$dep, $constraint] = self::split($r);
            $have = $versions[$dep] ?? null;
            if ($constraint === null || $have === null || self::constraintProblem($constraint) !== null) {
                continue;
            }
            if (! Semver::satisfies($have, $constraint)) {
                $out[] = "{$slug} lists {$dep}@{$constraint} as optional, but {$dep} {$have} is what is on disk: the part of {$slug} that uses {$dep} will not work.";
            }
        }

        return $out;
    }

    /**
     * The versioned `conflicts` of a manifest (`voice_rooms@<1.5.203`) whose constraint the feature on disk meets: the two cannot be together. A conflict with no
     * constraint is the installer's own rule (any version) and is not listed here; a version that cannot be compared never conflicts.
     *
     * @param array<string,string|null> $versions slug => version of the feature on disk
     * @return list<array{feature:string,conflicts:string,dep:string,constraint:string,have:string,sentence:string}>
     */
    public static function conflicting(string $slug, array $manifest, array $versions): array
    {
        $out = [];
        foreach ((array) ($manifest['conflicts'] ?? []) as $c) {
            if (! is_string($c) || str_starts_with($c, 'base:')) {
                continue;
            }
            [$dep, $constraint] = self::split($c);
            $have = $versions[$dep] ?? null;
            if ($constraint === null || $have === null || self::constraintProblem($constraint) !== null) {
                continue;
            }
            if (Semver::satisfies($have, $constraint)) {
                $out[] = [
                    'feature' => $slug,
                    'conflicts' => $c,
                    'dep' => $dep,
                    'constraint' => $constraint,
                    'have' => $have,
                    'sentence' => "{$slug} cannot be with {$dep}@{$constraint}, and {$dep} {$have} is what is on disk. Update {$dep} (and everything that goes with it) in the same release.",
                ];
            }
        }

        return $out;
    }

    /** @param array<string,array> $manifests slug => manifest @return array<string,string|null> slug => version */
    public static function versionsOf(array $manifests): array
    {
        return array_map(static fn (array $m): ?string => self::versionOf($m), $manifests);
    }

    public static function isKnown(string $feature, string $requires): bool
    {
        foreach (self::known() as $k) {
            if (($k['feature'] ?? null) === $feature && ($k['requires'] ?? null) === $requires) {
                return true;
            }
        }

        return false;
    }

    /** @return list<array<string,string>> */
    public static function known(): array
    {
        $file = self::$baselineFile ?? __DIR__ . '/requires-known-violations.json';
        if (! isset(self::$baseline[$file])) {
            $doc = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
            self::$baseline[$file] = is_array($doc['violations'] ?? null) ? array_values($doc['violations']) : [];
        }

        return self::$baseline[$file];
    }
}
