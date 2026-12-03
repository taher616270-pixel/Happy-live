<?php

namespace App\Admin\Controllers\Concerns;

use App\Http\Middleware\EnhancedMultiLanguage;
use App\Models\Language;
use Illuminate\Support\Facades\Request;

/**
 * Locale-cookie screen duplicated byte-for-byte across four portal trees
 * (the platform panel and the portals the features register). There is no
 * scope predicate here at all — just a cookie writer and the login-view
 * renderer — so the four copies had nothing left to diverge on.
 *
 * Both halves read App\Models\Language, not the vendor extension's config
 * array: that array is a snapshot AppServiceProvider takes once per Octane
 * worker boot, so a language enabled from the Languages screen was accepted by
 * the API and the event pages (which resolve live) while this endpoint kept
 * rejecting it until the workers restarted.
 */
trait MultiLanguagePortalTrait
{
    public function locale()
    {
        $locale = Request::input('locale');

        if (Language::isEnabled(is_string($locale) ? $locale : null)) {
            return response('ok')->cookie(EnhancedMultiLanguage::COOKIE, $locale);
        }
    }

    public function getLogin()
    {
        $test = request()->query('redirect_url');

        // Native names, so the switcher reads اردو / हिन्दी to the person who
        // needs it. getLocale() is already the decision EnhancedMultiLanguage
        // made for this request — re-reading the cookie here is what let the
        // highlighted button disagree with the page it was on.
        $languages = Language::nativeNames();
        $current = app()->getLocale();

        return view("login", compact('languages', 'current', 'test'));
    }
}
