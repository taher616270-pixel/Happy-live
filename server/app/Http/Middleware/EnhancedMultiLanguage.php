<?php

namespace App\Http\Middleware;

use App\Models\Language;
use Closure;
use Illuminate\Http\Request;

/**
 * The one place a panel/portal request decides its language.
 *
 * Every panel and portal route group (the platform panel and the portals
 * the features register) reaches this class through the
 * 'multiLanguage' alias, and nothing downstream re-decides: the login screens,
 * the navbar switcher and the RTL gate all read app()->getLocale() and
 * App\Models\Language, never a list of their own.
 *
 * Two things this deliberately does NOT do:
 *
 *  - It does not carry a language list. It hands the requested code to
 *    Language::resolve(), the same call the API middleware and the public
 *    event pages make, so a language enabled from the Languages screen is live
 *    on the next request with no deploy, no config edit and no worker restart.
 *    The list used to come from config('admin.extensions.multi-language.
 *    languages'), which AppServiceProvider fills once per Octane worker boot -
 *    so enabling Urdu left the switcher on yesterday's list until the workers
 *    were restarted.
 *
 *  - It does not name a fallback language. The no-signal default is the row
 *    the owner marked as default in that same screen (Language::defaultCode()).
 *    It used to be a literal 'ar', which is the wrong panel for every buyer who
 *    is not Arabic.
 */
class EnhancedMultiLanguage
{
    public const COOKIE = 'locale';

    /**
     * Where an explicit choice can arrive from, in priority order. A hit here
     * is remembered (cookie + session); a cookie/session hit is not re-written.
     */
    private const EXPLICIT_SOURCES = [
        ['input', 'locale'],
        ['header', 'X-Locale'],
        ['header', Localization::HEADER],
    ];

    public function handle(Request $request, Closure $next)
    {
        $requested = $this->explicitChoice($request);
        $remember = $requested !== null;

        if ($requested === null) {
            $requested = $request->cookie(self::COOKIE)
                ?: $request->session()->get(self::COOKIE);
        }

        // Unknown, disabled or malformed codes collapse to the panel default
        // here rather than reaching setLocale() - the translator's file loader
        // require()s "{path}/{locale}/{group}.php".
        $locale = Language::resolve(is_string($requested) ? $requested : null);

        app()->setLocale($locale);

        // The vendor extension registers its own POST admin/locale in a
        // booted() callback that runs BEFORE app/Admin/routes.php, so it - not
        // the app's own MultiLanguageController - is what answers the
        // switcher click on /admin (measured with route:list). That controller validates against
        // config('admin.extensions.multi-language.languages'), which
        // AppServiceProvider fills once per Octane worker boot. Refreshing it
        // here, from the same table everything else reads, is what stops a
        // language enabled today from being rejected by a worker that started
        // yesterday. The vendor package is the only reader left.
        config(['admin.extensions.multi-language.languages' => Language::getEnabledLanguages()]);

        if ($remember && $locale === $requested) {
            cookie()->queue(self::COOKIE, $locale, 525600);
        }

        // Written on every request, not only on a switch: the session is what
        // survives a cookie the browser drops, and it has to follow a language
        // the owner has since disabled back down to the default.
        $request->session()->put(self::COOKIE, $locale);

        return $next($request);
    }

    private function explicitChoice(Request $request): ?string
    {
        foreach (self::EXPLICIT_SOURCES as [$kind, $key]) {
            $value = $kind === 'input' ? $request->input($key) : $request->header($key);

            if (is_string($value) && $value !== '') {
                return $value;
            }
        }

        return null;
    }
}
