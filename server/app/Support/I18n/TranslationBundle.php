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
        // what the default's bundle was before this change; null when it is not cached (then nobody can tell what changed)
        $before = Cache::get(AppBundle::cacheKey($languageCode, $app));

        Cache::put(self::cacheKey($languageCode, ($app + 1) . '-' . ($panel + 1)), self::build($languageCode), now()->addDays(self::CACHE_DAYS));
        // and the app bundle, which the public endpoint serves: the first requests after a change must find it already built
        $appNext = AppBundle::build($languageCode);
        Cache::put(AppBundle::cacheKey($languageCode, $app + 1), $appNext, now()->addDays(2));
        AppDelta::record($languageCode, $app + 1, AppBundle::strings($languageCode, $app), $appNext);
        TranslationVersion::bumpAllScopes($languageCode);

        // the previous version's entry can never be read again: do not leave ~600 KB per publish behind in a file cache
        Cache::forget(self::cacheKey($languageCode, $app . '-' . $panel));

        // every other language's app bundle is completed from the default's texts: when the default's change, theirs did too
        if ($languageCode === Language::defaultCode()) {
            self::publishAppOfOthersAfterDefaultChange(is_array($before) ? $before : null, $appNext);
        }
    }

    /**
     * Only the keys whose text changed in the default's bundle can change another language, and only for a language that has no
     * text of its own for them. A panel-only text changes no key: nothing is rebuilt. Without the old bundle (a cold cache) nothing
     * says what changed, so every language is compared as a whole.
     *
     * @param  array<string, string>|null  $before
     * @param  array<string, string>  $after
     */
    private static function publishAppOfOthersAfterDefaultChange(?array $before, array $after): void
    {
        $default = Language::defaultCode();
        if ($before === null) {
            self::publishAppOfOthers($default);

            return;
        }

        $changed = [];
        foreach ($after as $key => $text) {
            if (($before[$key] ?? null) !== $text) {
                $changed[(string) $key] = $text;
            }
        }
        foreach (array_diff_key($before, $after) as $key => $_) {
            $changed[(string) $key] = null;
        }
        if ($changed === []) {
            return;
        }

        foreach (Language::query()->where('code', '!=', $default)->pluck('code') as $code) {
            if (TranslationText::isSourceLanguage((string) $code)) {
                continue;
            }
            // the keys this language has a text of its own for keep that text (a text equal to its key counts: the translator chose it)
            $own = [];
            foreach (array_chunk(array_keys($changed), 500) as $chunk) {
                $own += array_flip(DB::table('translation_values as v')->join('translation_keys as k', 'k.id', '=', 'v.key_id')
                    ->where('v.language_code', $code)->where('k.kind', 1)->where('k.status', 1)->where('k.in_bundle', 1)
                    ->where('k.namespace', TranslationText::APP_NAMESPACE)->where('v.quarantined', 0)->where('v.text', '!=', '')
                    ->whereIn('k.key_text', $chunk)->pluck('k.key_text')->all());
            }
            $affected = array_diff_key($changed, $own);
            if ($affected !== []) {
                self::publishApp((string) $code, $affected);
            }
        }
    }

    /** The app bundle of every language except $except, after something their bundles borrow from the default changed. */
    public static function publishAppOfOthers(string $except): void
    {
        foreach (Language::query()->where('code', '!=', $except)->pluck('code') as $code) {
            if (! TranslationText::isSourceLanguage((string) $code)) {
                self::publishApp((string) $code);
            }
        }
    }

    /**
     * Only the app scope of one language moved (a text it borrows from the default): warm the next app bundle, record what changed
     * for the phones that ask for a difference, and bump the app version so the apps pull it. The panel bundle is untouched, so its
     * cache entry follows the new signature instead of being rebuilt. Nothing is bumped when the bundle came out the same.
     * $affected = {key => new default text or null when removed}: the only keys that moved, applied to the cached bundle.
     *
     * @param  array<string, string|null>|null  $affected
     */
    public static function publishApp(string $languageCode, ?array $affected = null): void
    {
        $app = TranslationVersion::current($languageCode, TranslationVersion::SCOPE_APP);
        $panel = TranslationVersion::current($languageCode, TranslationVersion::SCOPE_PANEL);
        $old = Cache::get(AppBundle::cacheKey($languageCode, $app));
        if (is_array($old) && $affected !== null) {
            // the default's change reaches this language through $affected only: patch the bundle it has, no rebuild
            $next = $old;
            foreach ($affected as $key => $text) {
                if ($text === null) {
                    unset($next[$key]);
                } else {
                    $next[$key] = $text;
                }
            }
        } else {
            $next = AppBundle::build($languageCode);
        }

        if (is_array($old)) {
            ksort($old);
            $same = $next;
            ksort($same);
            if ($old === $same) {
                return;
            }
        }

        Cache::put(AppBundle::cacheKey($languageCode, $app + 1), $next, now()->addDays(2));
        // without the previous bundle there is no honest difference to record: the missing link makes a phone take the whole bundle
        if (is_array($old)) {
            AppDelta::record($languageCode, $app + 1, $old, $next);
        }
        if (is_array($panelBundle = Cache::get(self::cacheKey($languageCode, $app . '-' . $panel)))) {
            Cache::put(self::cacheKey($languageCode, ($app + 1) . '-' . $panel), $panelBundle, now()->addDays(self::CACHE_DAYS));
        }
        TranslationVersion::bump($languageCode, TranslationVersion::SCOPE_APP);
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
