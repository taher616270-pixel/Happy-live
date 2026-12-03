<?php

namespace App\Http\Controllers;

use App\Contracts\PageCatalog;
use App\Models\DeleteAccount;
use App\Services\SettingsService;
use Illuminate\Support\Str;

/**
 * Every public page at one URL, /page/{name}: the five fixed pages and whatever a feature adds to the same table. The old links
 * (/privacy-policy, /terms-of-service, /about-us, /child-safety, /delete-account) are kept, since stores and e-mails point at them.
 */
class PublicPageController extends Controller
{
    private const TITLES = [
        'about' => 'About Us',
        'privacy' => 'Privacy Policy',
        'terms' => 'Terms of Service',
        'child-safety' => 'Child Safety Standards',
        'delete-account' => 'Delete Account',
    ];

    public function __construct(private PageCatalog $pages) {}

    public function show(string $name)
    {
        abort_if($this->pages->find($name) === null, 404);

        return $this->render($name);
    }

    public function fixed(string $name)
    {
        return $this->render($name);
    }

    private function render(string $name)
    {
        // ONE text, in the visitor's language, with the fallback
        $text = (string) $this->pages->render($name);
        $brand = SettingsService::brandName();
        // the language the text is really written in (a visitor whose language has no translation is shown the fallback): the direction follows it
        $row = $this->pages->find($name);
        $textLang = $row === null ? app()->getLocale() : \App\Support\LegalDocuments::pageShown($row, \App\Models\Language::resolve(app()->getLocale()))[1];

        if ($name === 'delete-account') {
            return view('deleteAccount', [
                'brand' => $brand,
                'data' => DeleteAccount::get(),
                'pageText' => $text,
                'textLang' => $textLang,
            ]);
        }

        return view('public.text_page', [
            'pageTitle' => __(self::TITLES[$name] ?? Str::headline($name)),
            'brand' => $brand,
            'text' => $text,
            'textLang' => $textLang,
        ]);
    }
}
