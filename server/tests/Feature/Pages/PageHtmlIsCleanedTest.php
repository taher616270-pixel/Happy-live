<?php

namespace Tests\Feature\Pages;

use App\Contracts\PageCatalog;
use App\Models\Page;
use App\Support\HtmlSanitizer;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The text of a public page is HTML an admin wrote and anyone can open (/page/{name}): script, event handlers, javascript: addresses and
 * frames are cleaned when it is saved and again when it is shown, and the page itself is served with a Content-Security-Policy that runs no script.
 */
class PageHtmlIsCleanedTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    /** @return array<string, array{0:string, 1:string}> attack => what must be gone from the cleaned text */
    public static function attacks(): array
    {
        return [
            'script tag' => ['<p>hi</p><script>alert(1)</script>', 'script'],
            'script in caps with attributes' => ['<SCRIPT src=//evil.test/x.js></SCRIPT>', 'evil.test'],
            'img onerror' => ['<img src="x" onerror="alert(1)">', 'onerror'],
            'a onclick' => ['<a href="https://ok.test" onclick="steal()">x</a>', 'onclick'],
            'body onload via svg' => ['<svg onload="alert(1)"><circle/></svg>', 'onload'],
            'javascript href' => ['<a href="javascript:alert(1)">x</a>', 'javascript'],
            'javascript href with a tab' => ["<a href=\"java\tscript:alert(1)\">x</a>", 'script:'],
            'javascript href with entities' => ['<a href="jav&#x61;script&colon;alert(1)">x</a>', 'script:'],
            'javascript href with a leading space' => ['<a href=" javascript:alert(1)">x</a>', 'javascript'],
            'vbscript href' => ['<a href="vbscript:msgbox(1)">x</a>', 'vbscript'],
            'data url image' => ['<img src="data:text/html;base64,PHNjcmlwdD4=">', 'data:'],
            'data url link' => ['<a href="data:text/html,<script>alert(1)</script>">x</a>', 'data:'],
            'iframe' => ['<iframe src="https://evil.test"></iframe>text', 'iframe'],
            'object and embed' => ['<object data="x"></object><embed src="x">', 'embed'],
            'form' => ['<form action="https://evil.test"><input name="a"></form>', 'evil.test'],
            'base tag' => ['<base href="https://evil.test/">', 'evil.test'],
            'meta refresh' => ['<meta http-equiv="refresh" content="0;url=https://evil.test">', 'refresh'],
            'style attribute' => ['<p style="background:url(javascript:alert(1))">x</p>', 'style'],
            'style tag' => ['<style>@import "https://evil.test/a.css"</style><p>x</p>', 'evil.test'],
            'conditional comment' => ['<!--[if IE]><script>alert(1)</script><![endif]-->', 'script'],
            'nested broken tags' => ['<scr<script>ipt>alert(1)</scr</script>ipt>', '<script'],
            'math tag' => ['<math><mtext><script>alert(1)</script></mtext></math>', 'script'],
        ];
    }

    #[DataProvider('attacks')]
    public function test_an_attack_is_gone_from_the_cleaned_text(string $dirty, string $mustNotRemain): void
    {
        $clean = HtmlSanitizer::clean($dirty);

        $this->assertStringNotContainsStringIgnoringCase($mustNotRemain, $clean, "left in: {$clean}");
    }

    public function test_a_page_is_cleaned_when_it_is_saved_by_any_writer(): void
    {
        $created = Page::create(['name' => 'xss-created', 'content' => '<p>ar</p><script>alert(1)</script>', 'content_en' => '<img src=x onerror=alert(1)>ok', 'is_system' => 0]);
        $this->assertStringNotContainsString('script', (string) $created->fresh()->content);
        $this->assertStringNotContainsString('onerror', (string) $created->fresh()->content_en);

        $created->update(['content' => '<a href="javascript:alert(1)">x</a>']);
        $this->assertStringNotContainsString('javascript', (string) $created->fresh()->content);

        $custom = app(PageCatalog::class)->createCustom('xss-custom', '<iframe src="https://evil.test"></iframe><p>kept</p>');
        $this->assertStringNotContainsString('iframe', (string) $custom->fresh()->content);
        $this->assertStringContainsString('<p>kept</p>', (string) $custom->fresh()->content);

        $custom = app(PageCatalog::class)->updateCustom($custom->id, ['content_en' => '<svg onload=alert(1)></svg>text']);
        $this->assertStringNotContainsString('onload', (string) $custom->fresh()->content_en);
    }

}
