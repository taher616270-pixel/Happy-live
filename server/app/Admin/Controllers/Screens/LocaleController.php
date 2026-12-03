<?php

namespace App\Admin\Controllers\Screens;

use App\Admin\Controllers\Concerns\MultiLanguagePortalTrait;
use Illuminate\Routing\Controller;

/**
 * The language switch (POST .../locale) and the login page's language list, for every panel (admin, preview, tenant,
 * area, feature portal): one class. It held nothing of its own in any portal - the four per-portal
 * MultiLanguageController classes were this body four times - so the portals' classes are now empty subclasses of it:
 * their names stay, because the route table (and tests/Fixtures/portal-routes) names them as the action, until the
 * alias classes are removed with a golden regeneration that says so.
 */
class LocaleController extends Controller
{
    use MultiLanguagePortalTrait;
}
