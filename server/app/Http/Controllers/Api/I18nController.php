<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\I18n\TranslationVersion;
use App\Models\Language;
use App\Support\I18n\AppBundle;
use App\Support\I18n\AppDelta;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/**
 * I18N-8: what the mobile app needs to follow the languages the customer manages in the panel.
 *
 *   GET /api/i18n/languages        the enabled languages, with the version of each one's bundle and how complete it is
 *   GET /api/i18n/bundle/{code}    that language's app texts, ETag'd by version
 *
 * Both are public (the app asks before anybody has signed in) and rate-limited by address. The bundle answers 304 from the version alone,
 * without reading or building any text, and a code that is not an enabled language is a plain 404: it never falls back to the default
 * language the way a request header does, because the app would store the wrong language's texts under the code it asked for.
 */
class I18nController extends Controller
{
    /** short on purpose: publishing a new bundle reaches a cache or a middle box within a minute */
    private const MAX_AGE = 60;

    public function languages(): JsonResponse
    {
        try {
            $percent = DB::table('translation_stats')->where('scope', TranslationVersion::SCOPE_APP)->get()->keyBy('language_code');
            $default = Language::defaultCode();
            $list = [];

            foreach (Language::registry() as $code => $row) {
                if (! $row['is_enabled']) {
                    continue;
                }
                $stat = $percent[$code] ?? null;
                $list[] = [
                    'code' => $code, 'name' => $row['name'], 'native_name' => $row['native_name'], 'direction' => $row['direction'],
                    'is_default' => $code === $default,
                    'bundle_version' => TranslationVersion::current($code, TranslationVersion::SCOPE_APP),
                    'translated_percent' => ($stat && $stat->total > 0) ? round(100 * $stat->translated / $stat->total, 1) : 0,
                ];
            }

            return response()->json($list)->header('Cache-Control', 'public, max-age=60');
        } catch (\Throwable $e) {
            if (! \App\Support\Database\MissingTable::matches($e)) {
                throw $e;
            }

            // Before schema repair, return the neutral language list instead of a 500.
            return response()->json([])->header('Cache-Control', 'public, max-age=10');
        }
    }

    public function bundle(Request $request, string $code): JsonResponse|Response
    {
        $registry = Language::registry();
        if (preg_match(Language::CODE_PATTERN, $code) !== 1 || ! isset($registry[$code]) || ! $registry[$code]['is_enabled']) {
            return response()->json(['message' => __('Language not found')], 404);
        }

        $version = TranslationVersion::current($code, TranslationVersion::SCOPE_APP);
        $etag = 'W/"i18n-' . $code . '-' . $version . '"';
        $headers = ['ETag' => $etag, 'Cache-Control' => 'public, max-age=' . self::MAX_AGE];

        if (in_array($etag, array_map('trim', explode(',', (string) $request->header('If-None-Match'))), true)) {
            return response('', 304, $headers);
        }

        try {
            $strings = AppBundle::strings($code, $version);
        } catch (\Throwable $e) {
            if (! \App\Support\Database\MissingTable::matches($e)) {
                throw $e;
            }

            $strings = [];
        }

        return response()->json([
            'version' => $version,
            'direction' => $registry[$code]['direction'],
            'strings' => (object) $strings,
        ])->withHeaders($headers);
    }

    /**
     * GET /api/i18n/delta/{code}?since=X : what changed after version X.
     *   {version, full:false, set:{key:text} (added or edited), removed:[key]}  when the chain of recorded differences is whole
     *   {version, full:true, direction, strings}                              when since is missing, too old, from the future or the chain has a hole
     * The ETag is (code, since, version), so a phone that is already current gets a 304 from the version number alone.
     */
    public function delta(Request $request, string $code): JsonResponse|Response
    {
        $registry = Language::registry();
        if (preg_match(Language::CODE_PATTERN, $code) !== 1 || ! isset($registry[$code]) || ! $registry[$code]['is_enabled']) {
            return response()->json(['message' => __('Language not found')], 404);
        }

        $since = $request->query('since');
        $since = (is_string($since) && ctype_digit($since) && strlen($since) <= 12) ? (int) $since : null;
        $version = TranslationVersion::current($code, TranslationVersion::SCOPE_APP);
        $etag = 'W/"i18n-d-' . $code . '-' . ($since ?? 'x') . '-' . $version . '"';
        $headers = ['ETag' => $etag, 'Cache-Control' => 'public, max-age=' . self::MAX_AGE];

        if (in_array($etag, array_map('trim', explode(',', (string) $request->header('If-None-Match'))), true)) {
            return response('', 304, $headers);
        }
        if ($since === $version) {
            return response()->json(['version' => $version, 'full' => false, 'set' => (object) [], 'removed' => []])->withHeaders($headers);
        }

        try {
            $delta = $since === null ? null : AppDelta::since($code, $since, $version);
            if ($delta === null) {
                $strings = AppBundle::strings($code, $version);

                return response()->json([
                    'version' => $version, 'full' => true, 'direction' => $registry[$code]['direction'],
                    'strings' => (object) $strings,
                ])->withHeaders($headers);
            }
        } catch (\Throwable $e) {
            if (! \App\Support\Database\MissingTable::matches($e)) {
                throw $e;
            }

            return response()->json([
                'version' => 0, 'full' => true, 'direction' => $registry[$code]['direction'],
                'strings' => (object) [],
            ])->withHeaders($headers);
        }

        return response()->json(['version' => $version, 'full' => false, 'set' => (object) $delta['set'], 'removed' => $delta['removed']])->withHeaders($headers);
    }
}
