<?php

namespace Database\Seeders;

use App\Models\Page;
use App\Services\Pages\EloquentPageCatalog;
use App\Support\LegalDocuments;
use Illuminate\Database\Seeder;

/**
 * The five fixed public pages a base installs with (about, privacy, terms, child-safety, delete-account) and the general Terms of Service
 * and Privacy Policy text of the first two (the sign-in screen links to both, and an empty page is worse than a general one).
 *
 * A row is created when missing; a text is filled only when the page holds nothing for that language (a blank is what the panel saves
 * for a field left empty). A text the admin wrote is never touched, so this is safe on every deploy.
 */
class LegalDocumentsDefaultsSeeder extends Seeder
{
    public function run(): void
    {
        foreach (EloquentPageCatalog::SYSTEM as $name) {
            $page = Page::query()->where('name', $name)->orderBy('id')->first()
                ?? Page::create(['name' => $name, 'is_system' => 1]);
            if (! $page->is_system) {
                $page->is_system = 1;
                $page->save();
            }
        }

        foreach (LegalDocuments::defaults() as $key => $text) {
            $page = Page::query()->where('name', LegalDocuments::pageOf($key))->orderBy('id')->first();
            $column = str_ends_with($key, '_ar') ? 'content' : 'content_en';

            if ($page !== null && trim((string) $page->{$column}) === '') {
                $page->{$column} = $text;
                $page->save();
            }
        }

        // The Arabic text of a page is its `content` column; the translation screen counts a language by values, so the Arabic text also
        // stands as the "ar" value of the English one (only where nobody has written one yet).
        if (\App\Models\Language::query()->where('code', 'ar')->exists() && \App\Models\Language::defaultCode() !== 'ar') {
            foreach (array_unique(array_map([LegalDocuments::class, 'pageOf'], array_keys(LegalDocuments::defaults()))) as $name) {
                $page = Page::query()->where('name', $name)->orderBy('id')->first();
                if ($page === null || trim((string) $page->content) === '' || trim((string) $page->content_en) === '') {
                    continue;
                }
                $key = \App\Support\I18n\ContentKeys::ensure('pages', $page->id, 'content_en', (string) $page->content_en);
                try {
                    \App\Support\I18n\TranslationWriter::save($key, 'ar', (string) $page->content, \App\Models\I18n\TranslationValue::ORIGIN_FILE, null, null, null, false, false, true);
                } catch (\App\Support\I18n\TranslationRejected) {
                    // the text carries markup the source does not: it stays a gap the panel shows, not a value
                }
            }
        }
    }
}
