<?php

namespace Tests\Feature\I18n;

use App\Models\I18n\TranslationKey;
use App\Models\I18n\TranslationValue;
use App\Models\Language;
use App\Support\I18n\DbBackedLoader;
use App\Support\I18n\RefreshTranslatorOnNewVersion;
use App\Support\I18n\TranslationBundle;
use App\Support\I18n\TranslationText;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Translation\FileLoader;
use Illuminate\Translation\Translator;
use Tests\TestCase;

/** I18N-2: the database layer over the language files, exercised through a real Translator (so __() and trans_choice paths). */
class DbBackedLoaderTest extends TestCase
{
    use DatabaseTransactions;
    use I18nFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpI18n();
        DB::table('translation_keys')->delete();
        DB::table('translation_versions')->delete();

        $this->langJson('en', ['Save' => 'Save', 'id_title' => 'The title']);
        $this->langJson('ar', ['Save' => 'احفظ', 'id_title' => 'العنوان']);
        $this->group('ar', 'admin', ['login' => 'دخول', 'menu' => ['home' => 'الرئيسية', 'away' => 'بعيد']]);
        $this->group('en', 'admin', ['login' => 'Login', 'menu' => ['home' => 'Home', 'away' => 'Away']]);
        $this->importer()->importFiles(false, false);
    }

    protected function tearDown(): void
    {
        $this->tearDownI18n();
        parent::tearDown();
    }

    private function translator(?DbBackedLoader $loader = null): Translator
    {
        $loader ??= new DbBackedLoader(new FileLoader(new Filesystem(), "{$this->root}/lang"));
        $loader->addNamespace('modns', "{$this->root}/module");

        return new Translator($loader, 'ar');
    }

    private function setDbValue(string $key, string $text, string $code = 'ar', ?string $ns = null, ?string $group = null, array $extra = []): void
    {
        $id = TranslationKey::where('key_hash', TranslationText::keyHash($ns, $group, $key))->firstOrFail()->id;
        TranslationValue::updateOrCreate(['key_id' => $id, 'language_code' => $code], array_replace(['text' => $text, 'origin' => TranslationValue::ORIGIN_MANUAL], $extra));
        TranslationBundle::publish($code);
    }

    public function test_a_database_value_wins_over_the_file_and_the_file_answers_where_the_database_has_nothing(): void
    {
        $this->setDbValue('Save', 'خزّن');

        $t = $this->translator();

        $this->assertSame('خزّن', $t->get('Save'));
        $this->assertSame('العنوان', $t->get('id_title'), 'untouched key still comes from the file');
    }

}
