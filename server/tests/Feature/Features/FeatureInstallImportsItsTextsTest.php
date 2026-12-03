<?php

declare(strict_types=1);

namespace Tests\Feature\Features;

use App\Features\FeatureInstaller;
use App\Features\FeatureRemover;
use App\Support\I18n\AppBundle;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Feature\I18n\I18nFixtures;
use Tests\Support\FeatureFixture;
use Tests\TestCase;

/**
 * feature:install enables the module a moment before it imports its texts, in the same process. The module loader keeps the switches in
 * memory from boot, so the importer used to see the new feature as off and imported nothing: the keys never reached the languages
 * screen (which then said 100%) and the app bundle never moved.
 */
final class FeatureInstallImportsItsTextsTest extends TestCase
{
    use DatabaseTransactions;
    use I18nFixtures;

    private string $mods;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpI18n([['en', 1, 1], ['ar', 1, 0]]);
        DB::table('translation_keys')->delete();
        DB::table('translation_versions')->delete();
        $this->mods = $this->root . '/inst';
        mkdir($this->mods . '/Modules/JtTexts', 0777, true);
        file_put_contents($this->mods . '/modules_statuses.json', '{}');
        file_put_contents($this->mods . '/Modules/JtTexts/feature.json', json_encode([
            'contract' => '2.1', 'slug' => 'jttexts', 'kind' => 'feature', 'version' => '1.0.0',
            'name' => ['key' => 'jttexts::feature.name'], 'description' => ['key' => 'jttexts::feature.description'],
        ]));
        file_put_contents($this->mods . '/Modules/JtTexts/module.json', json_encode(['name' => 'JtTexts', 'providers' => []]));
        FeatureFixture::complete($this->mods . '/Modules/JtTexts');
        mkdir($this->mods . '/Modules/JtTexts/Resources/i18n/app', 0777, true);
        file_put_contents($this->mods . '/Modules/JtTexts/Resources/i18n/app/ar.json', json_encode(['Jt unread' => 'غير مقروء'], JSON_UNESCAPED_UNICODE));
        file_put_contents($this->mods . '/Modules/JtTexts/Resources/lang/ar/inbox.php', "<?php\n\nreturn ['title' => 'صندوق جت'];\n");
        file_put_contents($this->mods . '/Modules/JtTexts/Resources/lang/en/inbox.php', "<?php\n\nreturn ['title' => 'Jt inbox'];\n");
        DB::table('app_features')->where('slug', 'jttexts')->delete();
    }

    protected function tearDown(): void
    {
        DB::table('app_features')->where('slug', 'jttexts')->delete();
        $this->tearDownI18n();
        parent::tearDown();
    }

    private function installer(): FeatureInstaller
    {
        return new FeatureInstaller($this->mods . '/Modules', $this->mods . '/modules_statuses.json');
    }

    public function test_the_app_texts_and_the_lang_files_of_the_feature_just_installed_are_registered_and_the_version_moves(): void
    {
        $this->assertSame(0, DB::table('translation_keys')->where('key_text', 'Jt unread')->count(), 'precondition');

        $this->installer()->apply($this->installer()->plan('jttexts'));

        $this->assertSame(1, DB::table('translation_keys')->where('key_text', 'Jt unread')->count(), 'its Resources/i18n/app key is registered');
        $this->assertSame('غير مقروء', AppBundle::build('ar')['Jt unread'] ?? null, 'and is in the bundle the app downloads');
        $this->assertArrayHasKey('ar', AppBundle::versions(), 'the ar version moved');
        $this->assertGreaterThan(0, DB::table('translation_keys')->where('namespace', 'jttexts')->where('group_name', 'inbox')->where('key_text', 'title')->count(), 'its Resources/lang key is registered too');
    }

    public function test_removing_the_feature_takes_its_app_texts_out_of_the_bundle(): void
    {
        $this->installer()->apply($this->installer()->plan('jttexts'));
        $this->assertArrayHasKey('Jt unread', AppBundle::build('ar'));

        $remover = new FeatureRemover($this->mods . '/Modules', $this->mods . '/modules_statuses.json');
        $remover->apply('jttexts', false);

        $this->assertArrayNotHasKey('Jt unread', AppBundle::build('ar'));
    }
}
