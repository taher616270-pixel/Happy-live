<?php

namespace Modules\Live\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Modules\Live\Services\LiveStreamSettings;
use Tests\TestCase;

/**
 * The engine tab of the Third Party settings page: the Base URL box holds the address the server really uses (the saved one, or the
 * default), not a ghost text; the Webhook URL is the kit's copy field (read only, with its copy button) and says what to do with it; the
 * name UTD Stream is written as it is.
 */
class LiveEngineSettingsPageTest extends TestCase
{
    use \Modules\Live\Tests\Support\RequiresFeatures;

    /** @var list<string> */
    protected array $needsFeatures = ['Live'];

    private ?string $saved = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->saved = DB::table('settings')->where('key', LiveStreamSettings::settingKey('base_url'))->value('value');
        DB::table('settings')->where('key', LiveStreamSettings::settingKey('base_url'))->delete();
        cache()->flush();
    }

    protected function tearDown(): void
    {
        DB::table('settings')->where('key', LiveStreamSettings::settingKey('base_url'))->delete();
        if ($this->saved !== null) {
            DB::table('settings')->insert(['key' => LiveStreamSettings::settingKey('base_url'), 'value' => $this->saved, 'created_at' => now(), 'updated_at' => now()]);
        }
        cache()->flush();
        parent::tearDown();
    }

    private function page(): string
    {
        return view('live::settings.utd_stream')->render();
    }

    public function test_the_base_url_box_holds_the_default_when_nothing_is_saved(): void
    {
        $html = $this->page();

        $this->assertMatchesRegularExpression('/name="base_url"[^>]*value="' . preg_quote(e(config('live.stream.base_url')), '/') . '"/', $html);
        $this->assertDoesNotMatchRegularExpression('/name="base_url"[^>]*placeholder/', $html);
        $this->assertStringNotContainsString('Leave blank', $html);
    }

    public function test_a_saved_base_url_is_what_the_box_shows(): void
    {
        LiveStreamSettings::set('base_url', 'https://engine.example.test/api/v1');

        $this->assertStringContainsString('value="https://engine.example.test/api/v1"', $this->page());
    }

    public function test_the_webhook_url_is_the_kit_copy_field_and_says_what_to_do_with_it(): void
    {
        $html = $this->page();

        $this->assertStringContainsString('pnl-copyfield', $html);
        $this->assertStringContainsString('data-copy-from', $html);
        $this->assertMatchesRegularExpression('/id="live_webhook_url"[^>]*value="[^"]*\/api\/live-utd-stream-webhook"[^>]*readonly/', $html);
        $this->assertStringContainsString('Copy this URL and put it in the UTD Stream console to receive the events', $html);
        $this->assertStringNotContainsString('UTD-STREAM', $html);
    }
}
