<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\PanelPalette;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * on_dark is the ink on the fixed dark surfaces (the welcome screen, the backdrop, the website's footer and store buttons): a bright ink,
 * close to white, that reads on both of those surfaces for any six colours. It used to be the card colour moved only to 4.5:1, so a dark
 * card (a night-blue identity) gave a mid blue, #718BB7 on a dark footer, that looked disabled.
 */
class PanelPaletteOnDarkTest extends TestCase
{
    /** AAA: what a footer or a store button is held to */
    private const READS = 7.0;

    private const SURFACES = ['backdrop_top', 'backdrop_bottom'];

    /** @return array<string, array<string, string>> forty sets and more: the brands of the palette test, the held identities, the cards that used to give a weak ink, and random ones */
    private static function sets(): array
    {
        $six = fn (string $primary, string $secondary, string $background, string $card, string $text, string $header): array => compact('primary', 'secondary', 'background', 'card', 'text', 'header');

        $sets = [];
        foreach (PanelPaletteTest::brands() as $name => [$brand]) {
            $sets[$name] = $brand;
        }
        foreach (json_decode((string) file_get_contents(dirname(__DIR__) . '/baselines/panel-palette-identities.json'), true, 512, JSON_THROW_ON_ERROR) as $name => $identity) {
            $sets[$name] = $identity['six'];
        }
        $sets += [
            'pastel' => $six('#9AE6B4', '#B794F4', '#FFF5F7', '#FFFFFF', '#2D3748', '#FFFFFF'),
            'night blue, violet second colour' => $six('#38BDF8', '#6D28D9', '#0F172A', '#1E293B', '#F1F5F9', '#0F172A'),
            'cream card' => $six('#B45309', '#1D4ED8', '#FEF3C7', '#FFF6DC', '#1F2937', '#FFF6DC'),
            'pink card' => $six('#BE185D', '#1D4ED8', '#FDF2F8', '#FFE4E6', '#1F2937', '#FFFFFF'),
            'saturated red card' => $six('#FFFFFF', '#FDE047', '#7F1D1D', '#DC2626', '#FFFFFF', '#7F1D1D'),
            'saturated green card' => $six('#FFFFFF', '#FDE047', '#14532D', '#16A34A', '#FFFFFF', '#14532D'),
            'blue card' => $six('#FACC15', '#FFFFFF', '#1E3A8A', '#2563EB', '#FFFFFF', '#1E3A8A'),
            'olive second colour, the lightest backdrop, on a dark card' => $six('#38BDF8', '#808000', '#0F172A', '#1E293B', '#F1F5F9', '#0F172A'),
            'black card, yellow second colour' => $six('#00FF00', '#FFFF00', '#111111', '#000000', '#FFFFFF', '#111111'),
            'mid card' => $six('#047857', '#1D4ED8', '#9CA3AF', '#6B7280', '#FFFFFF', '#4B5563'),
        ];
        mt_srand(42);
        $hex = fn (): string => sprintf('#%02X%02X%02X', mt_rand(0, 255), mt_rand(0, 255), mt_rand(0, 255));
        for ($i = 1; $i <= 30; $i++) {
            $sets["random $i"] = $six($hex(), $hex(), $hex(), $hex(), $hex(), $hex());
        }

        return $sets;
    }

    /** @return array<string, array{0: array<string, string>}> */
    public static function sixtySets(): array
    {
        return array_map(fn (array $six): array => [$six], self::sets());
    }

    /** @return array{0: int, 1: int, 2: int} */
    private function channels(string $hex): array
    {
        return PanelPalette::rgb(substr($hex, -6));
    }

    private function ratio(string $a, string $b): float
    {
        return PanelPalette::contrast($this->channels($a), $this->channels($b));
    }

    private function lightness(string $hex): float
    {
        $c = $this->channels($hex);

        return (max($c) + min($c)) / 510;
    }

    private function chroma(string $hex): int
    {
        $c = $this->channels($hex);

        return max($c) - min($c);
    }

    public function test_the_corpus_is_at_least_forty_sets(): void
    {
        $this->assertGreaterThanOrEqual(40, count(self::sets()));
    }

    #[DataProvider('sixtySets')]
    public function test_on_dark_is_a_near_white_ink_that_reads_on_both_fixed_surfaces(array $six): void
    {
        $out = PanelPalette::compute($six);

        foreach (['light', 'dark'] as $mode) {
            $c = $out[$mode];
            foreach (self::SURFACES as $surface) {
                $this->assertGreaterThanOrEqual(self::READS, $this->ratio($c['on_dark'], $c[$surface]), "$mode on_dark {$c['on_dark']} on $surface {$c[$surface]}");
            }
            $this->assertGreaterThanOrEqual(0.94, $this->lightness($c['on_dark']), "$mode on_dark {$c['on_dark']} is close to white");
            $this->assertLessThanOrEqual(14, $this->chroma($c['on_dark']), "$mode on_dark {$c['on_dark']} carries a tint, not a colour");
            for ($i = 1; $i <= 8; $i++) {
                $this->assertGreaterThanOrEqual(4.5, $this->ratio($c['on_dark'], $c['avatar_initials_' . $i]), "$mode the letters (on_dark) on avatar $i");
            }
        }
    }

    #[DataProvider('sixtySets')]
    public function test_the_dark_look_wears_the_same_on_dark_as_the_light_one(array $six): void
    {
        $out = PanelPalette::compute($six);

        $this->assertSame($out['light']['on_dark'], $out['dark']['on_dark']);
    }

    public function test_a_white_card_gives_a_white_ink_as_it_always_did(): void
    {
        $out = PanelPalette::compute(PanelPaletteTest::brands()['App Go default'][0]);

        $this->assertSame('#FFFFFF', $out['light']['on_dark']);
        $this->assertSame('#FFFFFF', $out['dark']['on_dark']);
    }

    public function test_the_night_blue_footer_ink_is_not_a_mid_blue_any_more(): void
    {
        $six = ['primary' => '#38BDF8', 'secondary' => '#818CF8', 'background' => '#0F172A', 'card' => '#1E293B', 'text' => '#F1F5F9', 'header' => '#0F172A'];

        $light = PanelPalette::compute($six)['light'];

        $this->assertNotSame('#718BB7', $light['on_dark'], 'the card lifted only to 4.5:1');
        $this->assertGreaterThanOrEqual(12.0, $this->ratio($light['on_dark'], $light['backdrop_top']), 'it reads on the footer like the ink of the other identities');
        $this->assertGreaterThanOrEqual(12.0, $this->ratio($light['on_dark'], $light['backdrop_bottom']));
        [$red, , $blue] = $this->channels($light['on_dark']);
        $this->assertGreaterThan($red, $blue, 'a near-white that keeps the blue of the card as a tint');
    }

    public function test_it_reads_for_every_hue_of_the_second_colour_the_surfaces_are_drawn_in(): void
    {
        $fromHue = function (int $hue): string {
            $c = (new \ReflectionMethod(PanelPalette::class, 'fromHsl'))->invoke(null, (float) $hue, 0.8, 0.5);

            return PanelPalette::hex($c);
        };
        $misses = [];
        // a page and a card that are one colour, so the sweep does not pay for the card being pulled toward the page
        foreach (['#FFFFFF', '#000000', '#808080', '#1E293B', '#DC2626', '#FFFF00', '#FFE4E6'] as $card) {
            $text = $this->lightness($card) > 0.5 ? '#000000' : '#FFFFFF';
            for ($hue = 0; $hue < 360; $hue += 15) {
                $light = PanelPalette::compute(['primary' => '#047857', 'secondary' => $fromHue($hue), 'background' => $card, 'card' => $card, 'text' => $text, 'header' => $card])['light'];
                foreach (self::SURFACES as $surface) {
                    if ($this->ratio($light['on_dark'], $light[$surface]) < self::READS) {
                        $misses[] = "card $card, second colour hue $hue: {$light['on_dark']} on $surface {$light[$surface]}";
                    }
                }
            }
        }

        $this->assertSame([], $misses);
    }
}
