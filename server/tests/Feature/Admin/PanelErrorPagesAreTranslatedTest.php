<?php

namespace Tests\Feature\Admin;

use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/**
 * The panel has no error views of its own: a missing page, an expired form, a throttled login all print the framework's pages, whose title
 * and message are __('Not Found'), __('Too Many Requests')... The Arabic panel showed them in English because only 'Forbidden' had an Arabic
 * text. Each page is rendered through the real handler, the way the panel's own request reaches it.
 */
class PanelErrorPagesAreTranslatedTest extends TestCase
{
    /** status => the English text the framework's page asks for */
    private const PAGES = [
        401 => 'Unauthorized',
        402 => 'Payment Required',
        404 => 'Not Found',
        419 => 'Page Expired',
        429 => 'Too Many Requests',
        500 => 'Server Error',
        503 => 'Service Unavailable',
    ];

    private function page(int $status): string
    {
        $request = Request::create('/' . trim((string) config('admin.route.prefix'), '/') . '/qa-no-such-page', 'GET');

        return app(ExceptionHandler::class)->render($request, new HttpException($status))->getContent();
    }

    public function test_every_page_the_panel_can_print_has_an_arabic_text_and_an_english_one(): void
    {
        foreach ([['ar', 'lang/ar.json'], ['en', 'lang/en.json']] as [$locale, $file]) {
            $texts = json_decode((string) file_get_contents(resource_path($file)), true);
            foreach (self::PAGES as $status => $english) {
                $this->assertArrayHasKey($english, $texts, "{$file} has no text for the {$status} page");
                $this->assertNotSame('', trim((string) $texts[$english]));
            }
        }
    }

    public function test_the_arabic_panel_prints_each_error_page_in_arabic(): void
    {
        app()->setLocale('ar');
        $arabic = json_decode((string) file_get_contents(resource_path('lang/ar.json')), true);

        foreach (self::PAGES as $status => $english) {
            $html = $this->page($status);

            $this->assertStringContainsString((string) $arabic[$english], $html, "the {$status} page");
            $this->assertStringNotContainsString($english, $html, "the {$status} page still shows '{$english}'");
        }
    }

    public function test_the_english_panel_keeps_the_framework_wording(): void
    {
        app()->setLocale('en');

        foreach (self::PAGES as $status => $english) {
            $this->assertStringContainsString($english, $this->page($status), "the {$status} page");
        }
    }
}
