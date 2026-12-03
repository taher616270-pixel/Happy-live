<?php

namespace App\Support\I18n;

use App\Models\I18n\TranslationVersion;
use App\Models\Language;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * I18N-2: what the database says one language's UI strings are, shaped for the translator's loader:
 * ['<namespace>|<group>' => ['<dotted key>' => 'text']], with '*' for "no namespace" and '*' for the JSON pseudo-group.
 *
 * Built once per (language, version) and cached under a key that carries the version, so a change makes the old entry
 * unreachable instead of having to delete it. The writer builds the next entry BEFORE it bumps the version (publish()),
 * so no worker ever finds the new version cold and rebuilds it all at once.
 */
final class TranslationBundle
{
    private const CACHE_DAYS = 2;

    /** @return array<string, array<string, string>> */
    public static function runtime(string $languageCode): array
    {
        $key = self::cacheKey($languageCode, TranslationVersion::signature($languageCode));
        if (is_array($hit = Cache::get($key))) {
            return $hit;
        }

        // One worker builds, the rest wait briefly and read what it stored (a cache that evicted the entry would otherwise send every
        // worker to the database for 9,000 rows at once). Nobody waits for ever: after ~2s a worker builds its own copy.
        $lock = Cache::lock('i18n.build.' . $languageCode, 30);
        if ($lock->get()) {
            try {
                $bundle = self::build($languageCode);
                Cache::put($key, $bundle, now()->addDays(self::CACHE_DAYS));

                return $bundle;
            } finally {
                $lock->release();
            }
        }
        for ($i = 0; $i < 20; $i++) {
            usleep(100_000);
            if (is_array($hit = Cache::get($key))) {
                return $hit;
            }
        }

        return self::build($languageCode);
    }

    /**
     * Make the change that was just committed visible: warm the cache entry the next version will read, then bump.
     * Call it after the data write has committed, never inside the transaction that wrote it.
     */
    public static function publish(string $languageCode): void
    {
        $app = TranslationVersion::current($languageCode, TranslationVersion::SCOPE_APP);
        $panel = TranslationVersion::current($languageCode, TranslationVersion::SCOPE_PANEL);

        Cache::put(self::cacheKey($languageCode, ($app + 1) . '-' . ($panel + 1)), self::build($languageCode), now()->addDays(self::CACHE_DAYS));
        // and the app bundle, which the public endpoint serves: the first requests after a change must find it already built
        $appNext = AppBundle::build($languageCode);
        Cache::put(AppBundle::cacheKey($languageCode, $app + 1), $appNext, now()->addDays(2));
        AppDelta::record($languageCode, $app + 1, AppBundle::strings($languageCode, $app), $appNext);
        TranslationVersion::bumpAllScopes($languageCode);

        // the previous version's entry can never be read again: do not leave ~600 KB per publish behind in a file cache
        Cache::forget(self::cacheKey($languageCode, $app . '-' . $panel));
    }

    /** @return array<string, array<string, string>> */
    public static function build(string $languageCode): array
    {
        $bundle = [];

        DB::table('translation_values as v')
            ->join('translation_keys as k', 'k.id', '=', 'v.key_id')
            ->where('v.language_code', $languageCode)
            ->where('k.kind', 1)
            ->where('k.status', 1)
            ->where(fn ($q) => $q->whereNull('k.namespace')->orWhere('k.namespace', '!=', TranslationText::APP_NAMESPACE))
            ->where('v.quarantined', 0)
            ->where('v.text', '!=', '')
            ->select('v.id', 'k.namespace', 'k.group_name', 'k.key_text', 'v.text')
            ->orderBy('v.id')
            ->chunkById(2000, function ($rows) use (&$bundle) {
                foreach ($rows as $row) {
                    $bundle[self::slot($row->namespace, $row->group_name)][$row->key_text] = $row->text;
                }
            }, 'v.id', 'id');

        return $bundle;
    }

    public static function slot(?string $namespace, ?string $group): string
    {
        return (($namespace === null || $namespace === '') ? '*' : $namespace) . '|' . (($group === null || $group === '') ? '*' : $group);
    }

    private static function cacheKey(string $languageCode, string $signature): string
    {
        return "i18n.rt.{$languageCode}.v{$signature}";
    }
}
