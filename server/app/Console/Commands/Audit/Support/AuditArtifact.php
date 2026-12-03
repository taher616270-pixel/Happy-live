<?php

namespace App\Console\Commands\Audit\Support;

use RuntimeException;

/**
 * On-disk baselines for the audit tools, and the before/after comparison.
 *
 * Shape of a file:
 *
 *   {
 *     "meta":     { generated_at, git_head, database, ... }   <- NEVER compared
 *     "coverage": { target, seen, ratio, passed, skipped }    <- reported, not compared
 *     "payload":  { <key> : <observation> }                   <- the thing under test
 *   }
 *
 * `meta` exists so a human can tell two files apart; it is excluded from every
 * comparison because it changes on every run by construction. A tool that
 * hashed its own timestamp would report a difference every time and teach
 * everyone to ignore it, which is the failure mode this whole exercise is
 * trying to avoid.
 *
 * `payload` is a flat map keyed by a stable identifier (a route key, a portal
 * cell) so a diff can name exactly what moved instead of printing two blobs.
 */
final class AuditArtifact
{
    public function __construct(private readonly string $root)
    {
    }

    public function path(string $tool, string $label): string
    {
        return $this->root . '/' . $tool . '/' . $this->safe($label) . '.json';
    }

    /**
     * @param array<string, mixed> $payload
     * @param array<string, mixed> $meta
     */
    public function write(string $tool, string $label, array $payload, CoverageFloor $coverage, array $meta = []): string
    {
        $path = $this->path($tool, $label);
        $dir = dirname($path);

        if (! is_dir($dir) && ! mkdir($dir, 0775, true) && ! is_dir($dir)) {
            throw new RuntimeException("Cannot create audit directory: {$dir}");
        }

        // Sorted on write so the file itself is diffable with plain `diff`,
        // not just by this tool.
        ksort($payload);

        $document = [
            'meta' => array_merge([
                'tool'         => $tool,
                'label'        => $label,
                'generated_at' => date('c'),
                'php'          => PHP_VERSION,
            ], $meta),
            'coverage' => $coverage->toArray(),
            'payload'  => $payload,
        ];

        $json = json_encode($document, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        if ($json === false) {
            throw new RuntimeException('Audit payload is not JSON-encodable: ' . json_last_error_msg());
        }

        file_put_contents($path, $json . "\n");

        return $path;
    }

    /** @return array{meta: array, coverage: array, payload: array} */
    public function read(string $tool, string $label): array
    {
        $path = $this->path($tool, $label);

        if (! is_file($path)) {
            throw new RuntimeException(
                "No baseline at {$path}. Record one first with --label={$label}."
            );
        }

        $decoded = json_decode((string) file_get_contents($path), true);

        if (! is_array($decoded) || ! isset($decoded['payload'])) {
            throw new RuntimeException("Baseline {$path} is not a readable audit artifact.");
        }

        return $decoded + ['meta' => [], 'coverage' => []];
    }

    /**
     * Key-by-key comparison of two payloads.
     *
     * @param array<string, mixed> $before
     * @param array<string, mixed> $after
     * @return array{added: list<string>, removed: list<string>, changed: array<string, array{before: mixed, after: mixed}>}
     */
    public static function diff(array $before, array $after): array
    {
        $added = array_values(array_diff(array_keys($after), array_keys($before)));
        $removed = array_values(array_diff(array_keys($before), array_keys($after)));

        $changed = [];
        foreach ($before as $key => $value) {
            if (! array_key_exists($key, $after)) {
                continue;
            }

            if ($after[$key] !== $value) {
                $changed[$key] = ['before' => $value, 'after' => $after[$key]];
            }
        }

        sort($added);
        sort($removed);
        ksort($changed);

        return ['added' => $added, 'removed' => $removed, 'changed' => $changed];
    }

    /** @param array{added: list<string>, removed: list<string>, changed: array} $diff */
    public static function isClean(array $diff): bool
    {
        return $diff['added'] === [] && $diff['removed'] === [] && $diff['changed'] === [];
    }

    private function safe(string $label): string
    {
        $safe = preg_replace('/[^A-Za-z0-9._-]/', '-', $label);

        if ($safe === '' || $safe === null) {
            throw new RuntimeException('Empty audit label.');
        }

        return $safe;
    }
}
