<?php

namespace App\Http\Controllers\Api;

use App\Helpers\Common;
use App\Http\Controllers\Controller;
use App\Services\SettingsService;
use App\Support\LegalDocuments;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * The Terms of Service and the Privacy Policy as the sign-in screen reads them: no token, no account data, only the text the
 * panel holds (with the app's name put in). Cached a few minutes; a panel edit reaches the app within that time.
 */
class LegalController extends Controller
{
    private const TTL_SECONDS = 300;

    private const KEYS = ['privacy' => 'privacy_policy', 'terms' => 'terms_of_service'];

    public function show(Request $request, string $doc)
    {
        // the app names its language in ?lang; a client that only sends X-localization is answered in that language (any language of the server, with the fallback)
        $lang = \App\Models\Language::resolve($request->query('lang') ?? app()->getLocale());
        $key = self::KEYS[$doc] . '_' . $lang;

        $text = Cache::remember('legal-doc:' . $key, self::TTL_SECONDS, fn () => LegalDocuments::textFor(self::KEYS[$doc], $lang));

        return Common::apiResponse(1, __('done'), ['text' => $text], 200)
            ->header('Cache-Control', 'public, max-age=' . self::TTL_SECONDS);
    }
}
