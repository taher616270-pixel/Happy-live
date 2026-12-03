<?php

namespace Modules\Chat\Tests\LinkPreview;

use Modules\Chat\Support\LinkPreview\Clean;
use Modules\Chat\Support\LinkPreview\PageReader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** What a page says about itself must come out as words that no HTML reader could take for markup, however the markup is hidden. */
final class CleanTest extends TestCase
{
    public static function hiddenMarkup(): array
    {
        return [
            'form feed inside the tag' => ["<\x0Cimg src=x onerror=alert(1)>"],
            'vertical tab before script' => ["<\x0Bscript>alert(1)"],
            'next line character' => ["<\u{0085}img src=x onerror=alert(1)>"],
            'zero width space' => ["<\u{200B}img src=x onerror=alert(1)>"],
            'bidi override' => ["<\u{202E}img src=x onerror=alert(1)>"],
            'null byte' => ["<\x00img src=x onerror=alert(1)>"],
            'entities' => ['&lt;img src=x onerror=alert(1)&gt;'],
            'entities twice' => ['&amp;lt;img src=x onerror=alert(1)&amp;gt;'],
            'entity with a control inside' => ["&lt;\x0Cimg src=x onerror=alert(1)&gt;"],
            'plain tag' => ['<img src=x onerror=alert(1)>'],
            'script with a body' => ['<script>alert(1)</script>Hello'],
        ];
    }

    #[DataProvider('hiddenMarkup')]
    public function test_no_markup_survives(string $raw): void
    {
        $clean = Clean::text($raw, 200);

        $this->assertStringNotContainsString('<', $clean);
        $this->assertStringNotContainsString('>', $clean);
    }

    #[DataProvider('hiddenMarkup')]
    public function test_a_page_title_with_hidden_markup_is_stored_as_words(string $raw): void
    {
        $html = '<meta property="og:title" content="' . htmlspecialchars($raw, ENT_QUOTES | ENT_SUBSTITUTE) . '">';

        $read = PageReader::read($html, 'https://x.example.com/', 'text/html');
        $title = $read['title'] ?? '';

        $this->assertStringNotContainsString('<', $title);
        $this->assertStringNotContainsString('>', $title);
    }

    public function test_ordinary_words_keep_their_shape(): void
    {
        $this->assertSame('Tom & Jerry: the movie', Clean::text('Tom &amp; Jerry:   the movie', 200));
        $this->assertSame('مرحبا بالعالم', Clean::text("مرحبا\u{200F} بالعالم", 200));
        $this->assertSame('', Clean::text("\x0C\u{200B}", 200));
        $this->assertSame('a…', Clean::text('abc', 2));
    }
}
