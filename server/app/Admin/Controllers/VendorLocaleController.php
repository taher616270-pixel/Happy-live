<?php

namespace App\Admin\Controllers;

use App\Admin\Controllers\Screens\LocaleController;
use KevinSoft\MultiLanguage\Http\Controllers\MultiLanguageController as VendorMultiLanguageController;

/**
 * The package's own route (POST admin/locale) is answered by the one language-switch controller: a locale that is not text
 * (locale[]=1) is a refusal there, not a type error. Its login page stays the package's.
 */
class VendorLocaleController extends VendorMultiLanguageController
{
    public function locale()
    {
        return app(LocaleController::class)->locale();
    }
}
