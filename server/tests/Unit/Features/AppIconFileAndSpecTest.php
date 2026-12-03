<?php

declare(strict_types=1);

namespace Tests\Unit\Features;

use App\Features\AppIconsSpec;
use App\Support\AppIconFile;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * What a file offered as an app icon must be (AppIconFile: the kind from its first bytes, a square within the limits, nothing animated, an svg rebuilt from
 * shapes only) and what a feature may declare in slots.app_icons (AppIconsSpec). No application is booted: these are the pure rules.
 */
class AppIconFileAndSpecTest extends TestCase
{
    private const SVG = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="24" height="24"><path d="M2 2h20v20H2z" fill="#000"/></svg>';

    private static function png(int $w = 192, int $h = 192): string
    {
        $im = imagecreatetruecolor($w, $h);
        ob_start();
        imagepng($im);

        return (string) ob_get_clean();
    }

    private static function webp(int $w = 192, int $h = 192): string
    {
        $im = imagecreatetruecolor($w, $h);
        ob_start();
        imagewebp($im);

        return (string) ob_get_clean();
    }

    // ── bitmaps ─────────────────────────────────────────────────────────────────

    public static function refusedFiles(): array
    {
        return [
            'not square' => [fn () => self::png(192, 96)],
            'too small' => [fn () => self::png(64, 64)],
            'too big a side' => [fn () => self::png(600, 600)],
            'a program with a png name' => [fn () => "MZ\x90\x00\x03\x00\x00\x00" . str_repeat('A', 400)],
            'an html page' => [fn () => '<html><script>alert(1)</script></html>'],
            'an svg where only png and webp are taken' => [fn () => self::SVG],
            'a file over the limit' => [fn () => self::png() . str_repeat("\0", 70 * 1024)],
            'an empty file' => [fn () => ''],
        ];
    }

    #[DataProvider('refusedFiles')]
    public function test_a_file_that_is_not_a_square_png_or_webp_within_the_limits_is_refused(\Closure $bytes): void
    {
        $this->expectException(\InvalidArgumentException::class);
        AppIconFile::inspect($bytes(), ['png', 'webp'], 64);
    }

    public function test_a_square_png_and_webp_are_taken_by_their_first_bytes(): void
    {
        $this->assertSame('png', AppIconFile::inspect(self::png(), ['png', 'webp'], 64)['ext']);
        $this->assertSame('webp', AppIconFile::inspect(self::webp(), ['png', 'webp'], 64)['ext']);
    }

    public function test_an_animated_webp_is_refused(): void
    {
        $body = 'WEBP' . 'VP8X' . "\x0a\0\0\0" . "\x02" . str_repeat("\0", 9) . 'ANIM' . str_repeat("\0", 20);
        $webp = 'RIFF' . pack('V', strlen($body)) . $body;
        $this->assertSame('webp', AppIconFile::kind($webp));
        $this->expectExceptionMessage('animated');
        AppIconFile::inspect($webp, ['webp'], 64);
    }

    public function test_an_animated_png_is_refused(): void
    {
        $png = self::png();
        $animated = substr($png, 0, 33) . "\0\0\0\x08acTL\0\0\0\x02\0\0\0\0\0\0\0\0" . substr($png, 33);
        $this->expectExceptionMessage('animated');
        AppIconFile::inspect($animated, ['png'], 64);
    }

    // ── svg: only shapes survive ───────────────────────────────────────────────

    public static function hostileSvgs(): array
    {
        $wrap = fn (string $inner, string $attrs = '') => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="24" height="24"' . $attrs . '>' . $inner . '</svg>';

        return [
            'a script element' => [$wrap('<script>alert(1)</script><path d="M0 0h24v24H0z"/>')],
            'an element outside the shape list, empty' => [$wrap('<foreignObject/><path d="M0 0h24v24H0z"/>')],
            'an onload handler' => [$wrap('<path d="M0 0h24v24H0z"/>', ' onload="alert(1)"')],
            'an onclick on a shape' => [$wrap('<path d="M0 0h24v24H0z" onclick="x()"/>')],
            'an image that fetches' => [$wrap('<image href="http://evil.test/a.png" width="24" height="24"/>')],
            'a foreignObject' => [$wrap('<foreignObject width="24" height="24"><div xmlns="http://www.w3.org/1999/xhtml">x</div></foreignObject>')],
            'a use of an outside file' => [$wrap('<use xlink:href="http://evil.test/a.svg#x" xmlns:xlink="http://www.w3.org/1999/xlink"/>')],
            'a style element' => [$wrap('<style>@import url(http://evil.test/a.css);</style><path d="M0 0h24v24H0z"/>')],
            'a style attribute' => [$wrap('<path d="M0 0h24v24H0z" style="fill:url(http://evil.test/a)"/>')],
            'a fill from a link' => [$wrap('<path d="M0 0h24v24H0z" fill="url(http://evil.test/a)"/>')],
            'a javascript link' => [$wrap('<a href="javascript:alert(1)"><path d="M0 0h24v24H0z"/></a>')],
            'an entity' => ['<?xml version="1.0"?><!DOCTYPE svg [<!ENTITY x SYSTEM "file:///etc/passwd">]>' . $wrap('<path d="M0 0h24v24H0z"/>')],
            'not a square' => ['<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 12" width="24" height="12"><path d="M0 0h24v12H0z"/></svg>'],
            'a processing instruction' => [$wrap('<?php system("id"); ?><path d="M0 0h24v24H0z"/>')],
        ];
    }

    #[DataProvider('hostileSvgs')]
    public function test_an_svg_with_anything_a_viewer_could_run_or_fetch_is_refused(string $svg): void
    {
        $this->expectException(\InvalidArgumentException::class);
        AppIconFile::inspect($svg, ['svg'], 24);
    }

    public function test_a_clean_svg_is_rebuilt_from_its_shapes_only(): void
    {
        $out = AppIconFile::inspect(self::SVG, ['svg'], 24);

        $this->assertSame('svg', $out['ext']);
        $this->assertSame('image/svg+xml', $out['mime']);
        $this->assertSame([24, 24], [$out['width'], $out['height']]);
        $this->assertStringContainsString('<path', $out['bytes']);
    }

    public function test_an_svg_with_a_gradient_that_points_inside_itself_is_kept(): void
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><defs><linearGradient id="g"><stop offset="0" stop-color="#000"/></linearGradient></defs><path d="M0 0h24v24H0z" fill="url(#g)"/></svg>';

        $this->assertSame(24, AppIconFile::inspect($svg, ['svg'], 24)['width']);
    }

    // ── what a feature may declare ──────────────────────────────────────────────

    private static function item(array $over = []): array
    {
        return $over + ['key' => 'vip.menu.icon', 'label_key' => 'vip::app_icons.menu_icon', 'surface' => 'menu', 'tint' => 'none', 'formats' => ['webp', 'png']];
    }

    public function test_a_good_declaration_has_no_problem(): void
    {
        $this->assertSame([], AppIconsSpec::problems([self::item(), self::item(['key' => 'vip.nav.active', 'surface' => 'nav', 'tint' => 'mono', 'formats' => ['svg', 'png']])], 'vip'));
    }

    public static function badItems(): array
    {
        return [
            'a key of another feature' => [self::item(['key' => 'wallet.menu.icon'])],
            'a key with two parts' => [self::item(['key' => 'vip.icon'])],
            'a key with capitals' => [self::item(['key' => 'vip.menu.Icon'])],
            'a surface that is not in the key' => [self::item(['surface' => 'nav'])],
            'a label that is not the feature\'s own' => [self::item(['label_key' => 'wallet::x.y'])],
            'an svg that is tinted none' => [self::item(['formats' => ['svg']])],
            'an unknown format' => [self::item(['formats' => ['gif']])],
            'no tint' => [self::item(['tint' => 'sometimes'])],
            'a limit over the cap' => [self::item(['max_kb' => 9999])],
            'a size outside the range' => [self::item(['size' => 8])],
            'a default that climbs out' => [self::item(['default' => 'app-icons/vip/../../x.png'])],
            'a default of another feature\'s folder' => [self::item(['default' => 'app-icons/wallet/x.webp'])],
        ];
    }

    #[DataProvider('badItems')]
    public function test_a_bad_declaration_is_refused(array $item): void
    {
        $this->assertNotSame([], AppIconsSpec::problems([$item], 'vip'));
    }

    public function test_the_same_key_twice_is_refused(): void
    {
        $this->assertNotSame([], AppIconsSpec::problems([self::item(), self::item()], 'vip'));
    }

    // ── an icon with a ratio (a row of ranking frames) ──────────────────────────

    private static function codeOf(string $bytes, array $formats = ['png', 'webp'], int $kb = 192, ?array $ratio = [3, 1], ?int $min = 300, ?int $max = 1500): string
    {
        try {
            AppIconFile::inspect($bytes, $formats, $kb, $ratio, $min, $max);
        } catch (\InvalidArgumentException $e) {
            return $e->getMessage();
        }

        return 'accepted';
    }

    public static function ratioCases(): array
    {
        return [
            'exact 3:1' => [fn () => self::png(600, 200), 'accepted'],
            'a webp 3:1' => [fn () => self::webp(900, 300), 'accepted'],
            'the widest allowed (1500, past the 512 of a square)' => [fn () => self::png(1500, 500), 'accepted'],
            'the narrowest allowed' => [fn () => self::png(300, 100), 'accepted'],
            '0.5% off is inside the 1%' => [fn () => self::png(603, 200), 'accepted'],
            '1.7% off is refused' => [fn () => self::png(610, 200), 'ratio'],
            'a square where 3:1 is asked' => [fn () => self::png(600, 600), 'ratio'],
            'the other way round (1:3)' => [fn () => self::png(200, 600), 'ratio'],
            'right ratio, narrower than min_width' => [fn () => self::png(150, 50), 'size'],
            'right ratio, wider than max_width' => [fn () => self::png(1503, 501), 'size'],
            'an svg is not taken with a ratio' => [fn () => self::SVG, 'format'],
        ];
    }

    #[DataProvider('ratioCases')]
    public function test_a_ratio_icon_takes_the_ratio_inside_one_percent_and_the_width_inside_its_limits(\Closure $bytes, string $expected): void
    {
        $this->assertSame($expected, self::codeOf($bytes()));
    }

    public function test_an_svg_is_refused_with_a_ratio_even_where_the_formats_list_names_svg(): void
    {
        $this->assertSame('format', self::codeOf(self::SVG, ['png', 'webp', 'svg']));
        $this->assertSame('accepted', self::codeOf(self::SVG, ['png', 'webp', 'svg'], 64, null, null, null), 'without a ratio the same svg passes');
    }

    public function test_a_file_over_four_million_pixels_is_refused_even_when_the_declared_widths_would_let_it_in(): void
    {
        $this->assertSame('size', self::codeOf(self::png(2100, 2100), ['png'], 192, [1, 1], 96, 4096));
        $this->assertSame('accepted', self::codeOf(self::png(2000, 2000), ['png'], 192, [1, 1], 96, 4096), 'exactly 4M pixels is the limit');
    }

    public function test_the_four_million_pixel_limit_is_exact_not_roughly_there(): void
    {
        $this->assertSame('size', self::codeOf(self::png(2010, 2010), ['png'], 192, [1, 1], 96, 4096), '4,040,100 pixels');
        $this->assertNotSame([], AppIconsSpec::problems([self::item(['ratio' => [1, 1], 'max_width' => 2010])], 'vip'));
        $this->assertSame([], AppIconsSpec::problems([self::item(['ratio' => [1, 1], 'max_width' => 2000])], 'vip'));
    }

    public function test_a_ratio_without_widths_keeps_the_96_to_512_default(): void
    {
        $this->assertSame('accepted', self::codeOf(self::png(480, 160), ['png'], 192, [3, 1], null, null));
        $this->assertSame('size', self::codeOf(self::png(600, 200), ['png'], 192, [3, 1], null, null));
        $this->assertSame('size', self::codeOf(self::png(90, 30), ['png'], 192, [3, 1], null, null));
    }

    public function test_an_icon_without_a_ratio_still_wants_a_square_of_96_to_512(): void
    {
        $this->assertSame('size', self::codeOf(self::png(600, 200), ['png'], 192, null, 300, 1500), 'min/max alone do not turn the square rule off');
        $this->assertSame('accepted', self::codeOf(self::png(192, 192), ['png'], 192, null, null, null));
    }

    public function test_the_size_limit_of_the_icon_still_applies_with_a_ratio(): void
    {
        $this->assertSame('too_large', self::codeOf(self::png(600, 200) . str_repeat(" ", 200 * 1024)));
    }

    public static function badRatioItems(): array
    {
        $r = fn (array $o) => self::item($o + ['ratio' => [3, 1]]);

        return [
            'a ratio of one number' => [$r(['ratio' => [3]])],
            'a ratio of three' => [$r(['ratio' => [3, 1, 1]])],
            'a zero in the ratio' => [$r(['ratio' => [0, 1]])],
            'a negative in the ratio' => [$r(['ratio' => [3, -1]])],
            'a fraction in the ratio' => [$r(['ratio' => [1.5, 1]])],
            'a ratio of strings' => [$r(['ratio' => ['3', '1']])],
            'a ratio that is not a list' => [$r(['ratio' => ['w' => 3, 'h' => 1]])],
            'a ratio with an svg' => [$r(['formats' => ['png', 'svg'], 'tint' => 'mono'])],
            'min_width without a ratio' => [self::item(['min_width' => 200])],
            'max_width without a ratio' => [self::item(['max_width' => 1500])],
            'a max_width past the cap' => [$r(['max_width' => 5000])],
            'a min_width of zero' => [$r(['min_width' => 0])],
            'a min_width above the max_width' => [$r(['min_width' => 900, 'max_width' => 600])],
            'a row without the feature prefix' => [self::item(['row' => 'ranking::app_icons.row_wealth'])],
            'a row that is only the prefix' => [self::item(['row' => 'vip::'])],
            'a row that is not a string' => [self::item(['row' => 7])],
            'hidden_in_base that is not a boolean' => [self::item(['hidden_in_base' => 'yes'])],
            'hidden_in_base as 1' => [self::item(['hidden_in_base' => 1])],
            'a ratio more skewed than 8:1' => [$r(['ratio' => [9, 1]])],
            'a ratio more skewed than 1:8' => [$r(['ratio' => [1, 9]])],
            'a 4096 wide square is 16M pixels' => [$r(['ratio' => [1, 1], 'max_width' => 4096])],
            'a 2100 wide 1:1 is over 4M' => [$r(['ratio' => [1, 1], 'max_width' => 2100])],
            'a size whose picture is over 4M' => [$r(['ratio' => [1, 1], 'size' => 2100])],
            'a size past 4096 even with a ratio' => [$r(['size' => 5000])],
        ];
    }

    #[DataProvider('badRatioItems')]
    public function test_a_bad_ratio_width_or_row_declaration_is_refused(array $item): void
    {
        $this->assertNotSame([], AppIconsSpec::problems([$item], 'vip'));
    }

    public static function goodRatioItems(): array
    {
        return [
            'a ratio' => [self::item(['ratio' => [3, 1]])],
            'a ratio with widths up to 1500 and 192 KB' => [self::item(['ratio' => [3, 1], 'min_width' => 300, 'max_width' => 1500, 'max_kb' => 192])],
            'the ratio size is a width' => [self::item(['ratio' => [3, 1], 'size' => 900])],
            '8:1 at 4096 wide' => [self::item(['ratio' => [8, 1], 'max_width' => 4096])],
            '1:8 at 500 wide' => [self::item(['ratio' => [1, 8], 'max_width' => 500])],
            'a 2000 wide square is exactly 4M' => [self::item(['ratio' => [1, 1], 'max_width' => 2000])],
            'a row' => [self::item(['row' => 'vip::app_icons.row_wealth'])],
            'hidden in the base' => [self::item(['hidden_in_base' => true])],
            'the old shape, untouched' => [self::item(['size' => 512, 'max_kb' => 256])],
        ];
    }

    #[DataProvider('goodRatioItems')]
    public function test_a_good_ratio_width_or_row_declaration_is_taken(array $item): void
    {
        $this->assertSame([], AppIconsSpec::problems([$item], 'vip'));
    }

    public function test_a_square_icon_cannot_be_bigger_than_512_as_before(): void
    {
        $this->assertNotSame([], AppIconsSpec::problems([self::item(['size' => 900])], 'vip'));
    }
}
