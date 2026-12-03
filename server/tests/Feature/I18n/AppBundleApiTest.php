<?php

namespace Tests\Feature\I18n;

use App\Models\I18n\TranslationKey;
use App\Models\I18n\TranslationValue;
use App\Models\Language;
use App\Support\I18n\TranslationBundle;
use App\Support\I18n\TranslationStats;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** I18N-8: the public endpoints the app downloads its languages from. Real HTTP kernel, real rows. */
class AppBundleApiTest extends TestCase
{
    use DatabaseTransactions;
    use I18nFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpI18n([['en', 1, 1], ['ar', 1, 0], ['tr', 0, 0], ['ru', 1, 0]]);
        DB::table('translation_keys')->delete();
        DB::table('translation_stats')->delete();
        DB::table('translation_versions')->delete();

        // the app's own keys: two with Arabic, one with none
        $dir = $this->root . '/app-assets';
        mkdir($dir);
        file_put_contents($dir . '/ar.json', json_encode(['Welcome' => 'أهلا', 'Goodbye' => 'مع السلامة'], JSON_UNESCAPED_UNICODE));
        file_put_contents($dir . '/keys.json', json_encode(['Welcome', 'Goodbye', 'Untranslated']));
        $this->importer()->importAppAssets($dir, false, false);

        // a panel-only text the server translated, in the same language
        $this->langJson('en', ['Panel only' => 'Panel only']);
        $this->langJson('ar', ['Panel only' => 'للوحة فقط']);
        $this->code('app/Admin/Screen.php', "<?php __('Panel only');");
        $this->importer()->importFiles(false, false);
        TranslationStats::recompute();
    }

    protected function tearDown(): void
    {
        $this->tearDownI18n();
        parent::tearDown();
    }

    public function test_the_bundle_holds_the_apps_own_texts_and_nothing_of_the_panel(): void
    {
        $r = $this->getJson('/api/i18n/bundle/ar')->assertOk();

        $this->assertSame(['Goodbye' => 'مع السلامة', 'Welcome' => 'أهلا'], collect($r->json('strings'))->sortKeys()->all());
        $this->assertSame('LTR' === $r->json('direction') ? 'LTR' : 'RTL', $r->json('direction'));
        $this->assertIsInt($r->json('version'));
        $this->assertNotContains('Panel only', array_keys($r->json('strings')));
        // no key that is panel-only may be reachable through the app bundle, whatever language it has a value in
        $leaks = DB::table('translation_values as v')->join('translation_keys as k', 'k.id', '=', 'v.key_id')
            ->where('k.scope_panel', 1)->where('k.scope_app', 0)->where('k.in_bundle', 0)->pluck('k.key_text')->all();
        $this->assertSame([], array_intersect($leaks, array_keys($r->json('strings'))));
    }

}
