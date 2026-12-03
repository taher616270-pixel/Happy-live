<?php

namespace Modules\Chat\Tests\LinkPreview;

use Modules\Chat\Support\LinkPreview\Clean;
use Modules\Chat\Support\LinkPreview\PageReader;
use PHPUnit\Framework\TestCase;

/** What a page says about itself is read and made plain words before anything is stored. */
final class PageReaderTest extends TestCase
{
    private const URL = 'https://news.example.com/a/b';

    public function test_open_graph_gives_title_description_and_picture(): void
    {
        $html = '<html><head><title>Plain title</title>'
            . '<meta property="og:title" content="The OG title">'
            . '<meta property="og:description" content="The OG description">'
            . '<meta property="og:image" content="https://cdn.example.com/p.jpg"></head></html>';

        $this->assertSame(
            ['title' => 'The OG title', 'description' => 'The OG description', 'image' => 'https://cdn.example.com/p.jpg'],
            PageReader::read($html, self::URL),
        );
    }

    public function test_the_twitter_card_and_then_the_plain_tags_are_the_fallbacks(): void
    {
        $twitter = '<meta name="twitter:title" content="Tw title"><meta name="twitter:description" content="Tw desc"><meta name="twitter:image" content="/t.png">';
        $this->assertSame(['title' => 'Tw title', 'description' => 'Tw desc', 'image' => 'https://news.example.com/t.png'], PageReader::read("<head>{$twitter}</head>", self::URL));

        $plain = '<head><title> Just a title </title><meta name="description" content="Just a description"></head>';
        $this->assertSame(['title' => 'Just a title', 'description' => 'Just a description', 'image' => null], PageReader::read($plain, self::URL));
    }

    public function test_a_page_with_no_words_gives_no_card(): void
    {
        $this->assertNull(PageReader::read('<html><head></head><body>hello</body></html>', self::URL));
        $this->assertNull(PageReader::read('', self::URL));
        $this->assertNull(PageReader::read('<head><meta property="og:image" content="https://x.example.com/i.png"></head>', self::URL));
    }

    public function test_a_description_with_no_title_becomes_the_title(): void
    {
        $card = PageReader::read('<head><meta name="description" content="Only a description here"></head>', self::URL);

        $this->assertSame('Only a description here', $card['title']);
    }

    public function test_tags_scripts_and_entities_in_the_text_are_made_plain(): void
    {
        $html = '<head><meta property="og:title" content="&lt;script&gt;alert(1)&lt;/script&gt;Hello &amp;amp; &lt;b&gt;bold&lt;/b&gt;">'
            . '<meta property="og:description" content="x &lt;img src=x onerror=alert(1)&gt; y"></head>';

        $card = PageReader::read($html, self::URL);

        $this->assertStringNotContainsString('<', $card['title']);
        $this->assertStringNotContainsString('<', $card['description']);
        $this->assertStringContainsString('Hello', $card['title']);
        $this->assertStringNotContainsString('onerror', $card['description']);
    }

    public function test_control_and_direction_forcing_characters_are_removed_and_spaces_collapse(): void
    {
        $text = "A\u{202E}B\u{200B}C\u{0000}D\u{0007}\n\n  E\t\tF\u{FEFF}";

        $this->assertSame('ABCD E F', Clean::text($text, 100));
    }

    public function test_long_text_is_cut_with_an_ellipsis(): void
    {
        $out = Clean::text(str_repeat('ab ', 300), 50);

        $this->assertSame(50, mb_strlen($out));
        $this->assertStringEndsWith('…', $out);
        $this->assertSame(PageReader::TITLE_MAX, mb_strlen(PageReader::read('<title>' . str_repeat('x', 900) . '</title>', self::URL)['title']));
    }

    public function test_a_picture_address_that_is_not_http_is_dropped(): void
    {
        foreach (['javascript:alert(1)', 'data:image/png;base64,AAAA', 'file:///etc/passwd', 'ftp://x.example.com/i.png'] as $src) {
            $card = PageReader::read('<head><title>T</title><meta property="og:image" content="' . $src . '"></head>', self::URL);

            $this->assertNull($card['image'], $src);
        }
    }

    public function test_a_relative_picture_is_resolved_against_the_page(): void
    {
        $card = PageReader::read('<head><title>T</title><meta property="og:image" content="../img/p.jpg"></head>', 'https://news.example.com/a/b/c.html');

        $this->assertSame('https://news.example.com/a/img/p.jpg', $card['image']);
    }

    public function test_arabic_text_in_a_windows_1256_page_is_converted(): void
    {
        $title = iconv('UTF-8', 'Windows-1256', 'أخبار اليوم');
        $html = '<html><head><meta charset="windows-1256"><title>' . $title . '</title></head></html>';

        $this->assertSame('أخبار اليوم', PageReader::read($html, self::URL)['title']);
        $this->assertSame('أخبار اليوم', PageReader::read('<title>' . $title . '</title>', self::URL, 'text/html; charset=windows-1256')['title']);
    }

    public function test_invalid_utf8_does_not_break_the_reader(): void
    {
        $card = PageReader::read("<title>Caf\xE9 \xC3\x28 ok</title>", self::URL, 'text/html; charset=utf-8');

        $this->assertTrue(mb_check_encoding($card['title'], 'UTF-8'));
    }
}
