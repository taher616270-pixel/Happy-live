<?php

namespace Tests\Feature\I18n;

use App\Models\I18n\TranslationKey;
use App\Models\I18n\TranslationValue;
use App\Models\I18n\TranslationVersion;
use App\Support\I18n\TranslationGuard;
use App\Support\I18n\TranslationRejected;
use App\Support\I18n\TranslationText;
use App\Support\I18n\TranslationWriter;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** I18N-4 / P1: every writer (person, sheet, AI, file) stores through TranslationWriter, so none can skip the rule. */
class TranslationWriterTest extends TestCase
{
    use DatabaseTransactions;
    use I18nFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpI18n([['en', 1, 1], ['ar', 1, 0], ['tr', 1, 0]]);
        DB::table('translation_keys')->delete();
        DB::table('translation_versions')->delete();
    }

    protected function tearDown(): void
    {
        $this->tearDownI18n();
        parent::tearDown();
    }

    private function key(string $source = 'Welcome :name'): TranslationKey
    {
        return TranslationKey::firstOrCreate(['kind' => TranslationKey::KIND_UI, 'key_hash' => sha1($source)], [
            'source' => TranslationKey::SOURCE_JSON, 'key_text' => $source,
            'source_text' => $source, 'source_hash' => TranslationText::sourceHash($source),
        ]);
    }

    public function test_the_same_rule_stops_a_hostile_text_from_every_origin(): void
    {
        $key = $this->key('Welcome :name');
        $before = TranslationValue::count();

        foreach ([TranslationValue::ORIGIN_MANUAL, TranslationValue::ORIGIN_IMPORT, TranslationValue::ORIGIN_FILE] as $origin) {
            foreach (['أهلاً :name <script>alert(1)</script>', 'أهلاً :name <img src=x onerror=alert(1)>', 'أهلاً', 'أهلاً :name https://evil.test'] as $hostile) {
                try {
                    TranslationWriter::save($key, 'ar', $hostile, $origin);
                    $this->fail("origin {$origin} stored: {$hostile}");
                } catch (TranslationRejected $e) {
                    $this->assertNotSame([], $e->codes);
                }
            }
        }

        $this->assertSame($before, TranslationValue::count(), 'nothing was written by any refused attempt');
    }

}
