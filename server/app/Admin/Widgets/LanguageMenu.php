<?php

namespace App\Admin\Widgets;

use App\Models\Language;
use Illuminate\Contracts\Support\Renderable;

/**
 * The navbar language menu, resolved when the page renders rather than when the
 * panel boots.
 *
 * Admin::navbar(Closure) runs its closure IMMEDIATELY - laravel-admin's method
 * is a bare call_user_func, not a deferred builder. app/Admin/bootstrap.php
 * therefore used to compute both the language list and the current locale at
 * bootstrap time and hand the finished values to a view. Under Octane that file
 * is executed once per worker, before any request has been through
 * EnhancedMultiLanguage, so `$current` froze at the panel default and every
 * later request reused it.
 *
 * The visible effect: the panel switched to Arabic
 * correctly - sidebar, headings, everything - but the tick in the menu stayed on
 * English for the life of the worker, which reads as "the switch did not take".
 *
 * A Renderable fixes the ordering rather than the symptom: Navbar stores the
 * object and calls render() while building the page, by which point the request
 * has a locale.
 */
class LanguageMenu implements Renderable
{
    public function render()
    {
        return view('vendor.multi-language.language-menu', [
            // Live from the `languages` table, not from the vendor extension's
            // config array, which AppServiceProvider fills once per worker boot:
            // a language enabled from the Languages screen is in this menu on
            // the next request, with no deploy and no worker restart.
            'languages' => Language::nativeNames(),

            // The locale EnhancedMultiLanguage resolved for THIS request, not a
            // raw cookie read - a cookie holding a since-disabled code would
            // otherwise tick an entry that no longer exists.
            'current' => app()->getLocale(),
        ])->render();
    }
}
