<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\PanelPalette;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A colour within NEAR_GREY (2 of 255, the highest channel minus the lowest) of a grey is that grey. Before, only the exact grey was: white with one
 * channel at 254 was a fully saturated yellow to hsl() (a saturation of 100% at the ends of the lightness range, and one of 12 hues the 8-bit grid
 * leaves), so a primary of that colour painted the active tab olive (a teal when the other end was off by one), and a page of it gave the dark look a
 * brown page. Black a step off gave a vivid blue once the dark look lifted it, and a grey a step off a vivid third brand colour.
 *
 * What these cases hold: the colour gets EXACTLY what its grey gets (every role, both looks, whichever of the six it is), the grey is the one of the
 * same lightness with the half going to the nearer end of the range, the widest spread that is a grey is the widest at which no colour can be told from
 * its grey (the measurement is repeated here, so the number cannot move without its evidence), a colour three past the grey is still a colour, and
 * the shipped identities are nowhere near it.
 */
class PanelPaletteNearGreyTest extends TestCase
{
    private const SLOTS = ['primary', 'secondary', 'background', 'card', 'text', 'header'];

    /** one just-noticeable difference in CIELAB chroma, the unit the width of the grey is measured in */
    private const JND = 2.3;

    /** the six every case starts from: none of them is a grey, so the slot a case changes is the only thing that can make the answer differ */
    private const BASE = ['primary' => '#047857', 'secondary' => '#1D4ED8', 'background' => '#F6F8FC', 'card' => '#FFFFFF', 'text' => '#0B1020', 'header' => '#FFFFFF'];

    /**
     * @param  array<string, string>  $over  the slots that are not the base's
     * @return array<string, string>
     */
    private static function with(string $slot, string $hex, array $over = []): array
    {
        return [$slot => $hex] + $over + self::BASE;
    }

    /** @return array{0: int, 1: int, 2: int} */
    private function channels(string $hex): array
    {
        return PanelPalette::rgb(substr($hex, -6));
    }

    private function chroma(string $hex): int
    {
        $c = $this->channels($hex);

        return max($c) - min($c);
    }

    /** @param array{0: int, 1: int, 2: int} $c */
    private function snap(array $c): array
    {
        return (new \ReflectionMethod(PanelPalette::class, 'snapToGrey'))->invoke(null, $c);
    }

    private function nearGrey(): int
    {
        return (new \ReflectionClassConstant(PanelPalette::class, 'NEAR_GREY'))->getValue();
    }

    /** the grey of the same lightness, the half going to the nearer end of the range: the rule, written out again */
    private function greyOf(array $c): array
    {
        $sum = max($c) + min($c);
        $grey = (int) floor(($sum + ($sum >= 255 ? 1 : 0)) / 2);

        return [$grey, $grey, $grey];
    }

    /** @return array<string, array{0: string, 1: string}> a colour within two of a grey, and the grey it is */
    public static function pairs(): array
    {
        return [
            'white, blue a step off' => ['#FFFFFE', '#FFFFFF'],
            'white, red a step off' => ['#FEFFFF', '#FFFFFF'],
            'white, green a step off' => ['#FFFEFF', '#FFFFFF'],
            'white, two channels a step off' => ['#FEFEFF', '#FFFFFF'],
            'white, blue two steps off' => ['#FFFFFD', '#FEFEFE'],
            'white, red two steps off' => ['#FDFFFF', '#FEFEFE'],
            'two steps off, all three channels differ' => ['#FEFDFF', '#FEFEFE'],
            'black, blue a step up' => ['#000001', '#000000'],
            'black, red a step up' => ['#010000', '#000000'],
            'black, green and blue a step up' => ['#000101', '#000000'],
            'black, two steps up' => ['#000002', '#010101'],
            'black, all three channels differ' => ['#020100', '#010101'],
            'a mid grey a step off' => ['#808081', '#818181'],
            'a mid grey, the half goes up in the light half of the range' => ['#7F8080', '#808080'],
            'a light grey two steps off' => ['#C8C9CA', '#C9C9C9'],
            'a dark grey two steps off' => ['#303132', '#313131'],
        ];
    }

    /** @return array<string, array{0: string, 1: string, 2: string}> every pair in every one of the six */
    public static function pairsInEverySlot(): array
    {
        $out = [];
        foreach (self::pairs() as $name => [$near, $grey]) {
            foreach (self::SLOTS as $slot) {
                $out["$name, as the $slot"] = [$slot, $near, $grey];
            }
        }

        return $out;
    }

    #[DataProvider('pairsInEverySlot')]
    public function test_a_colour_within_two_of_a_grey_gets_exactly_what_that_grey_gets(string $slot, string $near, string $grey): void
    {
        $this->assertSame(
            PanelPalette::compute(self::with($slot, $grey)),
            PanelPalette::compute(self::with($slot, $near)),
            "$near as the $slot is $grey: every role of both looks is the grey's",
        );
    }

    #[DataProvider('pairs')]
    public function test_the_grey_is_the_one_of_the_same_lightness(string $near, string $grey): void
    {
        $this->assertSame($grey, PanelPalette::hex($this->snap($this->channels($near))));
        $this->assertSame($grey, PanelPalette::hex($this->greyOf($this->channels($near))), 'the table of this test agrees with the rule it writes out');
    }

    public function test_white_and_black_a_step_off_are_white_and_black_not_a_grey_next_to_them(): void
    {
        $this->assertSame('#FFFFFF', PanelPalette::hex($this->snap([255, 255, 254])));
        $this->assertSame('#FFFFFF', PanelPalette::hex($this->snap([254, 255, 255])));
        $this->assertSame('#000000', PanelPalette::hex($this->snap([0, 0, 1])));
        $this->assertSame('#000000', PanelPalette::hex($this->snap([1, 0, 0])));
    }

    public function test_a_primary_a_step_off_white_paints_no_olive_and_no_teal(): void
    {
        $white = PanelPalette::compute(self::with('primary', '#FFFFFF'));

        foreach (['#FFFFFE', '#FEFFFF'] as $primary) {
            $out = PanelPalette::compute(self::with('primary', $primary));
            foreach (['light', 'dark'] as $mode) {
                foreach (['nav_active', 'tertiary', 'primary_edge', 'glow_3', 'checkbox'] as $role) {
                    $this->assertSame(0, $this->chroma($out[$mode][$role]), "$primary: $mode $role {$out[$mode][$role]} is a grey, as white's is");
                    $this->assertSame($white[$mode][$role], $out[$mode][$role], "$primary: $mode $role");
                }
            }
        }
    }

    public function test_a_page_a_step_off_white_gives_a_grey_dark_look_not_a_brown_one(): void
    {
        $out = PanelPalette::compute(self::with('background', '#FFFFFE', ['primary' => '#FFFFFF']));
        $white = PanelPalette::compute(self::with('background', '#FFFFFF', ['primary' => '#FFFFFF']));

        foreach (['background', 'card', 'surface_alt', 'field', 'border', 'text', 'nav_background'] as $role) {
            $this->assertSame(0, $this->chroma($out['dark'][$role]), "dark $role {$out['dark'][$role]}");
        }
        $this->assertSame($white['dark'], $out['dark']);
    }

    public function test_a_second_colour_a_step_off_black_paints_a_grey_backdrop(): void
    {
        $out = PanelPalette::compute(self::with('secondary', '#010000'));

        foreach (['light', 'dark'] as $mode) {
            foreach (['backdrop_top', 'backdrop_bottom', 'scrim', 'cover_glass'] as $role) {
                $this->assertSame(0, $this->chroma($out[$mode][$role]), "$mode $role {$out[$mode][$role]}");
            }
        }
    }

    public function test_a_colour_three_past_a_grey_is_still_a_colour(): void
    {
        foreach (['#FFFFFC', '#FCFFFF', '#FFFCFF', '#000003', '#030000', '#808083', '#7D8080', '#F9F9FC'] as $near) {
            $c = $this->channels($near);
            $this->assertSame($c, $this->snap($c), "$near is not read as a grey");
            foreach (self::SLOTS as $slot) {
                $this->assertNotSame(
                    PanelPalette::compute(self::with($slot, PanelPalette::hex($this->greyOf($c)))),
                    PanelPalette::compute(self::with($slot, $near)),
                    "$near as the $slot keeps its tint",
                );
            }
        }
    }

    public function test_a_page_three_past_white_still_tints_the_dark_look_with_its_hue(): void
    {
        $out = PanelPalette::compute(self::with('background', '#F9F9FC', ['primary' => '#FFFFFF', 'secondary' => '#808080']));

        $this->assertGreaterThan(0, $this->chroma($out['dark']['background']), 'the faintest page that has a hue still gives one');
    }

    public function test_the_default_page_and_every_identity_are_far_from_the_grey(): void
    {
        $palest = 255;
        $identities = json_decode((string) file_get_contents(dirname(__DIR__) . '/baselines/panel-palette-identities.json'), true, 512, JSON_THROW_ON_ERROR);
        foreach ($identities as $name => $identity) {
            foreach ($identity['six'] as $slot => $hex) {
                $spread = $this->chroma($hex);
                if ($spread > 0) {
                    $palest = min($palest, $spread);
                }
                $c = $this->channels($hex);
                $this->assertSame($c, $this->snap($c), "$name $slot $hex is not moved");
            }
        }
        $default = json_decode((string) file_get_contents(dirname(__DIR__, 2) . '/database/data/panel-colors.json'), true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame(6, $this->chroma($default['inputs']['background']['default']), 'the default page is the palest tint the product ships');
        $this->assertSame(6, $palest, 'and no identity has a paler one');
        $this->assertGreaterThanOrEqual($this->nearGrey() + 4, $palest);
    }

    public function test_fuzz_at_the_ends_and_in_the_middle_a_colour_within_two_of_a_grey_is_the_grey_of_its_lightness(): void
    {
        mt_srand(1104);
        $seen = ['white end' => 0, 'black end' => 0, 'middle' => 0];
        for ($n = 0; $n < 6000; $n++) {
            $region = ['white end', 'black end', 'middle'][$n % 3];
            $base = match ($region) {
                'white end' => 253 - mt_rand(0, 2) + mt_rand(0, 2),
                'black end' => mt_rand(0, 2),
                default => mt_rand(3, 250),
            };
            $c = [$base + mt_rand(0, 2), $base + mt_rand(0, 2), $base + mt_rand(0, 2)];
            $c = array_map(fn (int $v): int => max(0, min(255, $v)), $c);
            if (max($c) - min($c) > 2) {
                continue;
            }
            $seen[$region]++;
            $got = $this->snap($c);
            $this->assertSame($got[0], $got[1], 'seed 1104, #' . $n . ' ' . PanelPalette::hex($c));
            $this->assertSame($got[1], $got[2], 'seed 1104, #' . $n . ' ' . PanelPalette::hex($c));
            $this->assertSame($this->greyOf($c), $got, 'seed 1104, #' . $n . ' ' . PanelPalette::hex($c));
        }
        $this->assertGreaterThan(500, min($seen), 'the fuzz really did land at both ends and in the middle: ' . json_encode($seen));
    }

    public function test_fuzz_a_colour_more_than_two_from_a_grey_is_never_moved(): void
    {
        mt_srand(2611);
        $moved = [];
        $drawn = 0;
        for ($n = 0; $n < 6000; $n++) {
            $base = [mt_rand(0, 8), 255 - mt_rand(0, 8), mt_rand(0, 255)][$n % 3];
            $c = array_map(fn (int $v): int => max(0, min(255, $v)), [$base + mt_rand(-8, 8), $base + mt_rand(-8, 8), $base + mt_rand(-8, 8)]);
            if (max($c) - min($c) <= 2) {
                continue;
            }
            $drawn++;
            if ($this->snap($c) !== $c) {
                $moved[] = PanelPalette::hex($c);
            }
        }
        $this->assertGreaterThan(3000, $drawn);
        $this->assertSame([], $moved, 'seed 2611');
    }

    /** @return array<string, array{0: string, 1: array<string, string>, 2: list<string>, 3: list<string>}> what each of the three slots must paint from no colour: the roles, in the looks they are checked in */
    public static function whatTheGreyPaintsNoColourFrom(): array
    {
        return [
            'primary' => ['primary', [], ['nav_active', 'tertiary', 'glow_3', 'primary_edge', 'checkbox'], ['light', 'dark']],
            'secondary' => ['secondary', [], ['backdrop_top', 'backdrop_bottom', 'scrim', 'cover_glass'], ['light', 'dark']],
            // the dark look takes its hue from the page, else from the brand colour: a coloured brand colour would tint it, so the case has none
            'background' => ['background', ['primary' => '#FFFFFF'], ['background', 'card', 'surface_alt', 'border', 'text', 'nav_background'], ['dark']],
        ];
    }

    /**
     * @param  array<string, string>  $over
     * @param  list<string>  $roles
     * @param  list<string>  $looks
     */
    #[DataProvider('whatTheGreyPaintsNoColourFrom')]
    public function test_fuzz_the_symptoms_never_come_back_at_the_ends_of_the_range(string $slot, array $over, array $roles, array $looks): void
    {
        mt_srand(77);
        $landed = ['white end' => 0, 'black end' => 0, 'middle' => 0];
        for ($n = 0; $n < 45; $n++) {
            $end = ['white end', 'black end', 'middle'][$n % 3];
            $base = ['white end' => 253, 'black end' => 0, 'middle' => 127][$end];
            do {
                $c = [$base + mt_rand(0, 2), $base + mt_rand(0, 2), $base + mt_rand(0, 2)];
                $spread = max($c) - min($c);
            } while ($spread < 1 || $spread > 2);
            $hex = PanelPalette::hex($c);
            $landed[$end]++;

            $out = PanelPalette::compute(self::with($slot, $hex, $over));

            foreach ($looks as $look) {
                foreach ($roles as $role) {
                    $this->assertSame(0, $this->chroma($out[$look][$role]), "seed 77, $hex ($end) as the $slot: $look $role {$out[$look][$role]} is not a grey");
                }
            }
        }
        $this->assertSame(['white end' => 15, 'black end' => 15, 'middle' => 15], $landed);
    }

    public function test_six_colours_all_within_two_of_greys_are_the_six_greys(): void
    {
        $near = ['primary' => '#FFFFFE', 'secondary' => '#010000', 'background' => '#FEFFFF', 'card' => '#FFFEFF', 'text' => '#000001', 'header' => '#808081'];
        $greys = ['primary' => '#FFFFFF', 'secondary' => '#000000', 'background' => '#FFFFFF', 'card' => '#FFFFFF', 'text' => '#000000', 'header' => '#818181'];

        $this->assertSame(PanelPalette::compute($greys), PanelPalette::compute($near));
    }

    /** @return array{0: float, 1: float, 2: float} CIELAB (D65) of an sRGB colour */
    private function lab(array $c): array
    {
        $lin = fn (int $v): float => ($v /= 255) <= 0.04045 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
        [$r, $g, $b] = [$lin($c[0]), $lin($c[1]), $lin($c[2])];
        $x = (0.4124564 * $r + 0.3575761 * $g + 0.1804375 * $b) / 0.95047;
        $y = 0.2126729 * $r + 0.7151522 * $g + 0.0721750 * $b;
        $z = (0.0193339 * $r + 0.1191920 * $g + 0.9503041 * $b) / 1.08883;
        $f = fn (float $t): float => $t > 216 / 24389 ? $t ** (1 / 3) : (24389 / 27 * $t + 16) / 116;

        return [116 * $f($y) - 16, 500 * ($f($x) - $f($y)), 200 * ($f($y) - $f($z))];
    }

    /** the CIELAB chroma of the colour furthest from the grey axis among those whose channels spread by exactly $spread */
    private function widest(int $spread): float
    {
        $widest = 0.0;
        for ($low = 0; $low + $spread <= 255; $low++) {
            for ($dr = 0; $dr <= $spread; $dr++) {
                for ($dg = 0; $dg <= $spread; $dg++) {
                    for ($db = 0; $db <= $spread; $db++) {
                        if (min($dr, $dg, $db) !== 0 || max($dr, $dg, $db) !== $spread) {
                            continue;
                        }
                        [, $a, $b] = $this->lab([$low + $dr, $low + $dg, $low + $db]);
                        $widest = max($widest, hypot($a, $b));
                    }
                }
            }
        }

        return $widest;
    }

    public function test_the_width_of_the_grey_is_the_widest_at_which_no_colour_can_be_told_from_its_grey(): void
    {
        $widest = [];
        foreach ([1, 2, 3, 4] as $spread) {
            $widest[$spread] = $this->widest($spread);
        }

        $this->assertLessThan(self::JND, $widest[1], 'one step off: under a just-noticeable difference in the worst of 1530 colours');
        $this->assertLessThan(self::JND, $widest[2], 'two steps off: under it in the worst of 3048');
        $this->assertGreaterThan(self::JND, $widest[3], 'three steps off: the worst of 4554 is past it');
        $this->assertGreaterThan($widest[2], $widest[3]);
        $this->assertGreaterThan($widest[3], $widest[4]);
        $this->assertSame(2, $this->nearGrey(), 'NEAR_GREY is the widest spread under the line, which is 2');
    }
}
