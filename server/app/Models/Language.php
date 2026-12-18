<?php

namespace App\Models;

use App\Models\I18n\TranslationVersion;
use App\Support\I18n\LanguageDeletionRefused;
use App\Support\I18n\LanguageIsDeleted;
use App\Support\I18n\LanguageQuery;
use App\Support\I18n\TranslationBundle;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The single source of truth for every language decision in the system.
 *
 * Nothing outside this class may hard-code a language code. Adding a language
 * is a panel action: one row here + one translation file. The registry below
 * is what the Localization middleware, the fallback chain, the API resources
 * and the admin panel all read from.
 */
class Language extends Model
{
    use HasFactory;
    use SoftDeletes;

    /** How long a deleted language keeps its translations before i18n:purge-language may remove them. */
    public const RETENTION_DAYS = 30;

    /**
     * Shape a language code must have before it is allowed anywhere near the
     * cache, the filesystem or setLocale(). Guards two things at once:
     *  - Redis growth: the middleware used to build a cache key straight from
     *    the X-localization header, so any attacker-chosen value created a
     *    permanent key.
     *  - Path traversal: Laravel's FileLoader `require`s
     *    "{path}/{locale}/{group}.php", so a locale containing ../ is a file
     *    inclusion primitive.
     */
    public const CODE_PATTERN = '/^[A-Za-z]{2,3}(-[A-Za-z]{2,4})?$/';

    private const REGISTRY_CACHE_KEY = 'languages.registry';

    /** Per-request container memo, cleared by Octane between operations. */
    private const REGISTRY_MEMO_KEY = 'languages.registry.memo';

    /** Legacy key still read by EnhancedMultiLanguage + AppServiceProvider. */
    private const LEGACY_CACHE_KEY = 'languages';

    protected $fillable = ['name', 'native_name', 'code', 'direction', 'is_enabled', 'is_default', 'sort_order'];

    protected $casts = [
        'is_enabled' => 'boolean',
        'is_default' => 'boolean',
    ];

    protected static function boot()
    {
        parent::boot();

        // Exactly one default language. Demoting the others here (not in the
        // controller) means every write path — panel, seeder, tinker — lands on
        // the same invariant.
        static::saving(function (self $language) {
            // a language with texts still to translate cannot become the default
            if ($language->is_default && (! $language->exists || $language->isDirty('is_default'))) {
                \App\Support\I18n\DefaultLanguageReadiness::assertReady((string) $language->code);
            }
            if ($language->is_default) {
                static::where('is_default', true)
                    ->when($language->exists, fn ($q) => $q->whereKeyNot($language->getKey()))
                    ->update(['is_default' => false]);
            }
        });

        static::saved(function (self $language) {
            // getOriginal() still holds the pre-save code here, so renaming a
            // language from the panel busts BOTH keys. Forgetting only the new
            // one left the old code cached as "enabled" forever.
            static::flushRegistry($language->getOriginal('code'), $language->code);

            // a new default changes what every other language's app texts are completed from
            if ($language->is_default && $language->wasChanged('is_default')) {
                \App\Support\I18n\TranslationBundle::publishAppOfOthers((string) $language->code);
            }
        });

        static::deleted(function (self $language) {
            static::flushRegistry($language->getOriginal('code'), $language->code);

            // The language left the app: every bundle built for it is out of date.
            if (! $language->isForceDeleting()) {
                TranslationVersion::bumpAllScopes($language->code);
            }
        });

        static::restored(function (self $language) {
            static::flushRegistry($language->getOriginal('code'), $language->code);
            TranslationVersion::bumpAllScopes($language->code);
        });
    }

    /**
     * Deleting a language is allowed for any of them (the 20 shipped ones included) with one rule: the fallback chain must
     * keep a language to land on. So the default and the last enabled language refuse.
     *
     * The check and the delete run in ONE transaction that first locks every live language row. Without that lock two admins
     * deleting the last two enabled languages at the same moment would each see "another one is still enabled" and both
     * succeed. The flags are read from the locked rows, not from this instance, which may be stale.
     */
    public function newEloquentBuilder($query)
    {
        return new LanguageQuery($query);
    }

    /**
     * SoftDeletes force-deletes through the model's own query's forceDelete(), which LanguageQuery now fans out to the models
     * again - i.e. back here, forever. A model deleting itself goes straight to the base query.
     */
    protected function performDeleteOnModel()
    {
        if ($this->forceDeleting) {
            $this->exists = false;

            return $this->setKeysForSaveQuery($this->newModelQuery())->toBase()->delete();
        }

        return $this->runSoftDelete();
    }

    /** Set only while purge() runs: the one place a language row may be removed for good. Process-wide, so purge() belongs to the console, never to a web request. */
    private static bool $purging = false;

    /**
     * Remove a DELETED language for good. Its translations, counters and versions go with it, in one transaction, and only
     * the purge command calls this: it is what enforces the retention window and the confirmed count. A bare forceDelete()
     * (the panel's delete button does one on a row that is already soft-deleted) is refused, because it would skip both and
     * leave the language's translations behind as orphans.
     */
    public function purge(): void
    {
        if (! $this->trashed()) {
            throw LanguageDeletionRefused::notDeleted($this->code);
        }

        DB::transaction(function () {
            self::$purging = true;
            try {
                DB::table('translation_values')->where('language_code', $this->code)->delete();
                DB::table('translation_versions')->where('language_code', $this->code)->delete();
                DB::table('translation_stats')->where('language_code', $this->code)->delete();
                $this->forceDelete();
            } finally {
                self::$purging = false;
            }
        });
    }

    public function delete()
    {
        if (! $this->exists) {
            return parent::delete();
        }
        if ($this->forceDeleting && ! self::$purging) {
            throw LanguageDeletionRefused::purgeOnly($this->code);
        }

        return DB::transaction(function () {
            $this->assertCanLeave();

            return parent::delete();
        });
    }

    private function assertCanLeave(): void
    {
        if ($this->trashed()) {
            return; // already out of service (the purge command force-deletes these)
        }

        $live = static::query()->lockForUpdate()->get();
        $me = $live->firstWhere('id', $this->getKey());

        if ($me === null) {
            return;
        }
        if ($me->is_default) {
            throw LanguageDeletionRefused::isDefault($me->code);
        }
        if ($me->is_enabled && $live->where('id', '!=', $me->id)->where('is_enabled', true)->isEmpty()) {
            throw LanguageDeletionRefused::lastEnabled($me->code);
        }
    }


    /**
     * code => ['name', 'native_name', 'direction', 'is_enabled', 'is_default'].
     *
     * One cache entry for the whole table instead of one entry per requested
     * code. Bounded by the number of rows, never by request input.
     */
    public static function registry(): array
    {
        $app = app();

        // Memoised for the lifetime of one request/job. A translation miss can
        // ask for the default language hundreds of times per page; without this
        // that is hundreds of Redis round-trips.
        //
        // MUST be app()->instance(), not app()->scoped(). scoped() stores a
        // Closure that captures $registry BY VALUE, so once bound it is frozen
        // forever: Octane's FlushTemporaryContainerInstances (and this class's
        // own flushRegistry()) only call forgetInstance(), which clears the
        // cached *value* but leaves the binding itself registered — so the
        // next bound() check still returns true and make() just replays the
        // same stale closure. That silently froze the whole panel language
        // list at whatever it was on a worker's first request, immune to any
        // later change from the Languages screen, for that worker's entire
        // life. instance() has no such binding to survive forgetInstance():
        // once forgotten, bound() is false again and this recomputes for real.
        if ($app->bound(self::REGISTRY_MEMO_KEY)) {
            return $app->make(self::REGISTRY_MEMO_KEY);
        }

        $registry = static::loadRegistry();

        $app->instance(self::REGISTRY_MEMO_KEY, $registry);

        return $registry;
    }

    private static function loadRegistry(): array
    {
        $cached = Cache::get(self::REGISTRY_CACHE_KEY);

        if (is_array($cached)) {
            return $cached;
        }

        try {
            $rows = static::query()->get();
        } catch (\Throwable $e) {
            // Cold boot / hermetic image build: the table may not exist yet.
            // Never let a language lookup break application bootstrap.
            return [];
        }

        $registry = [];

        foreach ($rows as $row) {
            $registry[$row->code] = [
                'name' => $row->name,
                'native_name' => $row->getAttribute('native_name') ?: $row->name,
                'direction' => static::normalizeDirection($row->getAttribute('direction'), $row->code),
                'is_enabled' => (bool) $row->is_enabled,
                'is_default' => (bool) $row->is_default,
            ];
        }

        Cache::forever(self::REGISTRY_CACHE_KEY, $registry);

        return $registry;
    }

    /** Enabled codes, in table order. Replaces every hard-coded language array. */
    public static function enabledCodes(): array
    {
        return array_keys(array_filter(
            static::registry(),
            fn (array $row) => $row['is_enabled']
        ));
    }

    /**
     * The panel-chosen default. This is the middle link of the fallback chain
     * (request language -> default -> English) and the value the app shows when
     * panel content has no translation.
     *
     * The second link is the first ENABLED row, not config('app.locale'):
     * everything downstream treats this value as a language that is actually
     * on, and config/app.php is not editable from the panel. With an owner who
     * has disabled English, returning config('app.locale') handed
     * resolve()/setLocale() a switched-off language - the one thing this class
     * exists to prevent. config('app.locale') stays as the last link for the
     * cold-boot case where registry() is still empty.
     */
    public static function defaultCode(): string
    {
        $first = null;

        foreach (static::registry() as $code => $row) {
            if (!$row['is_enabled']) {
                continue;
            }

            if ($row['is_default']) {
                return $code;
            }

            $first ??= $code;
        }

        return $first ?? config('app.locale');
    }

    public static function isEnabled(?string $code): bool
    {
        return $code !== null && in_array($code, static::enabledCodes(), true);
    }

    /**
     * Turn untrusted input (header, query string, stored user preference) into
     * a code that is safe to hand to app()->setLocale() and to the translator's
     * file loader. Anything unknown collapses to the panel default.
     */
    public static function resolve(?string $code): string
    {
        if (is_string($code) && preg_match(self::CODE_PATTERN, $code)) {
            $registry = static::registry();

            if (isset($registry[$code]) && $registry[$code]['is_enabled']) {
                return $code;
            }

            $lower = strtolower($code);
            if (isset($registry[$lower]) && $registry[$lower]['is_enabled']) {
                return $lower;
            }
        }

        return static::defaultCode();
    }

    /** the enabled language the code names (case-insensitive), or null when it is malformed, unknown or switched off */
    public static function enabledOrNull(?string $code): ?string
    {
        if (! is_string($code) || ! preg_match(self::CODE_PATTERN, $code)) {
            return null;
        }
        $registry = static::registry();
        foreach ([$code, strtolower($code)] as $candidate) {
            if (isset($registry[$candidate]) && $registry[$candidate]['is_enabled']) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * The language of an API request: the X-localization header when it names an enabled language, else the first enabled one of
     * Accept-Language (by its q weights; a regional tag like ar-EG counts as its base language), else the default.
     */
    public static function forRequest(\Illuminate\Http\Request $request): string
    {
        $chosen = static::enabledOrNull($request->header('X-localization'));
        if ($chosen !== null) {
            return $chosen;
        }

        $ranked = [];
        foreach (explode(',', (string) $request->header('Accept-Language')) as $position => $part) {
            $pieces = explode(';', trim($part));
            $tag = trim($pieces[0]);
            $weight = 1.0;
            foreach (array_slice($pieces, 1) as $param) {
                if (preg_match('/^\s*q\s*=\s*([0-9.]+)\s*$/i', $param, $m)) {
                    $weight = (float) $m[1];
                }
            }
            if ($tag !== '' && $weight > 0) {
                $ranked[] = [$weight, $position, $tag];
            }
        }
        usort($ranked, fn ($a, $b) => [$b[0], $a[1]] <=> [$a[0], $b[1]]);
        foreach ($ranked as [, , $tag]) {
            $chosen = static::enabledOrNull($tag) ?? static::enabledOrNull(explode('-', $tag)[0]);
            if ($chosen !== null) {
                return $chosen;
            }
        }

        return static::defaultCode();
    }

    /** Languages written right to left. The answer when the languages table cannot give one (no row, no direction). */
    private const RTL_CODES = ['ar', 'fa', 'he'];

    /**
     * The column defaults to LTR, so a stored LTR on ar/ur/fa/he is "never filled in" (the backfill migration
     * 2026_08_24 treats it the same way), not a choice: those stay RTL. Anything else follows the row.
     */
    private static function normalizeDirection(mixed $stored, ?string $code): string
    {
        return strtoupper(trim((string) $stored)) === 'RTL' ? 'RTL' : static::fallbackDirection($code);
    }

    private static function fallbackDirection(?string $code): string
    {
        $base = strtolower((string) preg_split('/[-_]/', (string) $code)[0]);

        return in_array($base, self::RTL_CODES, true) ? 'RTL' : 'LTR';
    }

    public static function directionOf(?string $code): string
    {
        return static::registry()[$code]['direction'] ?? static::fallbackDirection($code);
    }

    public static function isRtl(?string $code): bool
    {
        return static::directionOf($code) === 'RTL';
    }

    /** code => display name, for the admin panel language switcher. */
    public static function getEnabledLanguages(): array
    {
        return Cache::rememberForever(self::LEGACY_CACHE_KEY, function () {
            $names = [];

            foreach (static::registry() as $code => $row) {
                if ($row['is_enabled']) {
                    $names[$code] = $row['name'];
                }
            }

            return $names;
        });
    }

    /** code => native name, for the in-app language picker. */
    public static function nativeNames(): array
    {
        $names = [];

        foreach (static::registry() as $code => $row) {
            if ($row['is_enabled']) {
                $names[$code] = $row['native_name'];
            }
        }

        return $names;
    }

    public static function flushRegistry(?string ...$codes): void
    {
        Cache::forget(self::REGISTRY_CACHE_KEY);
        Cache::forget(self::LEGACY_CACHE_KEY);
        app()->forgetInstance(self::REGISTRY_MEMO_KEY);

        // Pre-existing per-code keys written by the old middleware. Harmless
        // once the middleware stops reading them, but left stale they would
        // keep a disabled language alive on any node still running old code.
        foreach (array_unique(array_filter($codes)) as $code) {
            Cache::forget("language_enabled_{$code}");
        }
    }
}
