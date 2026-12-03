<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Page extends Model
{
    use \App\Models\Concerns\TranslatableContent;

    protected $guarded = [];

    /** the English copy is the source the other languages are translated from (the translation screen's "pages"); the Arabic copy is `content` */
    protected function translatableFields(): array
    {
        return ['content_en' => ['max_length' => 65535]];
    }

    protected $casts = ['is_system' => 'boolean'];

    protected static function boot()
    {
        parent::boot();

        // The sign-in screen's text endpoint keeps the Terms and the Privacy Policy for a few minutes; an edit must reach it now.
        // What an admin types here is HTML shown to everyone: it is cleaned when it is saved, whoever saves it (the Pages screen, the custom pages).
        static::saving(function (Page $page) {
            foreach (['content', 'content_en'] as $field) {
                if ($page->isDirty($field) && is_string($page->{$field})) {
                    $page->{$field} = \App\Support\HtmlSanitizer::clean($page->{$field});
                }
            }
        });
        static::saved(fn () => static::forgetLegalCache());
        static::deleted(fn () => static::forgetLegalCache());
    }

    public static function forgetLegalCache(): void
    {
        foreach (['terms_of_service', 'privacy_policy'] as $doc) {
            foreach (array_unique(array_merge(['ar', 'en'], \App\Models\Language::enabledCodes())) as $lang) {
                Cache::forget('legal-doc:' . $doc . '_' . $lang);
            }
        }
    }
}
