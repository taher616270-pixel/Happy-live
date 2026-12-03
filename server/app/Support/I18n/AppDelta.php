<?php

namespace App\Support\I18n;

use Illuminate\Support\Facades\DB;

/**
 * What changed in a language's app bundle since version X, from the per-version diffs that publish() records.
 * Any hole in the chain (a version bumped without a recorded diff, a pruned one, or X older than the window) answers null:
 * the caller then sends the whole bundle, which is always correct.
 */
final class AppDelta
{
    /** how many versions back a phone may be and still get a difference */
    public const WINDOW = 100;

    /**
     * @param  array<string, string>  $old
     * @param  array<string, string>  $new
     */
    public static function record(string $languageCode, int $version, array $old, array $new): void
    {
        $set = [];
        foreach ($new as $key => $text) {
            if (! array_key_exists($key, $old) || $old[$key] !== $text) {
                $set[$key] = $text;
            }
        }
        $removed = array_values(array_map('strval', array_keys(array_diff_key($old, $new))));

        DB::table('translation_app_deltas')->insertOrIgnore([
            'language_code' => $languageCode, 'version' => $version, 'created_at' => now(),
            'changes' => json_encode(['set' => (object) $set, 'removed' => $removed], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);
        DB::table('translation_app_deltas')->where('language_code', $languageCode)->where('version', '<=', $version - self::WINDOW)->delete();
    }

    /** @return array{set: array<string, string>, removed: list<string>}|null */
    public static function since(string $languageCode, int $since, int $current): ?array
    {
        if ($since < 0 || $since >= $current || $current - $since > self::WINDOW) {
            return null;
        }
        $rows = DB::table('translation_app_deltas')->where('language_code', $languageCode)
            ->where('version', '>', $since)->where('version', '<=', $current)->orderBy('version')->get(['version', 'changes']);
        if ($rows->count() !== $current - $since) {
            return null;
        }

        $set = [];
        $removed = [];
        foreach ($rows as $row) {
            $c = json_decode($row->changes, true);
            foreach ($c['set'] as $key => $text) {
                $set[(string) $key] = $text;
                unset($removed[(string) $key]);
            }
            foreach ($c['removed'] as $key) {
                unset($set[(string) $key]);
                $removed[(string) $key] = true;
            }
        }

        return ['set' => $set, 'removed' => array_map('strval', array_keys($removed))];
    }
}
