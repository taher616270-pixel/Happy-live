<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Admin\Grid\KitCell;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * KitCell::amount($n, $iconUrl, $alt): a number in Latin digits and a currency icon on one line. The number alone when there is no icon (or no safe one); the
 * url and the alt are escaped; an address SafeUrl refuses is never drawn.
 */
final class KitCellAmountTest extends TestCase
{
    public function test_a_number_is_written_with_thousands_separators_and_no_icon_means_the_number_alone(): void
    {
        $html = KitCell::amount(1234567);

        $this->assertStringContainsString('>1,234,567</bdi>', $html);
        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringContainsString('dir="ltr"', $html, 'digits read left to right inside a right-to-left row');
    }

    public function test_the_icon_sits_in_the_same_inline_box_as_the_number(): void
    {
        $html = KitCell::amount(1500, 'https://cdn.example/coin.png', 'Coins');

        $this->assertMatchesRegularExpression('#^<span class="pnl-amount"><img class="pnl-amount__ic" src="https://cdn.example/coin.png" alt="Coins"[^>]*><bdi dir="ltr" class="pnl-num">1,500</bdi></span>$#', $html);
    }

    #[DataProvider('numbers')]
    public function test_whole_numbers_show_no_decimals_and_fractions_at_most_two(mixed $n, string $shown): void
    {
        $this->assertStringContainsString('>' . $shown . '</bdi>', KitCell::amount($n));
    }

    /** @return array<string, array{mixed, string}> */
    public static function numbers(): array
    {
        return [
            'zero' => [0, '0'],
            'float that is whole' => [250.0, '250'],
            'numeric string' => ['12000', '12,000'],
            'fraction' => [1234.5, '1,234.5'],
            'rounds to two' => [0.126, '0.13'],
            'negative' => [-4200, '-4,200'],
        ];
    }

    #[DataProvider('notNumbers')]
    public function test_something_that_is_not_a_number_shows_a_dash(mixed $n): void
    {
        $html = KitCell::amount($n, 'https://cdn.example/coin.png');

        $this->assertStringContainsString('&mdash;', $html);
        $this->assertStringNotContainsString('<img', $html);
    }

    /** @return array<string, array{mixed}> */
    public static function notNumbers(): array
    {
        return ['null' => [null], 'text' => ['abc'], 'array' => [[1]], 'markup' => ['<b>1</b>']];
    }

    #[DataProvider('unsafeUrls')]
    public function test_an_unsafe_icon_address_is_never_drawn(string $url): void
    {
        $html = KitCell::amount(10, $url, 'Coins');

        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringNotContainsString('javascript', strtolower($html));
        $this->assertStringContainsString('>10</bdi>', $html, 'the number is still shown');
    }

    /** @return array<string, array{string}> */
    public static function unsafeUrls(): array
    {
        return [
            'javascript' => ['javascript:alert(1)'],
            'tab inside the scheme' => ["java\tscript:alert(1)"],
            'data' => ['data:image/svg+xml,<svg onload=alert(1)>'],
            'protocol relative' => ['//evil.example/c.png'],
            'empty' => [''],
        ];
    }

    public function test_the_alt_and_the_url_are_escaped(): void
    {
        $html = KitCell::amount(5, 'https://cdn.example/c.png?a=1&b="><script>alert(1)</script>', '"><img src=x onerror=alert(1)>');

        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('<img src=x', $html);
        $this->assertStringContainsString('alt="&quot;&gt;&lt;img src=x onerror=alert(1)&gt;"', $html);
        $this->assertStringContainsString('&amp;b=&quot;&gt;&lt;script&gt;', $html);
    }

    public function test_an_empty_alt_stays_an_attribute_so_the_icon_is_decorative(): void
    {
        $this->assertStringContainsString(' alt=""', KitCell::amount(5, '/images/coin.png'));
    }

    public function test_the_kit_stylesheet_puts_the_icon_and_the_digits_on_one_line(): void
    {
        $css = (string) file_get_contents(dirname(__DIR__, 3) . '/public/css/panel-kit.css');

        $this->assertMatchesRegularExpression('/\.pnl-amount\{display:inline-flex;align-items:center;/', $css);
        $this->assertStringContainsString('.pnl-amount__ic{', $css);
        $this->assertStringContainsString('.pnl-table td:has(>.pnl-amount:only-child){text-align:end}', $css, 'a cell with only an amount lines up at the end, with or without an icon');
    }
}
