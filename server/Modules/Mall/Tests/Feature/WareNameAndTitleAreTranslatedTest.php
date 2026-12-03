<?php

namespace Modules\Mall\Tests\Feature;

use App\Models\Language;
use App\Support\I18n\ContentKeys;
use App\Support\I18n\Translated;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Mall\Models\Ware;
use Tests\TestCase;

/**
 * A product has ONE name and ONE title (the default language's); the other languages are translations of it in the translation system,
 * and the store's API says them in the reader's language.
 */
class WareNameAndTitleAreTranslatedTest extends TestCase
{
    use DatabaseTransactions;

    private function ware(string $name, string $title = ''): Ware
    {
        return Ware::create([
            'name' => $name, 'title' => $title, 'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => 4, 'get_type' => 4,
            'price' => 1, 'expire' => 7, 'num' => 1,
        ]);
    }

    private function translate(Ware $ware, string $field, string $language, string $text): void
    {
        $key = DB::table('translation_keys')->where('kind', 2)->where('key_hash', ContentKeys::hash('wares', $ware->id, $field))->first();
        $this->assertNotNull($key, "saving a product writes the translation key of its {$field}");
        DB::table('translation_values')->insert([
            'key_id' => $key->id, 'language_code' => $language, 'text' => $text, 'origin' => 1, 'reviewed' => 1, 'quarantined' => 0,
            'source_hash' => $key->source_hash, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_saving_a_product_writes_the_keys_of_its_name_and_its_title(): void
    {
        $ware = $this->ware('Rose frame', 'A frame');

        foreach (['name', 'title'] as $field) {
            $this->assertTrue(DB::table('translation_keys')->where('kind', 2)->where('key_hash', ContentKeys::hash('wares', $ware->id, $field))->exists(), $field);
        }
    }

    public function test_the_api_says_the_name_and_the_title_in_the_readers_language(): void
    {
        $other = Language::query()->where('is_default', 0)->where('is_enabled', 1)->value('code') ?? 'ar';
        $ware = $this->ware('Rose frame', 'A frame');
        $this->translate($ware, 'name', $other, 'translated name');
        $this->translate($ware, 'title', $other, 'translated title');

        app()->setLocale($other);
        $api = (new \Modules\Mall\Http\Resources\WareResource($ware))->toArray(request());
        $this->assertSame('translated name', $api['name']);
        $this->assertSame('translated title', $api['title']);

        app()->setLocale(Language::defaultCode());
        $api = (new \Modules\Mall\Http\Resources\WareResource($ware))->toArray(request());
        $this->assertSame('Rose frame', $api['name']);
        $this->assertSame('A frame', Translated::of($ware, 'title'));
    }

    public function test_a_caller_that_still_sends_the_old_english_copies_is_ignored(): void
    {
        $ware = Ware::create([
            'name' => 'Rose frame', 'name_en' => 'Old English name', 'title' => 'A frame', 'title_en' => 'Old title', 'enable' => 1, 'level' => 0, 'exp' => 0,
            'type' => 4, 'get_type' => 4, 'price' => 1, 'expire' => 7, 'num' => 1,
        ]);

        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasColumn('wares', 'name_en'));
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasColumn('wares', 'title_en'));
        app()->setLocale(Language::defaultCode());
        $this->assertSame('Rose frame', \Modules\Mall\Support\WareText::of($ware->fresh(), 'name'));
    }
}
