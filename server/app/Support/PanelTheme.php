<?php

namespace App\Support;

/**
 * The admin panel's colours, taken from the same six colours the app is painted with (PanelColors) through the same calculation
 * (PanelPalette): one place changes the app and the panel. Nothing in the panel's stylesheet, its pages or its e-mails is a colour value;
 * every one of them is a var(--token) that tokens() answers (the stylesheet), or a value of mail() (an e-mail cannot read a CSS variable).
 *
 * tokens() answers, for each look, the CSS variables whose value is a colour of the palette, and the ones that have to be worked out to
 * read (a hover that moves away from its text, a tone as text moved until it reads on every surface); two are not a colour: --scheme (the browser's
 * light or dark) and --accent-pill-share (how much of --accent-pill-tone the pill of the active item is). The variables that are a plain mix
 * of two other variables (a tint, a soft fill) are written in the stylesheet itself as color-mix() of those variables, so they follow
 * without a number here.
 */
final class PanelTheme
{
    /**
     * how far (lightness, 0-1) a flat fill moves away from its text when the pointer is over it, and when it is pressed: [darker, lighter]. A fill
     * under a light text moves darker, where the contrast climbs fast for a step (near black), so it takes the smaller step; a fill under a dark
     * text moves lighter, where it climbs slowly, so it takes the larger one.
     */
    private const HOVER = [0.06, 0.12];
    private const PRESSED = [0.10, 0.18];

    /** how far (lightness, 0-1) the far end of a gradient is moved from its start when the deeper tone does not leave the text on it 4.5:1: [darker, lighter] */
    private const GRADIENT_END = [0.10, 0.10];

    /** the colour difference (CIE76) from which the brand colour is told from the page and the card: under it a fill, a pill or a line of it draws nothing */
    private const SEEN = 20.0;

    /** the least contrast (WCAG) the pill of the active item has with the surface it sits on: 12% of a pastel green is 1.05:1 on a white bar, a pill nobody sees */
    private const PILL_SEEN = 1.13;

    /** the most (percent) of the brand colour a pill is: above it the pill is the brand colour, a fill, not a tint of it */
    private const PILL_MAX = 45;

    /** the contrast the text of the active item has on its pill, and no less than the secondary text has there */
    private const ACTIVE_TEXT = 7.0;

    /** how far (0-1) a fill that is the text colour moves toward the card when the pointer is over it, and when it is pressed (it has no lightness left to move away with) */
    private const INK_HOVER = 0.14;
    private const INK_PRESSED = 0.24;

    /** the most (WCAG contrast on the card, dark look) a colourless fill of the default logo tile may be: a white tile on a dark bar is 17:1, a coloured brand's is 6 to 7 */
    private const TILE_MAX = 7.0;

    /** under this chroma (Lab) a colour is a grey with a tint in it, not a colour: white, a near-white blue, a silver */
    private const COLOURLESS = 15.0;

    /** @var array<string, array<string, array<string, string>>> memo by the six (one panel page may ask more than once; a long-lived worker keeps it) */
    private static array $memo = [];

    /** @var array<string, array{light: array<string, string>, dark: array<string, string>}> the palette of a six, by the six (same reason) */
    private static array $palettes = [];

    /** @return array{light: array<string, string>, dark: array<string, string>} CSS variable name (with --) => colour */
    public static function tokens(?array $six = null): array
    {
        $six ??= PanelColors::six();
        $key = md5(json_encode($six));
        if (! isset(self::$memo[$key])) {
            if (count(self::$memo) > 8) {
                self::$memo = [];
            }
            $r = self::palette($six);
            self::$memo[$key] = ['light' => self::look($r['light'], false), 'dark' => self::look($r['dark'], true)];
        }

        return self::$memo[$key];
    }

    /**
     * The two texts a flat fill is read with, in the light look (the one the six are typed in): the light text is the palette's own text-on-colour
     * role (on_dark, the --on-color token) and the dark text is the text colour (--text-primary). The colour field's verdict judges a typed colour by
     * these two, so it follows Settings > App colors like every other colour of the panel; a screen that needs "the light text" asks here too.
     *
     * @return array{light: string, dark: string} #RRGGBB
     */
    public static function textOnFill(?array $six = null): array
    {
        $light = self::palette($six ?? PanelColors::six())['light'];

        return ['light' => $light['on_dark'], 'dark' => $light['text']];
    }

    /**
     * The values an e-mail is painted with (the light look; an inbox has no dark switch we can read).
     *
     * @return array<string, string> body, card, text, muted, border, link, primary, on_primary, success, on_success, danger, on_danger, quote
     */
    public static function mail(?array $six = null): array
    {
        $light = self::palette($six ?? PanelColors::six())['light'];
        $card = PanelPalette::rgb($light['card']);
        $fill = fn (string $role): string => PanelPalette::hex(self::onFill($light, PanelPalette::rgb($light[$role])));

        return [
            'body' => $light['background'],
            'card' => $light['card'],
            'text' => $light['text'],
            'muted' => $light['text_secondary'],
            'border' => $light['border'],
            'link' => PanelPalette::hex(PanelPalette::reach(PanelPalette::rgb($light['primary']), [$card], 4.5)),
            'primary' => $light['primary'],
            'on_primary' => $light['on_primary'],
            'success' => $light['success'],
            'on_success' => $fill('success'),
            'danger' => $light['danger'],
            'on_danger' => $fill('danger'),
            'quote' => $light['surface_alt'],
        ];
    }

    /**
     * @param  array<string, string>  $r  one look of the palette
     * @return array<string, string>
     */
    private static function look(array $r, bool $dark): array
    {
        $rgb = fn (string $role): array => PanelPalette::rgb($r[$role]);
        $hex = fn (array $c): string => PanelPalette::hex($c);
        $bg = $rgb('background');
        $card = $rgb('card');
        $alt = $rgb('surface_alt');
        $ink = $rgb('text');
        $p = $rgb('primary');
        // the colour the panel's fills, pills, lines and active texts are drawn with: the brand colour, unless it cannot be told from the page or the card
        // (white on white; a night-blue page whose card is the brand colour). A fill of that colour draws nothing: the active item of the menu was the text
        // colour's lighter grey on no pill and no line, so it looked disabled; the primary button was an outline like "Filters", and Save and Cancel looked
        // alike. Then the text colour carries the brand, the way every figure and label is already drawn, and what is drawn with it is seen
        $seen = min(self::difference($p, $bg), self::difference($p, $card)) >= self::SEEN;
        $brand = $seen ? $p : $ink;
        $onBrand = $seen ? $rgb('on_primary') : self::onFill($r, $brand);
        // the default logo tile (the brand's letter: 32px in the menu bar, 120px on the download page) is the brand fill. In the dark look a colourless pale
        // fill glares on a dark bar (the white identity's was a solid white tile, 17:1 on the card): it is dimmed until it is no brighter than TILE_MAX, and
        // a fill with a colour in it (a yellow, a green) is left as it is
        $tile = $dark && self::chroma($brand) < self::COLOURLESS && PanelPalette::contrast($brand, $card) > self::TILE_MAX
            ? self::dimmed($brand, $card, self::TILE_MAX)
            : $brand;
        // the text colour has no lightness left to move away from its text: under the pointer it moves toward the card instead
        $flat = fn (array $steps, float $share): array => $seen
            ? self::away($p, $onBrand, $steps)
            : PanelPalette::reach(PanelPalette::mix($brand, $card, $share), [$onBrand], 4.5);

        // the sunken surface (a table head, a well) is a step toward the text colour; the secondary text is moved until it reads on it too, and on the
        // track a segmented control, a pill tab or a bar draws (--tint-2: 9% of the text colour over the surface it sits on, darker than any surface: the
        // idle label of a segmented control was 4.38:1 on a pastel page)
        $sunken = PanelPalette::mix($bg, $ink, 0.04);
        $tracks = array_map(fn (array $surface): array => PanelPalette::mix($surface, $ink, 0.09), [$bg, $card, $alt, $sunken]);
        $secondary = PanelPalette::reach($rgb('text_secondary'), [$bg, $card, $alt, $sunken, ...$tracks], 4.5);
        // the muted text (a hint, a counter, the icon of an empty state, a separator) is read, not only seen: the app's inactive-tab grey is 3:1 on the
        // card and less on a tinted page, so it is moved until it reaches 4.5 on every surface it can sit on
        $muted = PanelPalette::reach($rgb('nav_inactive'), [$bg, $card, $alt, $sunken], 4.5);
        // the stronger brand colour (a hover, the end of a gradient): toward the text colour on the light look, toward the page on the dark
        $strong = PanelPalette::mix($brand, $dark ? $bg : $ink, $dark ? 0.35 : 0.25);
        // a tone (or the brand colour) as text: its own colour mixed toward the text colour, then moved until it reads on every surface it can sit
        // on: the page, the card, a raised or a sunken surface, and its own soft tint (a chip, a highlighted row)
        $asText = fn (array $tone, float $share, array $tints): string => $hex(PanelPalette::reach(
            PanelPalette::mix($ink, $tone, $share),
            [$bg, $card, $alt, $sunken, ...$tints],
            4.5
        ));
        $rowEven = PanelPalette::mix($card, $ink, 0.03);
        $soft = fn (array $tone, float $share): array => [PanelPalette::mix($card, $tone, $share), PanelPalette::mix($bg, $tone, $share)];

        // the text on each flat fill (a button, a badge, a header): the page, card or text colour of the look that reads best on it
        $text = fn (string $role): array => self::onFill($r, $rgb($role));
        $fill = fn (string $role): string => $hex($text($role));
        // the danger button reads like the rest of the text on a fill: its colour is moved (darker or lighter) until the text on it reaches 5:1 (a destructive action is read with care)
        $dangerFill = PanelPalette::reach($rgb('danger'), [$text('danger')], 5.0);
        // the ink a shadow, a scrim and a tooltip are made of is a dark the light text (--on-color) reads on: the text colour when that is a dark (a
        // light page), the palette's fixed dark surface when it is not (the dark look, and a six whose page is dark in the light look: night blue).
        // It was the text colour in the whole light look, so a night-blue page, whose text is light, had a light scrim that greyed it out (3.3:1 for
        // its own text) and a tooltip that read light on light (3.2:1)
        $shadowInk = PanelPalette::contrast($rgb('on_dark'), $ink) >= 4.5 ? $ink : $rgb('backdrop_bottom');
        // the scheme the browser draws what the page does not style with (a radio or a checkbox that is not checked, the date picker, the native list of a
        // select, the scrollbar, the autofill): the one the surfaces are, not the one the name of the look says. The light look of a night-blue page has a dark
        // card and a light text, so it is dark: it was told "light", and every native control was a white disc on a dark card
        $scheme = PanelPalette::luminance($ink) > max(PanelPalette::luminance($bg), PanelPalette::luminance($card)) ? 'dark' : 'light';
        // the far end of the gradient a flat fill is painted with (the switch, the active page, a banner, a store button under the pointer): the deeper
        // tone (a step toward the ink) while the text on the fill still reads on it, else moved away from the text as a hover is. It was always the
        // deeper tone, so a dark text on a pale green went toward the ink: 3.5:1 on the default look's switch, 2.9:1 on a pastel one
        $end = fn (array $fill, array $deeper, array $on): array => PanelPalette::contrast($on, $deeper) >= 4.5 ? $deeper : self::away($fill, $on, self::GRADIENT_END);
        $deep = fn (string $role, float $share): array => PanelPalette::mix($rgb($role), $shadowInk, $share);

        // what shows the item the admin is on (the page of the menu, a tab, a selected card or row) is a line, a pill and a text, all of the brand colour. The line is
        // its edge colour: the brand colour itself unless it is too pale to be seen as a line (a pastel green is 1.4:1 on the page), then the same colour 25%
        // darker, 3:1. The pill is the soft tint of the brand colour (12% over the surface, 18% in the dark look) until it is told from the surface it sits on (12%
        // of a pastel green is 1.05:1 on a white bar: no pill at all), the share growing as far as it takes; a brand colour so pale that no tint of it is seen
        // (a mint, a light yellow) has its pill made of its edge colour. The text reads 7:1 on the pill and no worse than the secondary text does there: the brand
        // colour as text is only the least that reads (4.3:1 on a pastel pill), so the active item was the palest text of the menu. A brand colour that already
        // does all of it keeps its tokens as they were
        $edge = $seen ? PanelPalette::rgb($r['primary_edge']) : $brand;
        $nav = $rgb('nav_background');
        $sits = [$nav, $card, $bg];
        $pillIsSeen = function (array $tone, int $share) use ($sits): bool {
            foreach ($sits as $surface) {
                if (PanelPalette::contrast(PanelPalette::mix($surface, $tone, $share / 100), $surface) < self::PILL_SEEN) {
                    return false;
                }
            }

            return true;
        };
        // the least share of a tone that is a pill, from the soft tint's own (12%, 18% in the dark look) up; PILL_MAX when none is
        $pillShare = function (array $tone) use ($dark, $pillIsSeen): int {
            for ($share = $dark ? 18 : 12; $share < self::PILL_MAX; $share++) {
                if ($pillIsSeen($tone, $share)) {
                    return $share;
                }
            }

            return self::PILL_MAX;
        };
        $tone = $brand;
        $share = $pillShare($tone);
        if (! $pillIsSeen($tone, $share)) {
            $tone = $edge;
            $share = $pillShare($tone);
        }
        $pills = array_map(fn (array $surface): array => PanelPalette::mix($surface, $tone, $share / 100), $sits);
        $need = max(self::ACTIVE_TEXT, PanelPalette::contrast($secondary, $pills[0]), PanelPalette::contrast($secondary, $pills[1]));
        $readOn = [...$pills, $bg, $card, $nav];
        $accentText = PanelPalette::rgb($asText($brand, 0.45, [...$soft($brand, $dark ? 0.18 : 0.12), $rowEven]));
        $activeText = PanelPalette::worst($accentText, $readOn) >= $need ? $accentText : PanelPalette::reach($edge, $readOn, $need + 0.1);

        $t = [
            '--app-bg' => $r['background'],
            '--surface' => $r['card'],
            '--surface-raised' => $r['surface_alt'],
            '--surface-sunken' => $hex($sunken),
            '--border' => $r['border'],
            '--border-strong' => $r['border_strong'],

            '--text-primary' => $r['text'],
            '--text-secondary' => $hex($secondary),
            '--text-muted' => $hex($muted),

            '--accent' => $hex($brand),
            '--accent-strong' => $hex($end($brand, $strong, $onBrand)),
            '--accent-contrast' => $hex($onBrand),
            // the brand colour as a line is seen on the page (the strip of the active item, a tab's underline, the focus border of a field, a chart line): itself,
            // or 25% darker when it is too pale to be seen (a yellow on cream), the palette's primary_edge; the text colour when the brand cannot be told from
            // the page at all
            '--accent-edge' => $hex($edge),
            // the pill of the active item is this share of this colour over the surface (--accent-pill, in the token file): the brand colour, 12% (18% in the dark
            // look) unless that is not seen, and its text reads 7:1 on it
            '--accent-pill-tone' => $hex($tone),
            '--accent-pill-share' => $share . '%',
            '--active-text' => $hex($activeText),
            '--scheme' => $scheme,
            // the outline of a flat brand fill (the primary button): the edge colour when the brand colour is too pale to be seen on the page (a yellow on
            // cream), nothing when the fill is its own outline
            '--accent-outline' => $seen && $r['primary_edge'] !== $r['primary'] ? $r['primary_edge'] : 'transparent',

            '--input-bg' => $r['field'],
            '--input-border' => $r['border_strong'],
            '--input-text' => $r['text'],
            '--placeholder' => $hex($secondary),

            '--table-head-bg' => $r['surface_alt'],

            '--success' => $r['success'],
            '--danger' => $r['danger'],
            '--warning' => $r['warning'],
            '--info' => $r['info'],

            '--on-color' => $r['on_dark'],
            // a flat fill with the pointer over it, and pressed: moved away from its text, so the pair never reads worse than at rest
            '--logo-bg' => $hex($tile),
            '--on-logo' => $hex(self::onFill($r, $tile)),
            '--on-btn-accent' => $hex($onBrand),
            '--btn-accent-hover' => $hex($flat(self::HOVER, self::INK_HOVER)),
            '--btn-accent-active' => $hex($flat(self::PRESSED, self::INK_PRESSED)),
            '--btn-danger-bg' => $hex($dangerFill),
            '--on-btn-danger' => $fill('danger'),
            '--btn-danger-hover' => $hex(self::away($dangerFill, $text('danger'), self::HOVER)),
            '--btn-warning-bg' => $r['warning'],
            '--on-btn-warning' => $fill('warning'),
            '--btn-warning-hover' => $hex(self::away($rgb('warning'), $text('warning'), self::HOVER)),
            '--btn-success-bg' => $r['success'],
            '--on-btn-success' => $fill('success'),

            // the text on a tone used as a fill (a badge, a label, an alert, a box header): one per tone, each read against its own tone
            '--on-success' => $fill('success'),
            '--on-danger' => $fill('danger'),
            '--on-warning' => $fill('warning'),
            '--on-info' => $fill('info'),

            // the far end of each tone's gradient: the text of the tone reads from the fill to this end
            '--success-strong' => $hex($end($rgb('success'), $deep('success', 0.28), $text('success'))),
            '--info-strong' => $hex($end($rgb('info'), $deep('info', 0.35), $text('info'))),
            '--danger-strong' => $hex($end($rgb('danger'), $deep('danger', 0.32), $text('danger'))),
            '--warning-strong' => $hex($end($rgb('warning'), $deep('warning', 0.30), $text('warning'))),

            '--sidebar-bg' => $r['nav_background'],
            '--sidebar-text' => $r['text'],
            '--sidebar-text-strong' => $r['text'],
            '--header-bg' => $r['header'],
            '--on-header' => $r['on_header'],

            // the brand colour and the tones as text (a link, a figure, a status word)
            '--accent-text' => $hex($accentText),
            '--success-text' => $asText($rgb('success'), 0.55, $soft($rgb('success'), 0.15)),
            '--danger-text' => $asText($rgb('danger'), 0.55, $soft($rgb('danger'), 0.15)),
            '--warning-text' => $asText($rgb('warning'), 0.55, $soft($rgb('warning'), 0.16)),
            '--info-text' => $asText($rgb('info'), 0.55, $soft($rgb('info'), 0.15)),

            '--secondary-color' => $r['secondary'],
            '--shadow-ink' => $hex($shadowInk),

            // the colour picker's own constants: its black-to-white square and its hue strip show every colour, whatever the palette is (--pick-hue follows the hue the admin
            // is on, set by panel-kit.js)
            '--pick-black' => '#000000',
            '--pick-white' => '#FFFFFF',
            '--pick-hue-0' => '#FF0000', '--pick-hue-1' => '#FFFF00', '--pick-hue-2' => '#00FF00', '--pick-hue-3' => '#00FFFF', '--pick-hue-4' => '#0000FF', '--pick-hue-5' => '#FF00FF', '--pick-hue-6' => '#FF0000',

            '--chart-1' => $hex($edge),
            '--chart-6' => $hex($muted),
        ];

        // the chart hues: five steps of the brand hue round the wheel, each moved until it is seen on the card
        [$h, $s] = PanelPalette::hsl($p);
        $s = max(0.55, min(0.80, $s));
        foreach ([2 => 150, 3 => 210, 4 => 270, 5 => 330] as $n => $turn) {
            $t['--chart-' . $n] = $hex(PanelPalette::reach(PanelPalette::fromHsl($h + $turn, $s, $dark ? 0.62 : 0.42), [$card], 3.0));
        }
        for ($i = 1; $i <= 8; $i++) {
            $t['--av-' . $i] = $r['avatar_initials_' . $i];
        }

        return $t;
    }

    /**
     * A colour made less bright, a step at a time toward the surface it sits on, until its contrast with that surface is no more than $max (it stays the
     * grey, tinted or not, it was: mixing toward the surface does not give a pale tint a colour).
     *
     * @param  array{0: int, 1: int, 2: int}  $c
     * @param  array{0: int, 1: int, 2: int}  $on
     * @return array{0: int, 1: int, 2: int}
     */
    private static function dimmed(array $c, array $on, float $max): array
    {
        for ($step = 1; $step <= 100; $step++) {
            $try = PanelPalette::mix($c, $on, $step / 100);
            if (PanelPalette::contrast($try, $on) <= $max) {
                return $try;
            }
        }

        return $c;
    }

    /**
     * The difference of two colours as an eye sees it (CIE76 in Lab, D65): about 2 is the least it sees, 20 and over is two different colours at a glance.
     *
     * @param  array{0: int, 1: int, 2: int}  $a
     * @param  array{0: int, 1: int, 2: int}  $b
     */
    private static function difference(array $a, array $b): float
    {
        [$l1, $a1, $b1] = self::lab($a);
        [$l2, $a2, $b2] = self::lab($b);

        return sqrt(($l1 - $l2) ** 2 + ($a1 - $a2) ** 2 + ($b1 - $b2) ** 2);
    }

    /**
     * How much colour a colour has (its chroma in Lab): 0 for a grey, about 10 for a near-white with a tint, 35 and over for a pastel, 85 for a yellow.
     *
     * @param  array{0: int, 1: int, 2: int}  $c
     */
    private static function chroma(array $c): float
    {
        [, $a, $b] = self::lab($c);

        return sqrt($a ** 2 + $b ** 2);
    }

    /**
     * @param  array{0: int, 1: int, 2: int}  $c
     * @return array{0: float, 1: float, 2: float} L, a, b (D65)
     */
    private static function lab(array $c): array
    {
        $lin = fn (int $v): float => ($v / 255) <= 0.04045 ? ($v / 255) / 12.92 : ((($v / 255) + 0.055) / 1.055) ** 2.4;
        [$r, $g, $bl] = [$lin($c[0]), $lin($c[1]), $lin($c[2])];
        $x = ($r * 0.4124564 + $g * 0.3575761 + $bl * 0.1804375) / 0.95047;
        $y = $r * 0.2126729 + $g * 0.7151522 + $bl * 0.0721750;
        $z = ($r * 0.0193339 + $g * 0.1191920 + $bl * 0.9503041) / 1.08883;
        $f = fn (float $t): float => $t > 216 / 24389 ? $t ** (1 / 3) : ((24389 / 27) * $t + 16) / 116;

        return [116 * $f($y) - 16, 500 * ($f($x) - $f($y)), 200 * ($f($y) - $f($z))];
    }

    /**
     * A flat fill with the pointer over it (or pressed): its lightness moved away from the text on it, darker under a light text and lighter under a
     * dark one, so the text never reads worse than at rest. A fill already at the end it would move to goes the other way by half the step, held at
     * 4.5:1 with its text.
     *
     * @param  array{0: int, 1: int, 2: int}  $fill
     * @param  array{0: int, 1: int, 2: int}  $text
     * @param  array{0: float, 1: float}  $steps  [darker, lighter]
     * @return array{0: int, 1: int, 2: int}
     */
    private static function away(array $fill, array $text, array $steps): array
    {
        [$h, $s, $l] = PanelPalette::hsl($fill);
        $darker = PanelPalette::luminance($text) > PanelPalette::luminance($fill);
        $step = $darker ? $steps[0] : $steps[1];
        $sign = $darker ? -1 : 1;
        $moved = PanelPalette::fromHsl($h, $s, $l + $sign * $step);

        return $moved !== $fill ? $moved : PanelPalette::reach(PanelPalette::fromHsl($h, $s, $l - $sign * $step / 2), [$text], 4.5);
    }

    /**
     * The palette of a six, worked out once per six (the colour field asks once per field, the stylesheet once per page).
     *
     * @param  array<string, string>  $six
     * @return array{light: array<string, string>, dark: array<string, string>}
     */
    private static function palette(array $six): array
    {
        $key = md5(json_encode($six));
        if (! isset(self::$palettes[$key])) {
            if (count(self::$palettes) > 8) {
                self::$palettes = [];
            }
            self::$palettes[$key] = PanelPalette::compute($six);
        }

        return self::$palettes[$key];
    }

    /**
     * The text colour that reads on a flat fill (a button): the page, card or text colour of the look, whichever reads best, moved to 4.5:1.
     *
     * @param  array<string, string>  $r
     * @param  array{0: int, 1: int, 2: int}  $fill
     * @return array{0: int, 1: int, 2: int}
     */
    private static function onFill(array $r, array $fill): array
    {
        return PanelPalette::onColor([PanelPalette::rgb($r['card']), PanelPalette::rgb($r['text']), PanelPalette::rgb($r['background'])], $fill);
    }
}
