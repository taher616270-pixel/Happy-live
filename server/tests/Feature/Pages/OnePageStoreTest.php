<?php

namespace Tests\Feature\Pages;

use App\Models\Page;
use Database\Seeders\LegalDocumentsDefaultsSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * `pages` is the one store of the public pages: the five fixed ones keep their name for good and are served at /page/{name} and at the
 * old links; whatever a feature adds shares the table and the URL.
 */
class OnePageStoreTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    public function test_a_fixed_page_is_served_at_page_name_and_at_its_old_link(): void
    {
        (new LegalDocumentsDefaultsSeeder())->run();
        Page::where('name', 'about')->update(['content_en' => '<p>About the acme app</p>', 'content' => 'عن التطبيق']);
        Page::where('name', 'child-safety')->update(['content_en' => 'No minors.']);

        // one text, in the visitor's language (English here): the Arabic copy is not printed beside it
        app()->setLocale('en');
        $this->get('/page/about')->assertOk()->assertSee('About the acme app', false)->assertDontSee('عن التطبيق');
        $this->get('/about-us')->assertOk()->assertSee('About the acme app', false);
        $this->get('/child-safety')->assertOk()->assertSee('No minors.');
        $this->get('/page/no-such-page')->assertNotFound();
    }

}
