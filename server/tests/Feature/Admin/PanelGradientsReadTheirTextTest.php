<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Support\PanelPalette;
use App\Support\PanelTheme;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * A gradient that starts at a flat fill (the brand colour or a tone) carries the text of that fill: the handle of a success switch, the active page of
 * a pager, a banner. The text is worked out for the fill (--on-success ...), so it has to read at every point of the line, not only at its start: the
 * end of each gradient was a mix toward the ink, and a dark text on a pale green went to 3.5:1 at the end of the default look's switch and 2.9:1 on a
 * pastel one (1500 sixes: the success gradient was under 4.5:1 in 920 of 3000 looks, the brand gradient in 1539, the danger gradient in 1709).
 *
 * The gradients are read as the stylesheets write them (var() of a token, color-mix() of two tokens) and the colours are the real tokens of a six, so a
 * stylesheet that goes back to a mix toward the ink fails here, and so does a token that stops leaving the text its 4.5:1.
 */
class PanelGradientsReadTheirTextTest extends TestCase
{
    /** the stylesheets and the theme file the panel's gradients are written in */
    private const SHEETS = [
        'resources/views/css/theme-token-values.blade.php', 'resources/views/css/theme-tokens.blade.php',
        'public/css/engine-skin.css', 'public/css/panel-engine.css', 'public/css/panel-widgets.css', 'public/css/panel-shell.css', 'public/css/panel-kit.css',
    ];

    /** the fill a gradient starts at => the token of the text that reads on that fill */
    private const TEXT_OF = [
        '--accent' => '--accent-contrast', '--success' => '--on-success', '--info' => '--on-info', '--danger' => '--on-danger', '--warning' => '--on-warning',
    ];

    /** @var array<string, list<string>> the gradients written in each stylesheet */
    private static array $written = [];

    /** @return array<string, array{0: array<string, string>}> */
    public static function sixes(): array
    {
        return [
            'the six a fresh install starts from' => [['primary' => '#047857', 'secondary' => '#1D4ED8', 'background' => '#F6F8FC', 'card' => '#FFFFFF', 'text' => '#0B1020', 'header' => '#FFFFFF']],
            'a yellow on cream' => [['primary' => '#FFD400', 'secondary' => '#FF8A00', 'background' => '#FFFBEA', 'card' => '#FFFFFF', 'text' => '#1F1A00', 'header' => '#FFF3B0']],
            'a red brand colour' => [['primary' => '#D32F2F', 'secondary' => '#FF7043', 'background' => '#FFF5F5', 'card' => '#FFFFFF', 'text' => '#2B0A0A', 'header' => '#FDECEC']],
            'a pastel brand colour' => [['primary' => '#9AE6B4', 'secondary' => '#FBD38D', 'background' => '#F7FAFC', 'card' => '#FFFFFF', 'text' => '#2D3748', 'header' => '#EDF2F7']],
            'a night-blue page' => [['primary' => '#3B82F6', 'secondary' => '#A78BFA', 'background' => '#0F172A', 'card' => '#1E293B', 'text' => '#F1F5F9', 'header' => '#0B1220']],
            'white on white' => [['primary' => '#FFFFFF', 'secondary' => '#EEEEEE', 'background' => '#FFFFFF', 'card' => '#FFFFFF', 'text' => '#111111', 'header' => '#FFFFFF']],
        ];
    }

    private function sheet(string $path): string
    {
        return (string) preg_replace('#/\*.*?\*/#s', '', (string) file_get_contents(dirname(__DIR__, 3) . '/' . $path));
    }

    /** @return list<string> the inside of every linear-gradient(...) of a text (the matching parenthesis, not the first one) */
    private function gradients(string $css): array
    {
        $found = [];
        $at = 0;
        while (($open = strpos($css, 'linear-gradient(', $at)) !== false) {
            $start = $open + strlen('linear-gradient(');
            for ($depth = 1, $i = $start, $n = strlen($css); $i < $n && $depth > 0; $i++) {
                $depth += $css[$i] === '(' ? 1 : ($css[$i] === ')' ? -1 : 0);
            }
            $found[] = substr($css, $start, $i - $start - 1);
            $at = $i;
        }

        return $found;
    }

    /** @return list<string> the comma-separated parts of a gradient (its angle and its stops), a comma inside a function does not split */
    private function parts(string $inside): array
    {
        $parts = [];
        $depth = 0;
        $from = 0;
        for ($i = 0, $n = strlen($inside); $i < $n; $i++) {
            $depth += $inside[$i] === '(' ? 1 : ($inside[$i] === ')' ? -1 : 0);
            if ($inside[$i] === ',' && $depth === 0) {
                $parts[] = trim(substr($inside, $from, $i - $from));
                $from = $i + 1;
            }
        }
        $parts[] = trim(substr($inside, $from));

        return $parts;
    }

    /** the colour of one stop as the browser works it out from the tokens of a look: var(--x), or color-mix(in srgb, var(--x) 72%, var(--y)); null for anything else */
    private function stop(string $expr, array $t): ?array
    {
        $expr = (string) preg_replace('/\s+\d+%$/', '', trim($expr));
        $token = fn (string $name): ?array => isset($t[$name]) && preg_match('/^#[0-9A-Fa-f]{6}$/', $t[$name]) ? PanelPalette::rgb($t[$name]) : null;

        if (preg_match('/^var\((--[a-z-]+)\)$/', $expr, $m)) {
            return $token($m[1]);
        }
        if (preg_match('/^color-mix\(\s*in srgb\s*,\s*var\((--[a-z-]+)\)\s+(\d+(?:\.\d+)?)%\s*,\s*var\((--[a-z-]+)\)\s*\)$/', $expr, $m)) {
            $a = $token($m[1]);
            $b = $token($m[3]);

            return $a && $b ? PanelPalette::mix($b, $a, (float) $m[2] / 100) : null;
        }

        return null;
    }

    /** the first token of a stop (var(--accent) or color-mix(in srgb, var(--accent) 50%, ...)) */
    private function firstToken(string $expr): ?string
    {
        return preg_match('/var\((--[a-z-]+)\)/', $expr, $m) ? $m[1] : null;
    }

    /**
     * @return array{0: int, 1: list<string>} how many gradients of a fill were read, and the points where the text did not reach 4.5:1
     */
    private function readAll(array $t, string $label): array
    {
        $read = 0;
        $bad = [];
        foreach (self::SHEETS as $path) {
            // the stylesheets are read once for all the sixes of a run
            foreach (self::$written[$path] ??= $this->gradients($this->sheet($path)) as $inside) {
                $parts = $this->parts($inside);
                array_shift($parts); // the angle or the direction
                $first = $parts !== [] ? $this->firstToken($parts[0]) : null;
                if ($first === null || ! isset(self::TEXT_OF[$first]) || ! preg_match('/^var\(/', $parts[0])) {
                    continue;
                }
                $stops = array_map(fn (string $p): ?array => $this->stop($p, $t), $parts);
                if (in_array(null, $stops, true) || count($stops) < 2) {
                    continue;
                }
                $read++;
                $on = PanelPalette::rgb($t[self::TEXT_OF[$first]]);
                for ($s = 0; $s < count($stops) - 1; $s++) {
                    for ($k = 0; $k <= 10; $k++) {
                        $point = PanelPalette::mix($stops[$s], $stops[$s + 1], $k / 10);
                        $ratio = PanelPalette::contrast($on, $point);
                        if ($ratio < 4.5) {
                            $bad[] = sprintf('%s %s: %s on %s at %d%% of stop %d: %.2f', $label, $path, self::TEXT_OF[$first], PanelPalette::hex($point), $k * 10, $s + 1, $ratio);
                        }
                    }
                }
            }
        }

        return [$read, array_values(array_unique($bad))];
    }

    #[DataProvider('sixes')]
    public function test_the_text_of_a_fill_reads_along_every_gradient_that_starts_at_that_fill(array $six): void
    {
        foreach (PanelTheme::tokens($six) as $look => $t) {
            [$read, $bad] = $this->readAll($t, $look);

            $this->assertGreaterThanOrEqual(11, $read, "$look: the gradients of the brand colour and the four tones are read (the token file and the pager and switch rules of the skin)");
            $this->assertSame([], $bad);
        }
    }

    public function test_the_text_reads_along_the_gradients_for_a_wide_spread_of_sixes(): void
    {
        mt_srand(20261104);
        $at = fn (float $h, float $s, float $l): string => PanelPalette::hex(PanelPalette::fromHsl($h, $s, $l));
        for ($i = 0; $i < 50; $i++) {
            $h = (float) mt_rand(0, 359);
            $lightPage = mt_rand(0, 2) > 0;
            $six = [
                'primary' => $at($h, mt_rand(0, 100) / 100, mt_rand(8, 95) / 100),
                'secondary' => $at(fmod($h + mt_rand(0, 359), 360), mt_rand(0, 100) / 100, mt_rand(8, 95) / 100),
                'background' => $lightPage ? $at($h, mt_rand(0, 60) / 100, mt_rand(55, 100) / 100) : $at($h, mt_rand(0, 60) / 100, mt_rand(0, 30) / 100),
                'card' => $lightPage ? $at($h, mt_rand(0, 40) / 100, mt_rand(70, 100) / 100) : $at($h, mt_rand(0, 60) / 100, mt_rand(0, 35) / 100),
                'text' => $lightPage ? $at($h, mt_rand(0, 60) / 100, mt_rand(0, 60) / 100) : $at($h, mt_rand(0, 60) / 100, mt_rand(40, 100) / 100),
                'header' => $at($h, mt_rand(0, 60) / 100, mt_rand(0, 100) / 100),
            ];
            foreach (PanelTheme::tokens($six) as $look => $t) {
                [, $bad] = $this->readAll($t, "set $i " . json_encode($six) . " $look");
                $this->assertSame([], $bad);
            }
        }
    }

    public function test_the_far_end_of_a_tone_is_a_value_of_the_theme_not_a_mix_written_in_the_stylesheet(): void
    {
        $css = $this->sheet('resources/views/css/theme-token-values.blade.php');

        foreach (['info' => '--gradient-3', 'success' => '--gradient-4', 'danger' => '--gradient-danger', 'warning' => '--gradient-warning'] as $tone => $token) {
            $this->assertMatchesRegularExpression('/' . preg_quote($token, '/') . ':\s*linear-gradient\(135deg,\s*var\(--' . $tone . '\),\s*var\(--' . $tone . '-strong\)\)/', $css, "$token ends at --$tone-strong");
        }
        $this->assertDoesNotMatchRegularExpression('/--gradient-[a-z0-9]+:[^;]*--shadow-ink/', $css, 'no gradient mixes its end toward the ink');
    }
}
