<?php

declare(strict_types=1);

namespace App\Features;

/**
 * Migrations that were already shipped to customers when the destructive-migration scan (MigrationScanner / CreateGuard) was written, and that
 * cannot be edited now (every customer's schema must stay the same). Each one was read by hand and is not a loss of data.
 *
 * An entry is the migration NAME and the sha256 of its content (line endings read as "\n"): both must match. The name alone lets a changed file
 * through; the hash alone lets the same bytes through under another name. Any edit of a listed file changes the hash, so the edit is scanned in full.
 * Only the destructive scan and the unguarded-create scan are skipped for it: a write outside the feature is still refused.
 */
final class ShippedMigrationAllowlist
{
    /**
     * name => [slug, sha256]
     *
     * room_target 2026_11_16_130000: widens room_targets.coins/usd and room_target_earnings.cut_amount/earning_usd to BIGINT (->change() that loses nothing),
     * after copying the existing rows to two backup tables that are created only when the table is missing and the source holds rows
     * (`! Schema::hasTable(..) && exists()`: the guard CreateGuard cannot read inside a conjunction).
     *
     * @var array<string,array{slug:string,sha256:string}>
     */
    public const ENTRIES = [
        '2026_11_16_130000_widen_room_target_coins_to_bigint' => [
            'slug' => 'room_target',
            'sha256' => '5889163406ae34bbc3e8f949fa945d63867162369e58c811a63e1a43aecd2de5',
        ],
    ];

    public static function allows(string $slug, string $name, string $source, ?array $entries = null): bool
    {
        $e = ($entries ?? self::ENTRIES)[$name] ?? null;
        if ($e === null || $e['slug'] !== $slug) {
            return false;
        }

        return hash_equals($e['sha256'], self::hash($source));
    }

    public static function hash(string $source): string
    {
        return hash('sha256', str_replace("\r\n", "\n", $source));
    }
}
