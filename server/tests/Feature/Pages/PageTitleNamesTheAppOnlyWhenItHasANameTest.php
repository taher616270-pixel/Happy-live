<?php

namespace Tests\Feature\Pages;

use App\Models\Setting;
use Database\Seeders\LegalDocumentsDefaultsSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The title of a public page ("Terms of Service — <app>") and of the download page ("<app> - Download App") joins the page to the app's name with a
 * dash. An install that has not been given a name yet (no panel title, no name in its env) printed the dash with nothing after it - "Terms of Service — "
 * and " - Download App" - in the browser tab: the dash is written only when there is a name.
 */
class PageTitleNamesTheAppOnlyWhenItHasANameTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        (new LegalDocumentsDefaultsSeeder())->run();
    }

    /** the install that has no name yet: no panel title in any language, none in the env */
    private function noName(): void
    {
        DB::table('settings')->where('key', 'like', 'app_title%')->delete();
        config(['app.name_from_env' => null, 'app.name_en_from_env' => null, 'app.name_ar_from_env' => null]);
        Cache::flush();
    }

    private function named(string $name): void
    {
        $this->noName();
        Setting::updateOrCreate(['key' => 'app_title_en'], ['value' => $name]);
        Cache::flush();
    }

    private function titleOf(string $html): string
    {
        $this->assertSame(1, preg_match('#<title>(.*?)</title>#su', $html, $found), 'the page has a title');

        return $found[1];
    }

    public function test_a_public_page_of_an_app_with_no_name_is_titled_by_the_page_alone(): void
    {
        $this->noName();

        $title = $this->titleOf($this->get('/terms-of-service')->assertOk()->getContent());

        $this->assertSame(__('Terms of Service'), $title);
    }

    public function test_a_public_page_of_a_named_app_joins_the_page_and_the_name(): void
    {
        $this->named('Acme');

        $title = $this->titleOf($this->get('/terms-of-service')->assertOk()->getContent());

        $this->assertSame(__('Terms of Service') . ' — Acme', $title);
    }

    public function test_the_download_page_of_an_app_with_no_name_is_titled_by_the_words_alone(): void
    {
        $this->noName();

        $title = $this->titleOf($this->get('/deeplink')->assertOk()->getContent());

        $this->assertSame(__('Download App'), $title);
    }

    public function test_the_download_page_of_a_named_app_joins_the_name_and_the_words(): void
    {
        $this->named('Acme');

        $title = $this->titleOf($this->get('/deeplink')->assertOk()->getContent());

        $this->assertSame('Acme - ' . __('Download App'), $title);
    }

    public function test_a_name_made_of_blanks_is_no_name(): void
    {
        $page = view('public.text_page', ['pageTitle' => 'Terms', 'brand' => "  \t ", 'text' => ''])->render();
        $download = view('general.deeplink', ['appName' => "  \t ", 'androidLink' => null, 'iosLink' => null, 'huaweiLink' => null, 'openAppUrl' => null])->render();

        $this->assertSame('Terms', $this->titleOf($page));
        $this->assertSame(__('Download App'), $this->titleOf($download));
    }
}
