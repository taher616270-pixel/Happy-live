<?php

declare(strict_types=1);

namespace App\Features;

/**
 * The released CHANGELOG blocks of a module against the release ledger (the `changelog` map of its signature.json: version => Changelog::blockHash).
 * A block that changed or went after its version was signed is refused, unless Modules/<X>/CHANGELOG.amendments.json declares exactly that change:
 *
 *   {"amendments": [{"version": "1.2.0", "before": "<hash in the ledger>", "after": "<hash now, or null when the block is gone>", "reason": "..."}]}
 *
 * The file ships with the module and is part of its signed content (a .json, not a .md), so a reason is written for a buyer to read. The last entry of a
 * version is the one that counts: an entry whose change the ledger already took is history and stops nothing. Written by tools/changelog/amendments.php.
 */
final class ChangelogAmendments
{
    public const FILE = 'CHANGELOG.amendments.json';

    private const HASH = '/^[0-9a-f]{64}$/D';

    /**
     * @param  array<string,string>  $ledger  version => hash of the block as it was signed
     * @param  string|null  $signing  the version being signed: its own block is FirstPartyCatalogue::with()'s to judge, and nothing here excuses it
     * @return array{problems: array<string,string>, ledger: array<string,string>, unhashed: list<string>} problems by version; the ledger to sign:
     *         a declared change takes the new hash, a block that is gone keeps its old one (or it could come back with another text unseen), and an
     *         older block that never had a hash gets one
     */
    public static function check(array $ledger, string $markdown, array $entries, ?string $signing = null): array
    {
        $now = [];
        foreach (Changelog::releases($markdown) as $release) {
            $now[$release['version']] = Changelog::blockHash($release);
        }
        $last = [];
        foreach ($entries as $entry) {
            $last[$entry['version']] = $entry;
        }

        $problems = [];
        $next = $ledger;
        foreach ($ledger as $version => $signed) {
            $current = $now[$version] ?? null;
            if ($version === $signing || $current === $signed) {
                continue;
            }
            $entry = $last[$version] ?? null;
            if ($entry === null || $entry['before'] !== $signed || $entry['after'] !== $current) {
                $problems[$version] = "[{$version}] " . ($current === null ? 'is gone from CHANGELOG.md' : 'changed') . ' after it was signed'
                    . ($entry === null ? '' : ', and its line in ' . self::FILE . ' declares another change');

                continue;
            }
            $next[$version] = $current ?? $signed;
        }

        $unhashed = [];
        foreach ($now as $version => $hash) {
            if (! isset($ledger[$version]) && $version !== $signing && ($signing === null || version_compare($version, $signing, '<'))) {
                $unhashed[] = $version;
                $next[$version] = $hash;
            }
        }
        uksort($next, 'version_compare');

        return ['problems' => $problems, 'ledger' => $next, 'unhashed' => $unhashed];
    }

    /**
     * The entries of a module's file, oldest first; none when there is no file.
     *
     * @return list<array{version: string, before: string, after: string|null, reason: string}>
     *
     * @throws \RuntimeException when the file is not in the declared form
     */
    public static function read(string $moduleDir): array
    {
        $file = $moduleDir . '/' . self::FILE;
        if (! is_file($file)) {
            return [];
        }
        $doc = json_decode((string) file_get_contents($file), true);
        if (! is_array($doc) || ! is_array($doc['amendments'] ?? null) || ! array_is_list($doc['amendments'])) {
            throw new \RuntimeException(self::FILE . ' is not {"amendments": [...]}');
        }
        foreach ($doc['amendments'] as $i => $e) {
            $ok = is_array($e)
                && is_string($e['version'] ?? null) && preg_match(Changelog::SEMVER, $e['version']) === 1
                && is_string($e['before'] ?? null) && preg_match(self::HASH, $e['before']) === 1
                && array_key_exists('after', $e) && ($e['after'] === null || (is_string($e['after']) && preg_match(self::HASH, $e['after']) === 1))
                && $e['before'] !== $e['after']
                && is_string($e['reason'] ?? null) && trim($e['reason']) !== '';
            if (! $ok) {
                throw new \RuntimeException(self::FILE . ': line ' . ($i + 1) . ' needs a version, the hash before, the hash after (null for a block that is gone) and a reason');
            }
        }

        return $doc['amendments'];
    }

    /** the command that writes the missing lines, as the refusals print it */
    public static function command(string $module): string
    {
        return "php tools/changelog/amendments.php --module={$module} --write --reason=\"...\"";
    }
}
