<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\PanelPalette;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The palette is computed from six colours. Whatever an admin types, every role exists in both looks, and the contrast the
 * product promises holds: text 4.5:1 on every surface, icons, the strong border, the bottom bar and the status fills 3:1.
 */
class PanelPaletteTest extends TestCase
{
    private const SURFACES = ['background', 'card', 'surface_alt'];

    /** @return array<string, array{0: array<string, string>}> */
    public static function brands(): array
    {
        $same = fn (string $hex): array => ['primary' => $hex, 'secondary' => $hex, 'background' => $hex, 'card' => $hex, 'text' => $hex, 'header' => $hex];

        return [
            'App Go default' => [['primary' => '#047857', 'secondary' => '#1D4ED8', 'background' => '#F6F8FC', 'card' => '#FFFFFF', 'text' => '#0B1020', 'header' => '#FFFFFF']],
            'loud yellow' => [['primary' => '#FFFF00', 'secondary' => '#FFEB00', 'background' => '#FFFF66', 'card' => '#FFFF99', 'text' => '#FFFF00', 'header' => '#FFFF00']],
            'black' => [$same('#000000')],
            'white on white' => [$same('#FFFFFF')],
            'red' => [$same('#FF0000')],
            'text the colour of the page' => [['primary' => '#2E7D32', 'secondary' => '#7B1FA2', 'background' => '#808080', 'card' => '#808080', 'text' => '#808080', 'header' => '#808080']],
            'dark page under a white card, text in between' => [['primary' => '#777777', 'secondary' => '#777777', 'background' => '#000000', 'card' => '#FFFFFF', 'text' => '#777777', 'header' => '#000000']],
            'red identity' => [['primary' => '#DC2626', 'secondary' => '#1D4ED8', 'background' => '#F6F8FC', 'card' => '#FFFFFF', 'text' => '#0B1020', 'header' => '#FFFFFF']],
            'yellow on cream' => [['primary' => '#FFD400', 'secondary' => '#1D4ED8', 'background' => '#FFF6DC', 'card' => '#FFFFFF', 'text' => '#0B1020', 'header' => '#FFFFFF']],
            'dark top bar with dark text' => [['primary' => '#047857', 'secondary' => '#1D4ED8', 'background' => '#F6F8FC', 'card' => '#FFFFFF', 'text' => '#0B1020', 'header' => '#0B1020']],
            'mid grey page and a black card' => [['primary' => '#00FF00', 'secondary' => '#FF00FF', 'background' => '#777777', 'card' => '#000000', 'text' => '#777777', 'header' => '#777777']],
        ];
    }

    private function ratio(string $a, string $b): float
    {
        return PanelPalette::contrast(PanelPalette::rgb(substr($a, -6)), PanelPalette::rgb(substr($b, -6)));
    }

    #[DataProvider('brands')]
    public function test_every_role_exists_in_both_looks_and_is_a_colour(array $six): void
    {
        $out = PanelPalette::compute($six);

        $this->assertCount(58, PanelPalette::ROLES);
        foreach (['light', 'dark'] as $mode) {
            $this->assertSame(PanelPalette::ROLES, array_keys($out[$mode]), $mode);
            foreach ($out[$mode] as $role => $hex) {
                $pattern = in_array($role, ['scrim', 'cover_glass'], true) ? '/^#[0-9A-F]{8}$/D' : '/^#[0-9A-F]{6}$/D';
                $this->assertMatchesRegularExpression($pattern, $hex, "$mode $role");
            }
        }
    }

    #[DataProvider('brands')]
    public function test_the_contrast_is_guaranteed_in_both_looks(array $six): void
    {
        $out = PanelPalette::compute($six);

        foreach (['light', 'dark'] as $mode) {
            $c = $out[$mode];
            foreach (self::SURFACES as $surface) {
                foreach (['text', 'text_secondary', 'danger_ink', 'success_ink'] as $ink) {
                    $this->assertGreaterThanOrEqual(4.5, $this->ratio($c[$ink], $c[$surface]), "$mode $ink on $surface");
                }
                $this->assertGreaterThanOrEqual(3.0, $this->ratio($c['border_strong'], $c[$surface]), "$mode border_strong on $surface");
            }
            $this->assertGreaterThanOrEqual(4.5, $this->ratio($c['info'], $c['card']), "$mode info");
            $this->assertGreaterThanOrEqual(3.0, $this->ratio($c['icon'], $c['card']), "$mode icon");
            $this->assertGreaterThanOrEqual(3.0, $this->ratio($c['nav_active'], $c['nav_background']), "$mode nav_active");
            $this->assertGreaterThanOrEqual(3.0, $this->ratio($c['nav_inactive'], $c['nav_background']), "$mode nav_inactive");
            foreach (['danger', 'success', 'warning', 'alert_strip'] as $fill) {
                $this->assertGreaterThanOrEqual(3.0, $this->ratio($c[$fill], $c['card']), "$mode $fill");
            }
            $this->assertGreaterThanOrEqual(4.5, $this->ratio($c['on_primary'], $c['primary']), "$mode on_primary");
            $this->assertGreaterThanOrEqual(3.2, $this->ratio($c['nav_active'], $c['nav_background']), "$mode nav_active clears 3:1 with room");
            foreach (['background', 'card'] as $page) {
                $this->assertGreaterThanOrEqual(3.0, $this->ratio($c['primary_edge'], $c[$page]), "$mode primary_edge on $page");
            }
            $this->assertGreaterThanOrEqual(3.0, $this->ratio($c['checkbox_check'], $c['checkbox']), "$mode checkbox tick");
            $this->assertGreaterThanOrEqual(3.0, $this->ratio($c['message_read_tick'], $c['primary']), "$mode read tick on the sender bubble");
            $this->assertGreaterThanOrEqual(4.5, $this->ratio($c['on_header'], $c['header']), "$mode on_header");
            $this->assertGreaterThanOrEqual(4.5, $this->ratio($c['on_header'], $c['header_band']), "$mode on_header on the header band");
            for ($i = 1; $i <= 8; $i++) {
                $this->assertGreaterThanOrEqual(4.5, $this->ratio($c['on_dark'], $c['avatar_initials_' . $i]), "$mode letters on avatar $i");
            }
            foreach (['backdrop_top', 'backdrop_bottom'] as $role) {
                $this->assertGreaterThanOrEqual(4.5, $this->ratio($c['on_dark'], $c[$role]), "$mode on_dark on $role");
            }
        }
    }

    public function test_the_default_six_give_the_look_the_app_has_today(): void
    {
        $out = PanelPalette::compute(['primary' => '#047857', 'secondary' => '#1D4ED8', 'background' => '#F6F8FC', 'card' => '#FFFFFF', 'text' => '#0B1020', 'header' => '#FFFFFF']);

        $this->assertSame('#0B1020', $out['light']['text']);
        $this->assertSame('#FFFFFF', $out['light']['on_primary']);
        $this->assertSame($out['dark']['background'], $out['dark']['on_primary'], 'a bright dark-look primary takes the dark page colour for its text');
        $this->assertSame($out['dark']['background'], $out['dark']['header']);
        $this->assertSame('#1D4ED8', $out['light']['info']);
    }

    public function test_the_dark_top_bar_and_its_band_are_one_colour_for_every_brand(): void
    {
        foreach (self::brands() as $name => [$six]) {
            $dark = PanelPalette::compute($six)['dark'];
            $this->assertSame($dark['header'], $dark['header_band'], $name);
            $this->assertSame($dark['background'], $dark['header_band'], $name);
        }
    }

    public function test_a_dark_page_under_a_white_card_pulls_the_card_toward_the_page_and_the_text_still_reads(): void
    {
        $six = ['primary' => '#777777', 'secondary' => '#777777', 'background' => '#000000', 'card' => '#FFFFFF', 'text' => '#777777', 'header' => '#000000'];

        $light = PanelPalette::compute($six)['light'];

        $this->assertNotSame('#FFFFFF', $light['card'], 'the white card was pulled toward the black page');
        $this->assertNotSame('#000000', $light['card'], 'only as far as the text needs: the card is not the page');
        $this->assertSame('#404040', $light['card'], 'each pull halves the way to the page');
        foreach (self::SURFACES as $surface) {
            $this->assertGreaterThanOrEqual(4.5, $this->ratio($light['text'], $light[$surface]), "text on $surface");
            $this->assertGreaterThanOrEqual(4.5, $this->ratio($light['text_secondary'], $light[$surface]), "text_secondary on $surface");
        }
    }

    public function test_the_contrast_holds_for_random_brands_where_one_lightness_step_used_to_miss_it(): void
    {
        mt_srand(42);
        $hex = fn (): string => sprintf('#%02X%02X%02X', mt_rand(0, 255), mt_rand(0, 255), mt_rand(0, 255));
        $misses = [];
        for ($n = 0; $n < 400; $n++) {
            $c = PanelPalette::compute(['primary' => $hex(), 'secondary' => $hex(), 'background' => $hex(), 'card' => $hex(), 'text' => $hex(), 'header' => $hex()]);
            foreach (['light', 'dark'] as $mode) {
                foreach (self::SURFACES as $surface) {
                    foreach (['text', 'text_secondary', 'danger_ink', 'success_ink'] as $ink) {
                        if ($this->ratio($c[$mode][$ink], $c[$mode][$surface]) < 4.5) {
                            $misses[] = "$n $mode $ink on $surface";
                        }
                    }
                }
            }
        }
        $this->assertSame([], $misses);
    }

    private function hue(string $hex): float
    {
        [$r, $g, $b] = array_map(fn (int $v): float => $v / 255, PanelPalette::rgb($hex));
        $max = max($r, $g, $b);
        $d = $max - min($r, $g, $b);
        if ($d == 0.0) {
            return 0.0;
        }
        $h = match (true) {
            $max === $r => fmod(($g - $b) / $d + 6, 6),
            $max === $g => ($b - $r) / $d + 2,
            default => ($r - $g) / $d + 4,
        };

        return $h * 60;
    }

    private function saturation(string $hex): float
    {
        [$r, $g, $b] = array_map(fn (int $v): float => $v / 255, PanelPalette::rgb($hex));
        $d = max($r, $g, $b) - min($r, $g, $b);
        $l = (max($r, $g, $b) + min($r, $g, $b)) / 2;

        return $d == 0.0 ? 0.0 : $d / (1 - abs(2 * $l - 1));
    }

    private function hueGap(float $a, float $b): float
    {
        $d = abs($a - $b);

        return min($d, 360 - $d);
    }

    public function test_a_brand_colour_too_pale_for_the_page_keeps_its_fill_and_gets_a_visible_edge(): void
    {
        $light = PanelPalette::compute(self::brands()['yellow on cream'][0])['light'];

        $this->assertSame('#FFD400', $light['primary']);
        $this->assertLessThan(3.0, $this->ratio($light['primary'], $light['background']), 'the yellow alone is lost on the cream');
        $this->assertGreaterThanOrEqual(3.0, $this->ratio($light['primary_edge'], $light['background']));
        $this->assertNotSame($light['primary'], $light['primary_edge']);
        $this->assertLessThan($this->ratio($light['primary'], '#000000'), $this->ratio($light['primary_edge'], '#000000'), 'the edge is darker than the pale colour');

        $green = PanelPalette::compute(self::brands()['App Go default'][0])['light'];
        $this->assertSame($green['primary'], $green['primary_edge'], 'a colour that is seen is its own edge');
    }

    public function test_the_edge_is_the_brand_colour_25_percent_darker_when_that_is_enough(): void
    {
        $six = ['primary' => '#FB923C', 'secondary' => '#1D4ED8', 'background' => '#FFFFFF', 'card' => '#FFFFFF', 'text' => '#0B1020', 'header' => '#FFFFFF'];
        $light = PanelPalette::compute($six)['light'];
        $lightness = function (string $hex): float {
            [$r, $g, $b] = array_map(fn (int $v): float => $v / 255, PanelPalette::rgb($hex));

            return (max($r, $g, $b) + min($r, $g, $b)) / 2;
        };

        $this->assertLessThan(3.0, $this->ratio('#FB923C', '#FFFFFF'), 'the orange is pale on white');
        $this->assertEqualsWithDelta(0.75 * $lightness('#FB923C'), $lightness($light['primary_edge']), 0.01, 'a quarter darker, not just darker');
    }

    public function test_the_edge_is_found_when_the_page_is_darker_than_the_brand(): void
    {
        $light = PanelPalette::compute(['primary' => '#FFD400', 'secondary' => '#FFD400', 'background' => '#0B1020', 'card' => '#0B1020', 'text' => '#FFFFFF', 'header' => '#0B1020'])['light'];

        $this->assertGreaterThanOrEqual(3.0, $this->ratio($light['primary_edge'], $light['background']));
    }

    public function test_a_brand_near_the_danger_red_does_not_swallow_it(): void
    {
        foreach (['red identity', 'red'] as $name) {
            $c = PanelPalette::compute(self::brands()[$name][0]);
            foreach (['light', 'dark'] as $mode) {
                $this->assertGreaterThanOrEqual(1.5, $this->ratio($c[$mode]['danger'], $c[$mode]['primary']), "$name $mode danger against the brand");
                $this->assertGreaterThanOrEqual(3.0, $this->ratio($c[$mode]['danger'], $c[$mode]['card']), "$name $mode danger on the card");
                [$rd, $gd, $bd] = PanelPalette::rgb($c[$mode]['danger']);
                $this->assertTrue($rd > $gd && $rd > $bd, "$name $mode danger is still red");
            }
        }
    }

    public function test_a_warm_page_gives_a_quiet_dark_look_with_no_grey_end(): void
    {
        $dark = PanelPalette::compute(self::brands()['yellow on cream'][0])['dark'];

        foreach (['background', 'card', 'surface_alt', 'background_end'] as $role) {
            $this->assertLessThanOrEqual(0.24, $this->saturation($dark[$role]), "$role is held to about 20% saturation (8-bit rounding of a dark tone adds a little)");
        }
        $this->assertGreaterThan(0.05, $this->saturation($dark['background_end']), 'the end of the page is not grey');
        $this->assertLessThan(20, $this->hueGap($this->hue($dark['background']), $this->hue($dark['background_end'])), 'the end of the page is the page\'s hue');

        $cool = PanelPalette::compute(self::brands()['App Go default'][0])['dark'];
        $this->assertGreaterThan(0.25, $this->saturation($cool['background']), 'a cool page keeps its night blue');
    }

    public function test_no_avatar_is_a_red_a_mustard_or_an_olive_for_any_brand(): void
    {
        foreach (self::brands() as $name => [$six]) {
            $c = PanelPalette::compute($six);
            foreach (['light', 'dark'] as $mode) {
                for ($i = 1; $i <= 8; $i++) {
                    $hex = $c[$mode]['avatar_initials_' . $i];
                    if ($this->saturation($hex) < 0.15) {
                        continue;
                    }
                    $h = $this->hue($hex);
                    $this->assertTrue($h >= 90 && $h <= 316, "$name $mode avatar $i hue $h is in the red, mustard or olive arc");
                }
            }
        }
    }

    public function test_the_third_brand_colour_is_the_brand_with_more_colour_not_a_grey_between_two(): void
    {
        foreach (['yellow on cream', 'red identity', 'App Go default'] as $name) {
            $six = self::brands()[$name][0];
            $light = PanelPalette::compute($six)['light'];
            $this->assertLessThan(3, $this->hueGap($this->hue($light['tertiary']), $this->hue($light['primary'])), $name);
            $this->assertGreaterThanOrEqual($this->saturation($light['primary']) - 0.02, $this->saturation($light['tertiary']), $name);
            $this->assertGreaterThanOrEqual(0.5, $this->saturation($light['tertiary']), $name);
        }
    }

    public function test_the_read_tick_stays_blue_and_reads_on_the_bubble_for_the_three_identities(): void
    {
        foreach (['App Go default', 'red identity', 'yellow on cream'] as $name) {
            $c = PanelPalette::compute(self::brands()[$name][0]);
            foreach (['light', 'dark'] as $mode) {
                $tick = $c[$mode]['message_read_tick'];
                $this->assertGreaterThanOrEqual(3.0, $this->ratio($tick, $c[$mode]['primary']), "$name $mode");
                $this->assertTrue($this->hue($tick) >= 190 && $this->hue($tick) <= 250 || $tick === $c[$mode]['secondary'], "$name $mode tick $tick is blue");
            }
        }
    }

    public function test_the_dark_look_is_a_function_of_the_six_only(): void
    {
        $a = ['primary' => '#047857', 'secondary' => '#1D4ED8', 'background' => '#F6F8FC', 'card' => '#FFFFFF', 'text' => '#0B1020', 'header' => '#FFFFFF'];
        $b = $a;
        $b['text'] = '#222222';
        $b['header'] = '#CCCCCC';

        $this->assertSame(PanelPalette::compute($a)['dark']['background'], PanelPalette::compute($b)['dark']['background'], 'the dark surfaces do not move with the text or the header');
        $this->assertSame(PanelPalette::compute($a), PanelPalette::compute($a), 'same six, same palette');
        $this->assertNotSame(PanelPalette::compute($a)['light']['primary'], PanelPalette::compute(['primary' => '#FF0066'] + $a)['light']['primary']);
    }

    public function test_the_meaning_of_a_status_colour_survives_any_brand(): void
    {
        foreach (self::brands() as $name => [$six]) {
            $c = PanelPalette::compute($six);
            foreach (['light', 'dark'] as $mode) {
                [$rd, $gd, $bd] = PanelPalette::rgb($c[$mode]['danger']);
                $this->assertTrue($rd > $gd && $rd > $bd, "$name $mode danger stays red");
                [$rs, $gs, $bs] = PanelPalette::rgb($c[$mode]['success']);
                $this->assertTrue($gs > $rs && $gs > $bs, "$name $mode success stays green");
                [$rt, $gt, $bt] = PanelPalette::rgb($c[$mode]['message_read_tick']);
                $this->assertTrue($bt >= $rt && $bt >= $gt, "$name $mode the read tick stays blue");
            }
        }
    }

    public function test_the_class_holds_no_colour_value(): void
    {
        $source = (string) file_get_contents(dirname(__DIR__, 2) . '/app/Support/PanelPalette.php');
        $this->assertDoesNotMatchRegularExpression('/#[0-9A-Fa-f]{6}\b/', $source);
        $this->assertDoesNotMatchRegularExpression('/0x[0-9A-Fa-f]{6}\b/', $source);
    }
}
