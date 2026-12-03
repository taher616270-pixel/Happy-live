<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Support\PanelColors;
use App\Support\PanelPalette;
use App\Support\PanelTheme;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * A radio or a checkbox that is not checked, a date picker, the autofill, the native list of a select and the scrollbar are drawn by the browser, not by the
 * panel: they follow the colour-scheme of the element. Without it a page that is dark by its own tokens still told the browser it was light, and the radio that
 * was not chosen (the gender field of a new user) was a solid white disc in the dark look. Each look says what its surfaces are, on the same elements that carry
 * its tokens (the page, and a .light-mode / .dark-mode sample inside the other look: the Kit Library draws both).
 *
 * What a look is does not follow its name: a night-blue page has a dark page, a dark card and a light text in its LIGHT look, and the native controls were a
 * light shell on a dark card (a white disc, 14.6:1 on the card, with no ring). The scheme is the one the surfaces are.
 */
class PanelLooksAreToldToTheBrowserTest extends TestCase
{
    use DatabaseTransactions;

    private const FRESH = ['primary' => '#047857', 'secondary' => '#1D4ED8', 'background' => '#F6F8FC', 'card' => '#FFFFFF', 'text' => '#0B1020', 'header' => '#FFFFFF'];
    private const NIGHT_BLUE = ['primary' => '#3B82F6', 'secondary' => '#A78BFA', 'background' => '#0F172A', 'card' => '#1E293B', 'text' => '#F1F5F9', 'header' => '#0B1220'];

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    private function store(array $six): void
    {
        foreach ($six as $role => $hex) {
            DB::table('settings')->updateOrInsert(['key' => PanelColors::key($role)], ['value' => $hex]);
        }
        Cache::flush();
    }

    /** the scheme a block of the token file ends up telling the browser: what its color-scheme says, a var() of a token of the same block worked out */
    private function schemeOf(string $css, string $selector): string
    {
        $start = strpos($css, $selector . ' {');
        $this->assertNotFalse($start, $selector);
        $body = substr($css, $start, (int) strpos($css, "\n    }", $start) - $start);
        $this->assertSame(1, preg_match('/(?<![\w-])color-scheme:\s*([^;]+);/', $body, $said), "$selector says its color-scheme");
        $value = trim($said[1]);
        if (preg_match('/^var\((--[a-z-]+)\)$/', $value, $token)) {
            $this->assertSame(1, preg_match('/' . preg_quote($token[1], '/') . ':\s*([^;]+);/', $body, $of), "$selector declares {$token[1]}");
            $value = trim($of[1]);
        }

        return $value;
    }

    /** @return array{0: string, 1: string} the scheme the light look tells the browser, and the dark look, for a six the owner typed */
    private function schemesOf(array $six): array
    {
        $this->store($six);
        $css = view('css.theme-token-values')->render();

        return [$this->schemeOf($css, ':root, .light-mode'), $this->schemeOf($css, 'html.dark-mode, .dark-mode')];
    }

    public function test_the_light_look_says_light_and_the_dark_look_says_dark(): void
    {
        $this->assertSame(['light', 'dark'], $this->schemesOf(self::FRESH));
    }

    public function test_the_light_look_of_a_night_blue_page_says_dark(): void
    {
        $this->assertSame(['dark', 'dark'], $this->schemesOf(self::NIGHT_BLUE), 'a dark page, a dark card and a light text are a dark look, whatever it is called');
    }

    public function test_both_blocks_read_the_scheme_from_the_token_of_their_look_and_none_says_it_by_the_name(): void
    {
        $css = view('css.theme-token-values')->render();

        $this->assertMatchesRegularExpression('/:root, \.light-mode \{\s*color-scheme: var\(--scheme\);/', $css, 'the light look, and a light sample on a dark page');
        $this->assertMatchesRegularExpression('/html\.dark-mode, \.dark-mode \{\s*color-scheme: var\(--scheme\);/', $css, 'the dark look, and a dark sample on a light page');
        $this->assertSame(2, substr_count($css, 'color-scheme: var(--scheme);'), 'said once per look');
        $this->assertSame(0, preg_match('/color-scheme:\s*(light|dark);/', $css), 'no look is told by its name');
    }

    /** @return array<string, array{0: array<string, string>, 1: string, 2: string}> a six, the scheme of its light look, the scheme of its dark look */
    public static function sixes(): array
    {
        $light = fn (array $over): array => array_merge(self::FRESH, $over);

        return [
            'a white page' => [['primary' => '#FFFFFF', 'secondary' => '#EEEEEE', 'background' => '#FFFFFF', 'card' => '#FFFFFF', 'text' => '#111111', 'header' => '#FFFFFF'], 'light', 'dark'],
            'a cream page with a yellow brand colour' => [$light(['primary' => '#FFD400', 'background' => '#FFF6DC']), 'light', 'dark'],
            'a pastel page' => [['primary' => '#9AE6B4', 'secondary' => '#FBD38D', 'background' => '#F7FAFC', 'card' => '#FFFFFF', 'text' => '#2D3748', 'header' => '#EDF2F7'], 'light', 'dark'],
            'a night-blue page' => [self::NIGHT_BLUE, 'dark', 'dark'],
            'a black page with a white text' => [['primary' => '#FFD400', 'secondary' => '#EEEEEE', 'background' => '#000000', 'card' => '#0A0A0A', 'text' => '#F5F5F5', 'header' => '#000000'], 'dark', 'dark'],
            'a dark green page' => [['primary' => '#34D399', 'secondary' => '#A78BFA', 'background' => '#06201A', 'card' => '#0B2F26', 'text' => '#E6FFF6', 'header' => '#06201A'], 'dark', 'dark'],
            'a mid-tone green page with a black text' => [$light(['primary' => '#1D4ED8', 'background' => '#6EBF73', 'card' => '#7FC884', 'text' => '#010001']), 'light', 'dark'],
            'a mid-tone blue page with a white text' => [$light(['primary' => '#FFD400', 'background' => '#2C448C', 'card' => '#2C448C', 'text' => '#FFFFFF']), 'dark', 'dark'],
            'a mid-tone green page whose card is darker, with a black text' => [$light(['primary' => '#1D4ED8', 'background' => '#6EBF73', 'card' => '#49814D', 'text' => '#000000']), 'light', 'dark'],
            'a dark blue page whose card is a step lighter than 0.18, with a white text' => [$light(['primary' => '#FFD400', 'background' => '#2C448C', 'card' => '#317EA6', 'text' => '#FFFFFF']), 'dark', 'dark'],
        ];
    }

    #[DataProvider('sixes')]
    public function test_a_look_is_the_scheme_its_surfaces_are_for_any_six(array $six, string $light, string $dark): void
    {
        $this->assertSame([$light, $dark], $this->schemesOf($six));
    }

    /**
     * Not a list somebody thought of: for sixes whose page and card are clearly dark or clearly light, the scheme is the one whose own text (white on a dark
     * scheme, black on a light one) reads best on both, in both looks.
     */
    public function test_a_look_is_the_scheme_whose_own_text_reads_best_on_its_page_and_its_card_for_a_spread_of_sixes(): void
    {
        mt_srand(20261105);
        $at = fn (float $h, float $s, float $l): string => PanelPalette::hex(PanelPalette::fromHsl($h, $s, $l));
        $best = fn (string $surface): string => PanelPalette::contrast([255, 255, 255], PanelPalette::rgb($surface)) > PanelPalette::contrast([0, 0, 0], PanelPalette::rgb($surface)) ? 'dark' : 'light';
        $clear = fn (string $surface): bool => PanelPalette::luminance(PanelPalette::rgb($surface)) < 0.08 || PanelPalette::luminance(PanelPalette::rgb($surface)) > 0.35;
        $checked = 0;
        for ($i = 0; $i < 80; $i++) {
            $h = (float) mt_rand(0, 359);
            $lightPage = mt_rand(0, 1) === 1;
            $six = [
                'primary' => $at($h, mt_rand(20, 100) / 100, mt_rand(20, 85) / 100), 'secondary' => $at(fmod($h + 150, 360), 0.6, 0.5),
                'background' => $lightPage ? $at($h, mt_rand(0, 50) / 100, mt_rand(80, 100) / 100) : $at($h, mt_rand(0, 50) / 100, mt_rand(0, 12) / 100),
                'card' => $lightPage ? $at($h, mt_rand(0, 30) / 100, mt_rand(90, 100) / 100) : $at($h, mt_rand(0, 50) / 100, mt_rand(4, 16) / 100),
                'text' => $lightPage ? $at($h, mt_rand(0, 50) / 100, mt_rand(0, 25) / 100) : $at($h, mt_rand(0, 50) / 100, mt_rand(85, 100) / 100),
                'header' => '#FFFFFF',
            ];
            foreach (PanelTheme::tokens($six) as $look => $t) {
                if (! $clear($t['--app-bg']) || ! $clear($t['--surface']) || $best($t['--app-bg']) !== $best($t['--surface'])) {
                    continue;
                }
                $checked++;
                $this->assertSame($best($t['--surface']), $t['--scheme'], "set $i " . json_encode($six) . " $look: page {$t['--app-bg']}, card {$t['--surface']}");
            }
        }
        $this->assertGreaterThan(100, $checked, 'most of the sixes have a clearly dark or a clearly light page and card');
    }

    public function test_every_dark_look_is_dark_whatever_the_six(): void
    {
        foreach ([self::FRESH, self::NIGHT_BLUE, ['primary' => '#FFFFFF', 'secondary' => '#EEEEEE', 'background' => '#FFFFFF', 'card' => '#FFFFFF', 'text' => '#111111', 'header' => '#FFFFFF']] as $six) {
            $this->assertSame('dark', PanelTheme::tokens($six)['dark']['--scheme']);
        }
    }
}
