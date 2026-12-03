<?php

namespace Tests\Feature\I18n;

use App\Models\I18n\TranslationKey;
use App\Models\I18n\TranslationValue;
use App\Models\I18n\TranslationVersion;
use App\Models\Language;
use App\Support\I18n\LanguageDeletionRefused;
use App\Support\I18n\LanguageIsDeleted;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * I18N-1: a client may delete any language - including the 20 that ship - and the one thing that stops it is the fallback chain
 * (the default and the last enabled language). Deletion is soft, restorable, and keeps the translations for the retention window.
 */
class LanguageLifecycleTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        DB::table('languages')->delete();
        foreach ([['en', 1, 1], ['ar', 1, 0], ['ru', 1, 0], ['fa', 0, 0]] as [$code, $enabled, $default]) {
            DB::table('languages')->insert([
                'code' => $code, 'name' => strtoupper($code), 'native_name' => strtoupper($code), 'direction' => 'LTR',
                'is_enabled' => $enabled, 'is_default' => $default, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        Language::flushRegistry();
    }

    private function lang(string $code): Language
    {
        return Language::withTrashed()->where('code', $code)->firstOrFail();
    }

    public function test_the_default_language_refuses_to_be_deleted(): void
    {
        try {
            $this->lang('en')->delete();
            $this->fail('the default language was deleted');
        } catch (LanguageDeletionRefused $e) {
            $this->assertSame(LanguageDeletionRefused::IS_DEFAULT, $e->reason);
        }

        $this->assertFalse($this->lang('en')->trashed());
    }

}
