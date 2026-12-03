<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\PanelPalette;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A brand colour with no colour in it (white, grey, black) has no hue to give the dark look: hsl() answers 0 for it, and 0 is red. The
 * dark surfaces of such an identity are neutral greys, not a brown. An identity that has a hue (a coloured brand colour, or a page with
 * a tint of its own) keeps every one of its 58 roles in both looks to the digit: tests/baselines/panel-palette-identities.json holds
 * what the palette answered for each of them before the neutral case was told apart. The night-blue entry was added when on_dark became
 * a near white (it was a mid blue, #718BB7): that role is the only one of it that moved, the other 57 are as they were.
 *
 * The same hue of 0 reached three more roles: the third brand colour (a grey made red), the backdrop (a grey second colour made maroon)
 * and the avatars (the four of a first colour with no colour in it turned from 0, and with two such colours the eight were four pairs).
 * They are told apart the same way. The two white-brand entries of the baseline are the only ones the avatar rule touches, and only in
 * the four avatars the first colour turns (1, 3, 5, 7: the same four colours as before, handed out in another order): TURNED_FROM_THE_FIRST_COLOUR.
 *
 * A colour within two of a grey is that grey (PanelPaletteNearGreyTest): white, black and grey a step off are in every list of colours with
 * no colour in them below, and the shortest "coloured" case is three past the grey, not one.
 */
class PanelPaletteIdentitiesTest extends TestCase
{
    /** the avatars that turn from the first brand colour: the only roles of the baseline that may differ when that colour has no hue */
    private const TURNED_FROM_THE_FIRST_COLOUR = ['avatar_initials_1', 'avatar_initials_3', 'avatar_initials_5', 'avatar_initials_7'];

    /** within this many degrees an avatar is on the hue it was asked to turn from (8-bit rounding of a colour moves its hue by a degree or two) */
    private const HUE_TOLERANCE = 4;

    /** the dark look's own surfaces and the text on them: all drawn from the page's hue (or from none) and from nothing else */
    private const DARK_SURFACES = [
        'background', 'background_alt', 'card', 'surface_alt', 'field', 'border', 'border_strong',
        'text', 'text_secondary', 'icon', 'header', 'header_band', 'on_header', 'nav_background', 'nav_inactive',
        'avatar_placeholder', 'shimmer_base', 'shimmer_highlight',
    ];

    /** @return array<string, string> */
    private static function page(string $primary, string $secondary, string $background): array
    {
        return ['primary' => $primary, 'secondary' => $secondary, 'background' => $background, 'card' => '#FFFFFF', 'text' => '#111111', 'header' => '#FFFFFF'];
    }

    /** @return array<string, array{0: array<string, string>}> */
    public static function neutralBrands(): array
    {
        return [
            'white on white' => [self::page('#FFFFFF', '#808080', '#FFFFFF')],
            'white with a blue second colour' => [self::page('#FFFFFF', '#1D4ED8', '#FFFFFF')],
            'white on a grey page' => [self::page('#FFFFFF', '#808080', '#F2F2F2')],
            'white on a page with a tint too faint to be a hue' => [self::page('#FFFFFF', '#808080', '#F4F4F5')],
            // saturation 0.10: warm (over 0.08) and still under the 0.12 a page needs before it gives the dark look its hue
            'white on a warm page too faint to be a hue' => [self::page('#FFFFFF', '#808080', '#807A68')],
            'grey' => [self::page('#808080', '#1D4ED8', '#FFFFFF')],
            'grey with a dark top bar' => [['primary' => '#9E9E9E', 'secondary' => '#9E9E9E', 'background' => '#EEEEEE', 'card' => '#FFFFFF', 'text' => '#212121', 'header' => '#212121']],
            'black' => [self::page('#000000', '#1D4ED8', '#F5F5F5')],
            'black with a white second colour' => [self::page('#000000', '#FFFFFF', '#F5F5F5')],
            'everything black' => [['primary' => '#000000', 'secondary' => '#000000', 'background' => '#000000', 'card' => '#000000', 'text' => '#000000', 'header' => '#000000']],
            'everything white' => [['primary' => '#FFFFFF', 'secondary' => '#FFFFFF', 'background' => '#FFFFFF', 'card' => '#FFFFFF', 'text' => '#FFFFFF', 'header' => '#FFFFFF']],
            // a colour within two of a grey is that grey (PanelPaletteNearGreyTest holds the rule); every property of the greys above holds for these
            'white a step off, on a page a step off' => [self::page('#FFFFFE', '#808080', '#FFFFFE')],
            'white a step off the other way, with a blue second colour' => [self::page('#FEFFFF', '#1D4ED8', '#FFFFFF')],
            'white two steps off, on a grey page' => [self::page('#FDFDFF', '#808080', '#F2F2F2')],
            'grey a step off' => [self::page('#808081', '#1D4ED8', '#FFFFFF')],
            'black a step off' => [self::page('#000001', '#1D4ED8', '#F5F5F5')],
            'black a step off, with a white second colour' => [self::page('#010000', '#FFFFFE', '#F5F5F5')],
            'everything a step off black' => [['primary' => '#000001', 'secondary' => '#010000', 'background' => '#000100', 'card' => '#010001', 'text' => '#000001', 'header' => '#010100']],
            'everything a step off white' => [['primary' => '#FFFFFE', 'secondary' => '#FEFFFF', 'background' => '#FFFEFF', 'card' => '#FEFEFF', 'text' => '#FFFFFE', 'header' => '#FFFEFE']],
        ];
    }

    /** @return array<string, array{six: array<string, string>, light: array<string, string>, dark: array<string, string>}> */
    private static function baseline(): array
    {
        return json_decode((string) file_get_contents(dirname(__DIR__) . '/baselines/panel-palette-identities.json'), true, 512, JSON_THROW_ON_ERROR);
    }

    /** @return array<string, array{0: string}> */
    public static function keptIdentities(): array
    {
        $names = array_keys(self::baseline());

        return array_combine($names, array_map(fn (string $name): array => [$name], $names));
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

    private function ratio(string $a, string $b): float
    {
        return PanelPalette::contrast($this->channels($a), $this->channels($b));
    }

    private function hue(string $hex): float
    {
        [$r, $g, $b] = array_map(fn (int $v): float => $v / 255, $this->channels($hex));
        $max = max($r, $g, $b);
        $d = $max - min($r, $g, $b);
        $h = match (true) {
            $d == 0.0 => 0.0,
            $max === $r => fmod(($g - $b) / $d + 6, 6),
            $max === $g => ($b - $r) / $d + 2,
            default => ($r - $g) / $d + 4,
        };

        return $h * 60;
    }

    private function hueGap(float $a, float $b): float
    {
        $d = abs($a - $b);

        return min($d, 360 - $d);
    }

    #[DataProvider('neutralBrands')]
    public function test_a_brand_with_no_colour_in_it_gives_the_dark_look_neutral_surfaces(array $six): void
    {
        $dark = PanelPalette::compute($six)['dark'];

        $tinted = [];
        foreach (self::DARK_SURFACES as $role) {
            if ($this->chroma($dark[$role]) !== 0) {
                $tinted[] = "$role {$dark[$role]}";
            }
        }
        $this->assertSame([], $tinted, 'the dark surfaces of a brand with no colour are grey (red, green and blue alike)');
    }

    #[DataProvider('neutralBrands')]
    public function test_the_neutral_dark_look_still_reads(array $six): void
    {
        $out = PanelPalette::compute($six);

        foreach (['light', 'dark'] as $mode) {
            $c = $out[$mode];
            foreach (['background', 'card', 'surface_alt'] as $surface) {
                foreach (['text', 'text_secondary'] as $ink) {
                    $this->assertGreaterThanOrEqual(4.5, $this->ratio($c[$ink], $c[$surface]), "$mode $ink on $surface");
                }
                $this->assertGreaterThanOrEqual(3.0, $this->ratio($c['border_strong'], $c[$surface]), "$mode border_strong on $surface");
            }
            $this->assertGreaterThanOrEqual(3.0, $this->ratio($c['icon'], $c['card']), "$mode icon");
            $this->assertGreaterThanOrEqual(3.0, $this->ratio($c['nav_inactive'], $c['nav_background']), "$mode nav_inactive");
            $this->assertGreaterThanOrEqual(4.5, $this->ratio($c['on_header'], $c['header']), "$mode on_header");
            $this->assertGreaterThanOrEqual(4.5, $this->ratio($c['on_primary'], $c['primary']), "$mode on_primary");
        }
    }

    public function test_the_light_look_of_a_neutral_brand_is_not_touched(): void
    {
        $light = PanelPalette::compute(self::page('#FFFFFF', '#808080', '#FFFFFF'))['light'];

        $this->assertSame('#FFFFFF', $light['background']);
        $this->assertSame('#FFFFFF', $light['card']);
        $this->assertSame('#FFFFFF', $light['primary']);
        $this->assertSame('#111111', $light['text']);
    }

    public function test_a_neutral_brand_on_a_page_that_has_a_hue_keeps_the_hue_of_the_page(): void
    {
        $cream = PanelPalette::compute(self::page('#FFFFFF', '#1D4ED8', '#FFF6DC'))['dark'];
        $cool = PanelPalette::compute(self::page('#FFFFFF', '#1D4ED8', '#F6F8FC'))['dark'];

        $this->assertGreaterThan(3, $this->chroma($cream['background']), 'the cream page tints its dark look');
        $this->assertLessThan(20, $this->hueGap($this->hue($cream['background']), $this->hue('#FFF6DC')), 'with the page\'s own hue');
        $this->assertGreaterThan(15, $this->chroma($cool['background']), 'the cool page keeps its night blue');
        $this->assertLessThan(20, $this->hueGap($this->hue($cool['background']), $this->hue('#F6F8FC')));
    }

    public static function colouredBrands(): array
    {
        // each one has two equal channels and a third that differs, by more than NEAR_GREY: it is a colour, however pale or dark, never the grey
        return [
            'violet' => ['#7C3AED'],
            'yellow (red and green equal)' => ['#FFFF00'],
            'cyan (green and blue equal)' => ['#00FFFF'],
            'magenta (red and blue equal)' => ['#FF00FF'],
            'a green too dark to see, three past the grey' => ['#010401'],
            'a pink too pale to see, three past the grey' => ['#FFFCFC'],
        ];
    }

    #[DataProvider('colouredBrands')]
    public function test_a_coloured_brand_on_a_plain_page_still_tints_the_dark_look_with_its_hue(string $brand): void
    {
        $dark = PanelPalette::compute(self::page($brand, '#808080', '#FFFFFF'))['dark'];

        $this->assertGreaterThan(0, $this->chroma($dark['background']), 'the dark page is tinted');
        $this->assertGreaterThan(0, $this->chroma($dark['text']), 'and so is the text on it');
        $this->assertLessThan(10, $this->hueGap($this->hue($dark['background']), $this->hue($brand)), 'with the hue of the brand colour');
    }

    /** @return array<string, array{0: string}> */
    public static function coloursWithNoHue(): array
    {
        return [
            'mid grey' => ['#808080'],
            'a light grey (a pink, once its saturation was raised)' => ['#F2F2F2'],
            'a dark grey' => ['#333333'],
            'black' => ['#000000'],
            'white' => ['#FFFFFF'],
            'white a step off (hsl() answers a saturation of 100% and a yellow)' => ['#FFFFFE'],
            'white a step off the other way (a teal)' => ['#FEFFFF'],
            'black a step off (a vivid blue once the dark look lifts it)' => ['#000001'],
            'a mid grey two steps off' => ['#7E8080'],
        ];
    }

    #[DataProvider('coloursWithNoHue')]
    public function test_the_third_brand_colour_of_a_primary_with_no_hue_is_that_primary_not_a_red(string $primary): void
    {
        $out = PanelPalette::compute(self::page($primary, '#1D4ED8', '#FFFFFF'));

        $tinted = [];
        foreach (['light', 'dark'] as $mode) {
            foreach (['tertiary', 'glow_3'] as $role) {
                if ($this->chroma($out[$mode][$role]) !== 0) {
                    $tinted[] = "$mode $role {$out[$mode][$role]}";
                }
            }
            $this->assertSame($out[$mode]['primary'], $out[$mode]['tertiary'], "$mode: there is no colour in it to raise, so the third colour is the primary");
        }
        $this->assertSame([], $tinted, 'raising the saturation of a grey at the hue hsl() answers for it (0) made it red');
    }

    #[DataProvider('coloursWithNoHue')]
    public function test_the_backdrop_of_a_second_colour_with_no_hue_is_grey_not_maroon(string $second): void
    {
        $out = PanelPalette::compute(self::page('#047857', $second, '#FFFFFF'));

        $tinted = [];
        foreach (['light', 'dark'] as $mode) {
            foreach (['backdrop_top', 'backdrop_bottom', 'scrim', 'cover_glass'] as $role) {
                if ($this->chroma($out[$mode][$role]) !== 0) {
                    $tinted[] = "$mode $role {$out[$mode][$role]}";
                }
            }
            foreach (['backdrop_top', 'backdrop_bottom'] as $role) {
                $this->assertGreaterThanOrEqual(4.5, $this->ratio($out[$mode]['on_dark'], $out[$mode][$role]), "$mode on_dark on $role");
            }
        }
        $this->assertSame([], $tinted, 'a backdrop painted from the hue hsl() answers for a grey (0) is maroon');
    }

    #[DataProvider('colouredBrands')]
    public function test_the_backdrop_of_a_second_colour_that_has_a_hue_keeps_that_hue(string $second): void
    {
        $out = PanelPalette::compute(self::page('#047857', $second, '#FFFFFF'));

        foreach (['light', 'dark'] as $mode) {
            foreach (['backdrop_top', 'backdrop_bottom'] as $role) {
                $this->assertGreaterThan(20, $this->chroma($out[$mode][$role]), "$mode $role is tinted");
                $this->assertLessThan(self::HUE_TOLERANCE, $this->hueGap($this->hue($out[$mode][$role]), $this->hue($second)), "$mode $role has the hue of the second colour");
            }
        }
    }

    /** @return array<int, float> the hue of each of the eight avatars, by number */
    private function avatarHues(array $look): array
    {
        $hues = [];
        for ($i = 1; $i <= 8; $i++) {
            $hues[$i] = $this->hue($look['avatar_initials_' . $i]);
        }

        return $hues;
    }

    private function avatarStart(): float
    {
        return (float) (new \ReflectionClassConstant(PanelPalette::class, 'HUES'))->getValue()['avatar'];
    }

    private function turn(float $hue, float $by): float
    {
        return fmod($hue + $by, 360.0);
    }

    public function test_the_avatars_of_a_first_colour_with_no_hue_turn_half_a_step_from_the_second_colour(): void
    {
        $out = PanelPalette::compute(self::page('#808080', '#1D4ED8', '#FFFFFF'));
        $second = $this->hue('#1D4ED8');

        foreach (['light', 'dark'] as $mode) {
            $hues = $this->avatarHues($out[$mode]);
            $this->assertLessThan(self::HUE_TOLERANCE, $this->hueGap($hues[1], $this->turn($second, 45)), "$mode avatar 1 sits half a step from the second colour (it turned from 0: 312)");
            $this->assertLessThan(self::HUE_TOLERANCE, $this->hueGap($hues[2], $second), "$mode avatar 2 is the second colour's own");
        }
    }

    public function test_the_avatars_of_a_second_colour_with_no_hue_turn_half_a_step_from_the_first_colour(): void
    {
        $out = PanelPalette::compute(self::page('#047857', '#FFFFFF', '#FFFFFF'));
        $first = $this->hue('#047857');

        foreach (['light', 'dark'] as $mode) {
            $hues = $this->avatarHues($out[$mode]);
            $this->assertLessThan(self::HUE_TOLERANCE, $this->hueGap($hues[1], $first), "$mode avatar 1 is the first colour's own");
            $this->assertLessThan(self::HUE_TOLERANCE, $this->hueGap($hues[2], $this->turn($first, 45)), "$mode avatar 2 sits half a step from the first colour (it turned from 0: 312)");
        }
    }

    /** @return array<string, array{0: array<string, string>}> */
    public static function brandsWithNoHueInEitherColour(): array
    {
        return [
            'a grey and a lighter grey' => [self::page('#808080', '#9E9E9E', '#FFFFFF')],
            'black and white' => [self::page('#000000', '#FFFFFF', '#F5F5F5')],
            'white and black' => [self::page('#FFFFFF', '#000000', '#F5F5F5')],
            'a dark top bar' => [['primary' => '#9E9E9E', 'secondary' => '#9E9E9E', 'background' => '#EEEEEE', 'card' => '#FFFFFF', 'text' => '#212121', 'header' => '#212121']],
            'white and black, each a step off' => [self::page('#FFFFFE', '#010000', '#F5F5F5')],
            'two greys, a step off' => [self::page('#808081', '#9E9F9E', '#FFFFFF')],
        ];
    }

    #[DataProvider('brandsWithNoHueInEitherColour')]
    public function test_a_brand_with_no_hue_in_either_colour_turns_its_avatars_from_the_documented_hue_not_from_zero(array $six): void
    {
        $out = PanelPalette::compute($six);

        foreach (['light', 'dark'] as $mode) {
            $hues = $this->avatarHues($out[$mode]);
            $this->assertLessThan(self::HUE_TOLERANCE, $this->hueGap($hues[1], $this->avatarStart()), "$mode avatar 1 is on the documented hue");
            $this->assertLessThan(self::HUE_TOLERANCE, $this->hueGap($hues[2], $this->turn($this->avatarStart(), 45)), "$mode avatar 2 sits half a step from it");
            $this->assertGreaterThanOrEqual(7, count(array_unique(array_map(fn (float $h): int => (int) round($h / 5), $hues))), "$mode: eight avatars are not four pairs of the same colour");
        }
    }

    #[DataProvider('keptIdentities')]
    public function test_an_identity_that_has_a_hue_keeps_every_role_in_both_looks(string $name): void
    {
        $kept = self::baseline()[$name];

        $now = PanelPalette::compute($kept['six']);
        $free = $this->chroma($kept['six']['primary']) === 0 ? self::TURNED_FROM_THE_FIRST_COLOUR : [];

        $moved = [];
        foreach (['light', 'dark'] as $mode) {
            $this->assertSame(PanelPalette::ROLES, array_keys($now[$mode]), "$name $mode");
            foreach ($kept[$mode] as $role => $hex) {
                if ($now[$mode][$role] !== $hex && ! in_array($role, $free, true)) {
                    $moved[] = "$mode $role: $hex -> {$now[$mode][$role]}";
                }
            }
        }
        $this->assertSame([], $moved, "$name: roles that moved");
    }

    public function test_the_baseline_holds_the_default_and_every_one_of_its_58_roles(): void
    {
        $baseline = self::baseline();

        $this->assertArrayHasKey('App Go default', $baseline);
        $this->assertCount(58, PanelPalette::ROLES);
        foreach ($baseline as $name => $identity) {
            foreach (['light', 'dark'] as $mode) {
                $this->assertSame(PanelPalette::ROLES, array_keys($identity[$mode]), "$name $mode");
            }
        }
    }
}
