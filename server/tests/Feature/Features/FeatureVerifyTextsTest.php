<?php

declare(strict_types=1);

namespace Tests\Feature\Features;

use App\Features\FeatureTextsCheck;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Feature\I18n\I18nFixtures;
use Tests\Support\FeatureFixture;
use Tests\Concerns\UsesAFixtureFeature;
use Tests\TestCase;

/**
 * feature:verify names the keys an enabled feature ships (Resources/i18n/app, Resources/lang) that translation_keys does not hold,
 * and says nothing is missing once they are registered.
 */
final class FeatureVerifyTextsTest extends TestCase
{
    use DatabaseTransactions;
    use I18nFixtures;
    use UsesAFixtureFeature;

    private string $mods;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpI18n([['en', 1, 1], ['ar', 1, 0]]);
        DB::table('translation_keys')->delete();
        $this->mods = $this->root . '/inst';
        $dir = $this->mods . '/Modules/JtVerify';
        mkdir($dir . '/Resources/i18n/app', 0777, true);
        file_put_contents($this->mods . '/modules_statuses.json', json_encode(['JtVerify' => true, 'JtOff' => false]));
        file_put_contents($dir . '/feature.json', json_encode([
            'contract' => '2.1', 'slug' => 'jtverify', 'kind' => 'feature', 'version' => '1.0.0',
            'name' => ['key' => 'jtverify::feature.name'], 'description' => ['key' => 'jtverify::feature.description'],
        ]));
        FeatureFixture::complete($dir);
        file_put_contents($dir . '/Resources/i18n/app/ar.json', json_encode(['Jt unread' => 'غير مقروء'], JSON_UNESCAPED_UNICODE));
        file_put_contents($dir . '/Resources/lang/ar/inbox.php', "<?php\n\nreturn ['title' => 'صندوق', 'nested' => ['a' => 'أ']];\n");
        mkdir($this->mods . '/Modules/JtOff/Resources/i18n/app', 0777, true);
        file_put_contents($this->mods . '/Modules/JtOff/feature.json', json_encode(['slug' => 'jtoff']));
        file_put_contents($this->mods . '/Modules/JtOff/Resources/i18n/app/ar.json', json_encode(['Never counted' => 'x']));
    }

    protected function tearDown(): void
    {
        $this->tearDownI18n();
        parent::tearDown();
    }

    private function check(?string $wanted = 'jtverify'): array
    {
        return (new FeatureTextsCheck($this->mods . '/Modules', $this->mods . '/modules_statuses.json'))->run($wanted);
    }

    public function test_names_the_keys_not_registered_and_ignores_a_feature_that_is_off(): void
    {
        $all = $this->check(null);

        $this->assertSame(['jtverify'], array_keys($all), 'a disabled feature is not checked');
        $this->assertSame(5, $all['jtverify']['shipped']);
        $this->assertEqualsCanonicalizing(
            ['app: Jt unread', 'lang: jtverify::feature.name', 'lang: jtverify::feature.description', 'lang: jtverify::inbox.title', 'lang: jtverify::inbox.nested.a'],
            $all['jtverify']['missing'],
        );
    }

    public function test_nothing_is_missing_once_the_feature_texts_are_imported(): void
    {
        \App\Support\I18n\TranslationImporter::forApp($this->mods . '/Modules', $this->mods . '/modules_statuses.json')->importFiles(false, refresh: true);
        \App\Support\I18n\TranslationImporter::forApp($this->mods . '/Modules', $this->mods . '/modules_statuses.json')->importOwnedAppAssets(false, refresh: true);

        $this->assertSame([], $this->check()['jtverify']['missing']);
        $this->assertGreaterThan(0, $this->check()['jtverify']['shipped']);
    }

    public function test_the_command_fails_and_lists_the_missing_keys_of_an_enabled_feature_when_its_keys_are_gone(): void
    {
        $this->fixtureFeature('QaVerify', 'qaverify', on: true);

        $exit = \Illuminate\Support\Facades\Artisan::call('feature:verify', ['feature' => 'qaverify']);
        $out = \Illuminate\Support\Facades\Artisan::output();

        $this->assertSame(1, $exit, $out);
        $this->assertStringContainsString('not registered', $out);
        $this->assertStringContainsString('i18n:sync', $out);
    }

    public function test_a_content_key_with_the_same_hash_does_not_count_as_the_ui_key_being_registered(): void
    {
        $hash = \App\Support\I18n\TranslationText::keyHash(\App\Support\I18n\TranslationText::APP_NAMESPACE, null, 'Jt unread');
        DB::table('translation_keys')->insert([
            'kind' => \App\Models\I18n\TranslationKey::KIND_CONTENT, 'source' => 1, 'namespace' => null, 'group_name' => null,
            'key_text' => 'Jt unread', 'key_hash' => $hash, 'status' => \App\Models\I18n\TranslationKey::STATUS_ACTIVE,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->assertContains('app: Jt unread', $this->check()['jtverify']['missing']);
    }
}
