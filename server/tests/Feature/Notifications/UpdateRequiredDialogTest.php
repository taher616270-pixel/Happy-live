<?php

namespace Tests\Feature\Notifications;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * A forced update tells the app what to show (app_update_required) in the request's language; no forced update, no notice.
 *
 * It is forced only where the platform has a Store URL: the dialog is closed to everything but one button that opens that URL, so a forced update with the
 * URL empty locks the user inside the app. The panel refuses to turn the switch on without a URL, but a switch saved on before that rule, or a URL emptied
 * after, is data the answer has to read as "not forced".
 */
class UpdateRequiredDialogTest extends TestCase
{
    use DatabaseTransactions;
    use \Tests\Concerns\IsolatesAppSettingsFile;

    private const STORE = 'https://play.google.com/store/apps/details?id=com.example.app';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->backupAppSettingsFiles(json_encode([
            'android_current_version' => 40, 'android_min_version' => 100, 'android_update_required' => 1,
            'ios_current_version' => 40, 'ios_min_version' => 100, 'ios_update_required' => 1,
            'huawei_current_version' => 40, 'huawei_min_version' => 100, 'huawei_update_required' => 1,
        ]));
        $this->storeUrl('android', self::STORE);
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
    }

    protected function tearDown(): void
    {
        $this->restoreAppSettingsFiles();
        parent::tearDown();
    }

    /** the Store URL of a platform as the panel saves it (the settings table); null = the platform has none */
    private function storeUrl(string $os, ?string $url): void
    {
        DB::table('settings')->where('key', $os . '_link')->delete();
        if ($url !== null) {
            DB::table('settings')->insert(['key' => $os . '_link', 'value' => $url]);
        }
        Cache::flush();
    }

    public function test_a_build_below_the_forced_minimum_gets_the_dialog_text(): void
    {
        $json = $this->postJson('api/config/app-check', ['OS' => 'Android', 'version' => 50, 'version_name' => '1.0.50'])->assertOk()->json();

        $this->assertTrue($json['is_force']);
        $this->assertSame('Update required', $json['update_notice']['title']);
        $this->assertStringStartsWith('Please update ', $json['update_notice']['body']);
        $this->assertStringNotContainsString('{', $json['update_notice']['body']);
    }

    /** @return array<string,array{0:string,1:string}> the OS the app sends, the key of its Store URL */
    public static function platforms(): array
    {
        return ['Android' => ['Android', 'android'], 'IOS' => ['IOS', 'ios'], 'Huawei' => ['Huawei', 'huawei']];
    }

    #[DataProvider('platforms')]
    public function test_a_forced_update_with_no_store_url_forces_nobody(string $os, string $key): void
    {
        $this->storeUrl($key, self::STORE);
        $this->assertTrue($this->postJson('api/config/app-check', ['OS' => $os, 'version' => 50])->assertOk()->json('is_force'), 'with a URL it is forced: the control');

        foreach ([null, '', '   '] as $empty) {
            $this->storeUrl($key, $empty);

            $json = $this->postJson('api/config/app-check', ['OS' => $os, 'version' => 50])->assertOk()->json();

            $this->assertFalse($json['is_force'], $os . ' with the URL ' . var_export($empty, true) . ': a dialog with a button that opens nothing');
            $this->assertArrayNotHasKey('update_notice', $json);
        }
    }

    public function test_the_url_of_one_platform_does_not_open_the_lock_of_another(): void
    {
        $this->storeUrl('android', self::STORE);
        $this->storeUrl('ios', null);

        $this->assertTrue($this->postJson('api/config/app-check', ['OS' => 'Android', 'version' => 50])->json('is_force'));
        $this->assertFalse($this->postJson('api/config/app-check', ['OS' => 'IOS', 'version' => 50])->json('is_force'));
    }
}
