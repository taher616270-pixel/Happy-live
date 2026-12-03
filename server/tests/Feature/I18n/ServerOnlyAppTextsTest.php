<?php

namespace Tests\Feature\I18n;

use App\Models\I18n\TranslationKey;
use App\Models\I18n\TranslationValue;
use App\Support\I18n\AppBundle;
use App\Support\I18n\TranslationImporter;
use App\Support\I18n\TranslationText;
use App\Support\I18n\TranslationWriter;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The server is the only source of the app's texts: the base's own and each feature's arrive by themselves, an admin's edit survives an
 * update, and every change moves the version number the app reads from /api/config/settings.
 */
class ServerOnlyAppTextsTest extends TestCase
{
    use DatabaseTransactions;
    use I18nFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpI18n([['en', 1, 1], ['ar', 1, 0]]);
        DB::table('translation_keys')->delete();
        DB::table('translation_versions')->delete();
    }

    protected function tearDown(): void
    {
        $this->tearDownI18n();
        parent::tearDown();
    }

    private function withFeatureDir(): TranslationImporter
    {
        mkdir($this->root . '/feature-app', 0777, true);
        file_put_contents($this->root . '/feature-app/ar.json', json_encode(['Send gift' => 'أرسل هدية'], JSON_UNESCAPED_UNICODE));

        return new TranslationImporter("{$this->root}/lang", [], ["{$this->root}/code"], "{$this->root}/code", [$this->root . '/feature-app']);
    }

    /** what the app reads at start: the controller behind /api/config/settings (that route sits behind sign-in, which is not what is tested here) */
    private function configVersion(): int
    {
        $data = app(\App\Http\Controllers\VersionController::class)->settings()->getData(true);

        return (int) $data['data']['i18n_versions']['ar'];
    }

    private function baseDir(array $texts): string
    {
        $dir = $this->root . '/base-app';
        @mkdir($dir);
        file_put_contents($dir . '/ar.json', json_encode($texts, JSON_UNESCAPED_UNICODE));
        file_put_contents($dir . '/keys.json', json_encode(array_keys($texts)));

        return $dir;
    }

    public function test_a_features_app_texts_come_with_it_and_leave_with_it_and_the_version_moves_each_time(): void
    {
        $dir = $this->baseDir(['Welcome' => 'أهلا']);
        $this->importer()->importAppAssets($dir, false, false);
        $v0 = AppBundle::versions()['ar'];

        $this->withFeatureDir()->importAppAssets($dir, false, false);
        $this->assertSame(['Send gift' => 'أرسل هدية', 'Welcome' => 'أهلا'], collect(AppBundle::build('ar'))->sortKeys()->all());
        $v1 = AppBundle::versions()['ar'];
        $this->assertGreaterThan($v0, $v1);

        // the feature is off: the same call without its directory retires its keys, and the bundle drops them
        $this->importer()->importAppAssets($dir, false, true, true);
        $this->assertSame(['Welcome' => 'أهلا'], AppBundle::build('ar'));
        $this->assertGreaterThan($v1, AppBundle::versions()['ar']);
    }

    public function test_an_admin_edit_survives_an_update_and_moves_the_version_config_serves(): void
    {
        $dir = $this->baseDir(['Welcome' => 'أهلا', 'Bye' => 'وداعا']);
        $this->importer()->importAppAssets($dir, false, false);
        $before = (int) $this->configVersion();

        $key = TranslationKey::query()->where('key_text', 'Welcome')->firstOrFail();
        TranslationWriter::save($key, 'ar', 'مرحبا بيك', TranslationValue::ORIGIN_MANUAL, null);

        $after = $this->configVersion();
        $this->assertGreaterThan($before, $after);
        $this->assertSame($after, AppBundle::versions()['ar']);
        $this->assertSame('مرحبا بيك', AppBundle::build('ar')['Welcome']);

        // a new app version changes both texts in the file: the one nobody edited follows the file, the edited one stays
        $dir = $this->baseDir(['Welcome' => 'أهلا وسهلا', 'Bye' => 'مع السلامة']);
        $this->importer()->importAppAssets($dir, false, true);

        $strings = AppBundle::build('ar');
        $this->assertSame('مرحبا بيك', $strings['Welcome']);
        $this->assertSame('مع السلامة', $strings['Bye']);
        $this->assertGreaterThan($after, $this->configVersion());
    }

    public function test_the_shipped_base_texts_load_on_their_own_into_the_arabic_bundle(): void
    {
        $shipped = json_decode((string) file_get_contents(database_path('i18n/app/ar.json')), true);
        $this->assertGreaterThan(200, count($shipped));

        TranslationImporter::forApp()->importOwnedAppAssets(false, refresh: false);

        $expected = array_filter($shipped, static fn ($text, $key) => $text !== $key, ARRAY_FILTER_USE_BOTH);
        $built = AppBundle::build('ar');
        $lost = array_keys(array_filter($expected, static fn ($text, $key) => ($built[$key] ?? null) !== $text, ARRAY_FILTER_USE_BOTH));
        $this->assertSame([], $lost, 'base texts that did not reach the bundle');
        $this->assertSame(TranslationText::APP_NAMESPACE, DB::table('translation_keys')->where('key_text', array_key_first($expected))->value('namespace'));
    }

    public function test_the_check_command_lists_what_the_server_lacks(): void
    {
        $this->importer()->importAppAssets($this->baseDir(['Welcome' => 'أهلا', 'Bye' => '']), false, false);
        $list = $this->root . '/used.json';
        file_put_contents($list, json_encode(['version' => 1, 'keys' => ['Welcome', 'Bye', 'Not on the server']]));

        $this->artisan('i18n:check-app-keys', ['keys' => $list, '--lang' => ['ar']])
            ->expectsOutputToContain('MISSING  Not on the server')
            ->expectsOutputToContain('NO TEXT [ar]  Bye')
            ->assertFailed();

        // "{appName}" is meant to read the same in Arabic: the shipped file carries it as equal to its key, so it is not a missing text
        $this->assertSame('{appName}', json_decode((string) file_get_contents(database_path('i18n/app/ar.json')), true)['{appName}']);
        file_put_contents($list, json_encode(['{appName}', 'ID: {id}']));
        $this->artisan('i18n:check-app-keys', ['keys' => $list, '--lang' => ['ar']])->expectsOutputToContain('MISSING  {appName}')->assertFailed();

        file_put_contents($list, json_encode(['Welcome']));
        $this->artisan('i18n:check-app-keys', ['keys' => $list, '--lang' => ['ar']])->assertSuccessful();
    }
}
