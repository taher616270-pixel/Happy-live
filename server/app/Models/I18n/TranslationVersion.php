<?php

namespace App\Models\I18n;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * I18N-1: the version of one (language, scope) bundle. Anything that changes what a bundle contains bumps it, and the loader
 * and the app's ETag follow it. The bump is one atomic statement - never read, add, save.
 *
 * Reading the version is on every request's path (the Octane listener compares it), so it is cached for ten seconds. A bump
 * forgets the cache entry; a reader that raced it can put the old number back, which the ten seconds bound.
 */
class TranslationVersion extends Model
{
    public const SCOPE_APP = 1;

    public const SCOPE_PANEL = 2;

    /** How long a worker may go on believing a version number. Withdrawing a text on another server takes this long to be seen there. */
    private const CACHE_SECONDS = 10;

    protected $table = 'translation_versions';

    public $incrementing = false;

    protected $primaryKey = null;

    protected $fillable = ['language_code', 'scope', 'version'];

    /** @return int the version after the bump */
    public static function bump(string $languageCode, int $scope): int
    {
        DB::table('translation_versions')->upsert(
            [['language_code' => $languageCode, 'scope' => $scope, 'version' => 1, 'updated_at' => now()]],
            ['language_code', 'scope'],
            ['version' => DB::raw('version + 1'), 'updated_at' => now()]
        );

        // The number is not final until the surrounding transaction commits (a language delete bumps inside one): forgetting the
        // cached copy earlier would let another reader cache the OLD number again, and a rollback would leave a number that never was.
        DB::afterCommit(fn () => Cache::forget(self::cacheKey($languageCode, $scope)));

        return (int) DB::table('translation_versions')->where('language_code', $languageCode)->where('scope', $scope)->value('version');
    }

    public static function bumpAllScopes(string $languageCode): void
    {
        self::bump($languageCode, self::SCOPE_APP);
        self::bump($languageCode, self::SCOPE_PANEL);
    }

    public static function current(string $languageCode, int $scope): int
    {
        try {
            return (int) Cache::remember(self::cacheKey($languageCode, $scope), self::CACHE_SECONDS, fn () => (int) DB::table('translation_versions')
                ->where('language_code', $languageCode)->where('scope', $scope)->value('version'));
        } catch (\Throwable $e) {
            if (! \App\Support\Database\MissingTable::matches($e, 'translation_versions')) {
                throw $e;
            }

            // The source-language files remain usable until the repair migration creates this table.
            return 0;
        }
    }

    /** One string that changes whenever either scope of this language changes: "<app>-<panel>". */
    public static function signature(string $languageCode): string
    {
        return self::current($languageCode, self::SCOPE_APP) . '-' . self::current($languageCode, self::SCOPE_PANEL);
    }

    private static function cacheKey(string $languageCode, int $scope): string
    {
        return "i18n.ver.{$languageCode}.{$scope}";
    }
}
