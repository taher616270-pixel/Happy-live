<?php

namespace App\Support;

/**
 * The app's whole palette, computed from the six colours the panel owns. This is the ONLY place a colour is derived: every role
 * the app paints with (58 of them, in the light look and in the dark look) comes out of compute().
 *
 * The six (light look): primary, secondary, background (page), card, text, header (top bar). The dark look is computed from the
 * same six (same identity, dark surfaces); the admin has no control over it. The identity is the hue of the page, or of the brand
 * colour when the page has none; an identity with no hue at all (a white, grey or black brand on a plain page) gets neutral greys.
 *
 * A colour with no colour in it (white, any grey, black: the three channels are equal) has no hue: hsl() answers 0 for it, and 0 is red.
 * Nothing is painted from that 0. The third brand colour of a primary like that is the primary itself, the backdrop of a second colour
 * like that is grey, and the avatar hues turn from the other brand colour (from HUES['avatar'] when neither has a hue).
 *
 * A colour within NEAR_GREY of a grey has no colour in it either: it is read as that grey (snapToGrey) before anything is derived from it,
 * so white with one channel a step off gets exactly what white gets, and so does black, and so does a grey.
 *
 * Nothing here is a colour value. The ONLY fixed thing is a hue for the four meanings that must stay readable as what they are
 * (HUES: danger red, success green, warning orange, gold, the read tick's sky blue, the offline strip's crimson, and the start of the
 * avatars when no brand colour gives one); saturation and lightness of those come from the six and from contrast. A hue is an angle,
 * not a colour, and it is documented once, here.
 *
 * Contrast is a guarantee of the calculation, for any six values an admin can type: text 4.5:1 on every surface, icons, the strong
 * border, the bottom bar and the status fills 3:1 on the card. A value that does not reach it is moved (lightness only) toward the
 * side that does; when one text colour cannot serve both the page and the card (a dark page under a white card) the card is pulled
 * toward the page. Gold, amber and orange (coin, VIP, wealth artwork) are not held to 3:1 on the card: their meaning is carried by the
 * shape and the hue, and darkening them to 3:1 would make them brown.
 *
 * on_dark, the ink on the two fixed dark surfaces (the backdrop, the website's footer and store buttons), is the card colour made near
 * white, not the card moved to 4.5:1 (a dark card gave a mid blue that looked disabled): it reads 7:1 on both surfaces for any six.
 *
 * A brand colour too pale to be seen on the page (under 3:1: a yellow on cream) keeps its fill; primary_edge is the same colour 25%
 * darker (and at least 3:1) for the outline of a chip, the switch, the mic button and the checkbox. When the brand colour is close to
 * the danger red, the danger red is moved in lightness until the two tell apart (1.5:1).
 */
final class PanelPalette
{
    public const INPUTS = ['primary', 'secondary', 'background', 'card', 'text', 'header'];

    /**
     * The hue (degrees) of the meanings that keep a fixed identity. 'avatar' is not a meaning: it is where the eight avatar colours turn
     * from when neither brand colour has a hue to turn from.
     */
    private const HUES = [
        'danger' => 0, 'signal' => 2, 'success' => 100, 'warning' => 30, 'gold' => 45, 'gold_deep' => 40,
        'amber' => 48, 'amber_deep' => 38, 'orange' => 27, 'orange_deep' => 22, 'tick' => 205, 'strip' => 340,
        'avatar' => 205,
    ];

    /** The four avatar hues around the second brand colour sit this far from the four around the first: half the step between the four around a colour. */
    private const AVATAR_STAGGER = 45;

    /**
     * How far from a grey a colour may be (its highest channel minus its lowest, out of 255) and still be that grey. Measured over every colour
     * that close (CIELAB, D65, against the grey of the same lightness), the colour furthest from its grey is 0.9 away at a spread of 1, 1.8 at 2
     * and 2.7 at 3, and 2.3 is one just-noticeable difference: 2 is the widest spread at which no colour can be told from its grey, even side by
     * side. hsl() has nothing true to say about such a colour either: the 8-bit grid leaves it 12 hues, and at the ends of the lightness range it
     * answers a saturation of 100%, so white with one channel at 254 was a fully saturated yellow (the active tab came out olive, the dark page
     * brown) and black with one channel at 1 a vivid blue once the dark look lifted it. The palest tint of any identity (the default page) is 6.
     */
    private const NEAR_GREY = 2;

    /** Alpha (AA of #AARRGGBB) of the two transparent layers. */
    private const SCRIM_ALPHA = '66';
    private const GLASS_ALPHA = '59';

    private const TEXT = 4.5;
    private const GRAPHIC = 3.0;
    /** the active tab icon: above the 3:1 line with room to spare */
    private const NAV_ACTIVE = 3.3;
    /** the least contrast between the brand colour and the danger red when their hues are close */
    private const DANGER_APART = 1.5;
    /** the ink on the fixed dark surfaces: never darker than this lightness, never more coloured than this saturation (7:1 on them for any hue) */
    private const INK_LIGHTNESS = 0.95;
    private const INK_TINT = 0.45;
    /** the brand colours in the dark look: lifted until they stand out on the dark card, not merely pass */
    private const BRAND_ON_DARK = 5.5;

    /** @var list<string> every role the app knows, in the order the API answers them */
    public const ROLES = [
        'background', 'background_alt', 'background_end', 'card', 'surface_alt', 'field', 'border', 'border_strong',
        'text', 'text_secondary', 'icon', 'on_primary', 'on_dark',
        'primary', 'secondary', 'tertiary',
        'header', 'header_band', 'on_header', 'nav_background', 'nav_active', 'nav_inactive',
        'danger', 'danger_ink', 'success', 'success_ink', 'warning', 'info', 'message_read_tick', 'alert_strip',
        'checkbox', 'checkbox_check', 'gold', 'gold_deep', 'signal', 'amber', 'amber_deep', 'orange', 'orange_deep',
        'scrim', 'cover_glass',
        'glow_1', 'glow_2', 'glow_3', 'backdrop_top', 'backdrop_bottom',
        'avatar_placeholder', 'avatar_initials_1', 'avatar_initials_2', 'avatar_initials_3', 'avatar_initials_4',
        'avatar_initials_5', 'avatar_initials_6', 'avatar_initials_7', 'avatar_initials_8',
        'shimmer_base', 'shimmer_highlight',
        'primary_edge',
    ];

    /**
     * @param  array<string, string>  $six  the six colours, each #RRGGBB
     * @return array{light: array<string, string>, dark: array<string, string>}
     */
    public static function compute(array $six): array
    {
        $p = self::snapToGrey(self::rgb($six['primary']));
        $s = self::snapToGrey(self::rgb($six['secondary']));
        $bg = self::snapToGrey(self::rgb($six['background']));
        $card = self::snapToGrey(self::rgb($six['card']));
        $text = self::snapToGrey(self::rgb($six['text']));
        $header = self::snapToGrey(self::rgb($six['header']));

        // the light surfaces and the text on them: the text is moved until it reads on all of them, and if one text colour cannot
        // serve both the page and the card the card comes toward the page
        for ($i = 0; ; $i++) {
            $alt = self::mix($bg, $s, 0.04);
            $surfaces = [$bg, $card, $alt];
            $ink = self::reach($text, $surfaces, self::TEXT);
            if (self::worst($ink, $surfaces) >= self::TEXT) {
                break;
            }
            if ($i >= 6) {
                $card = $bg;
                $alt = $bg;
                $surfaces = [$bg];
                $ink = self::reach($text, $surfaces, self::TEXT);
                break;
            }
            $card = self::mix($card, $bg, 0.5);
        }
        $light = self::lightLook($p, $s, $bg, $card, $alt, $ink, $header);

        // the dark look: the identity (a hue) of the page, dark surfaces, the brand colours lifted until they read
        $pageHasHue = self::hsl($bg)[1] >= 0.12;
        $hue = $pageHasHue ? self::hsl($bg)[0] : self::hsl($p)[0];
        // a brand colour with no colour in it (white, grey, black) has no hue to give: hsl() answers 0 for it and 0 is red, so the dark
        // surfaces came out brown. When the page has none either, the dark look has none: neutral greys.
        $tinted = $pageHasHue || ! self::isNeutral($p);
        // a warm page (cream, sand, rose) gives a dark look of the same hue held to 20% saturation: more than that is mud
        $warm = self::isWarm($bg);
        $sat = ! $tinted ? 0.0 : ($warm ? min(0.20, self::hsl($bg)[1]) : min(0.5, max(0.25, self::hsl($bg)[1])));
        $tone = fn (float $l): array => self::fromHsl($hue, $sat, $l);
        $dark = self::darkLook($p, $s, $tone, $light, $warm, $tinted);

        return ['light' => self::hexAll($light), 'dark' => self::hexAll($dark)];
    }

    /** @return array<string, array{0: int, 1: int, 2: int}|string> */
    private static function lightLook(array $p, array $s, array $bg, array $card, array $alt, array $ink, array $header): array
    {
        $surfaces = [$bg, $card, $alt];
        $r = [
            'background' => $bg, 'background_alt' => $bg, 'background_end' => $bg,
            'card' => $card, 'surface_alt' => $alt, 'field' => $card,
            'border' => self::mix($card, $ink, 0.15),
            'text' => $ink,
            'icon' => $ink,
            'primary' => $p, 'secondary' => $s,
            'header' => $header, 'header_band' => $header,
            'nav_background' => $card,
        ];
        $r['border_strong'] = self::reach(self::mix($ink, $card, 0.5), $surfaces, self::GRAPHIC);
        $r['text_secondary'] = self::reach(self::mix($ink, $card, 0.3), $surfaces, self::TEXT);
        $r['on_primary'] = self::onColor([$card, $ink, $bg], $p);
        $r['tertiary'] = self::tertiary($p);
        $r['on_header'] = self::onColor([$ink, $card, $bg], $header);
        $r['nav_active'] = self::reach($p, [$card], self::NAV_ACTIVE);
        $r['nav_inactive'] = self::reach(self::mix($ink, $card, 0.55), [$card], self::GRAPHIC);
        $r['info'] = self::reach($s, [$card], self::TEXT);
        $r['primary_edge'] = self::edge($p, [$bg, $card]);

        return self::shared($r, $p, $s, $card, $ink, 'light', $surfaces);
    }

    /**
     * @param  callable(float): array{0: int, 1: int, 2: int}  $tone  a dark surface of the identity at a given lightness
     * @param  array<string, mixed>  $light
     */
    private static function darkLook(array $p, array $s, callable $tone, array $light, bool $warm, bool $tinted): array
    {
        $bg = $tone(0.085);
        $card = $tone(0.125);
        $alt = $tone(0.165);
        $surfaces = [$bg, $card, $alt];
        $ink = self::fromHsl(self::hsl($bg)[0], $tinted ? 0.45 : 0.0, 0.93);
        $pd = self::reach($p, [$card], self::BRAND_ON_DARK);
        $sd = self::reach($s, [$card], self::BRAND_ON_DARK);
        $nav = $tone(0.105);
        $r = [
            'background' => $bg, 'background_alt' => $nav, 'background_end' => $warm ? $tone(0.12) : self::mix($bg, $sd, 0.16),
            'card' => $card, 'surface_alt' => $alt, 'field' => $alt,
            'border' => $tone(0.22),
            'text' => $ink, 'icon' => $ink,
            'primary' => $pd, 'secondary' => $sd,
            'header' => $bg, 'header_band' => $bg,
            'nav_background' => $nav,
        ];
        $r['border_strong'] = self::reach(self::mix($ink, $card, 0.5), $surfaces, self::GRAPHIC);
        $r['text_secondary'] = self::reach(self::mix($ink, $card, 0.3), $surfaces, self::TEXT);
        $r['on_primary'] = self::onColor([$card, $ink, $bg], $pd);
        $r['tertiary'] = self::tertiary($pd);
        $r['on_header'] = $ink; // the dark top bar is the dark page itself: the band and the bar are one colour
        $r['nav_active'] = self::reach($pd, [$nav], self::NAV_ACTIVE);
        $r['nav_inactive'] = self::reach(self::mix($ink, $nav, 0.55), [$nav], self::GRAPHIC);
        $r['info'] = self::reach($sd, [$card], self::TEXT);
        $r['primary_edge'] = self::edge($pd, [$bg, $card]);

        return self::shared($r, $pd, $sd, $card, $ink, 'dark', $surfaces, $light);
    }

    /**
     * The roles that are computed the same way in both looks, from what the look has already settled.
     *
     * @param  array<string, mixed>  $r
     * @param  list<array{0: int, 1: int, 2: int}>  $surfaces
     * @param  array<string, mixed>|null  $light  the finished light look (the dark one reuses its fixed-surface roles)
     */
    private static function shared(array $r, array $p, array $s, array $card, array $ink, string $mode, array $surfaces, ?array $light = null): array
    {
        // the fixed dark surface the welcome screen and the backdrop paint, and the text on it. A second colour with no colour in it (white,
        // grey, black) has no hue to paint it with: hsl() answers 0 for it and 0 is red, a maroon backdrop. The backdrop is grey then.
        $sHue = self::hsl($s)[0];
        $backdropTint = self::isNeutral($s) ? 0.0 : 0.5;
        $top = $light['backdrop_top'] ?? self::fromHsl($sHue, $backdropTint, 0.20);
        $bottom = $light['backdrop_bottom'] ?? self::fromHsl($sHue, $backdropTint, 0.12);
        $onDark = $light['on_dark'] ?? self::inkOnDark($card);
        // the avatars are judged against the ink they are lettered in AND against the card lifted to 4.5:1 on these two surfaces, the ink
        // they were judged against before it became near white: a background that read with that ink keeps its colour
        $legible = self::reach($light['card'] ?? $card, [$top, $bottom], self::TEXT);

        // one saturation for everything that has a fixed meaning: as vivid as the brand colours are
        $vivid = max(0.0, min(1.0, ((self::hsl($p)[1] + self::hsl($s)[1]) / 2 - 0.4) / 0.5));
        $sat = 0.60 + 0.25 * $vivid;
        $bright = min(1.0, $sat + 0.10);
        $fillStart = $mode === 'light' ? 0.42 : 0.55;
        $fill = fn (string $key): array => self::reach(self::fromHsl(self::HUES[$key], $sat, $fillStart), [$card], self::GRAPHIC);
        $inkOf = fn (array $c): array => self::reach($c, $surfaces, self::TEXT);

        $r['danger'] = self::apart($fill('danger'), $p, $card);
        $r['danger_ink'] = $inkOf($r['danger']);
        $r['success'] = $fill('success');
        $r['success_ink'] = $inkOf($r['success']);
        $r['warning'] = $fill('warning');
        $r['signal'] = self::fromHsl(self::HUES['signal'], $bright, 0.63);
        $r['alert_strip'] = self::reach(self::fromHsl(self::HUES['strip'], $bright, 0.33), [$card], self::GRAPHIC);

        // the read tick sits on the sender's bubble (the primary colour): the secondary colour when it shows there, else the sky hue
        // the sky hue keeps its blue: it moves away from the bubble (lighter on a dark bubble, darker on a light one), never across it
        $away = self::luminance($p) > 0.18 ? -1 : 1;
        $tick = self::contrast($s, $p) >= self::GRAPHIC ? $s : self::reach(self::fromHsl(self::HUES['tick'], $bright, 0.55), [$p], self::GRAPHIC, $away);
        $r['message_read_tick'] = $tick;

        $r['checkbox'] = $p;
        $r['checkbox_check'] = $r['on_primary'];

        // coin, VIP and wealth artwork: a fixed hue each, vivid by the brand, not held to 3:1 on the card (see the class comment)
        $gs = min(1.0, $sat + 0.15);
        $r['gold'] = self::fromHsl(self::HUES['gold'], $gs, 0.65);
        $r['gold_deep'] = self::fromHsl(self::HUES['gold_deep'], $gs - 0.08, 0.49);
        $r['amber'] = self::fromHsl(self::HUES['amber'], $gs - 0.04, 0.77);
        $r['amber_deep'] = self::fromHsl(self::HUES['amber_deep'], $gs - 0.06, 0.50);
        $r['orange'] = self::fromHsl(self::HUES['orange'], $gs - 0.03, 0.60);
        $r['orange_deep'] = self::fromHsl(self::HUES['orange_deep'], $gs - 0.04, 0.53);

        $r['scrim'] = ['alpha' => self::SCRIM_ALPHA, 'rgb' => $bottom];
        $r['cover_glass'] = ['alpha' => self::GLASS_ALPHA, 'rgb' => $bottom];

        $r['on_dark'] = $onDark;
        $r['glow_1'] = $light['primary'] ?? $p;
        $r['glow_2'] = $light['secondary'] ?? $s;
        $r['glow_3'] = $light['tertiary'] ?? $r['tertiary'];
        $r['backdrop_top'] = $top;
        $r['backdrop_bottom'] = $bottom;

        $r['avatar_placeholder'] = self::mix($card, $ink, 0.28);
        // eight hues around the two brand colours (four around each), dark enough for the light letters on them. A brand colour with no colour
        // in it has no hue to turn from (hsl() answered 0 for it, and with two such colours the eight came out as four pairs): its four sit
        // half a step from the other colour's, and when neither has a hue they turn from HUES['avatar']
        $first = ! self::isNeutral($p);
        $second = ! self::isNeutral($s);
        $oddBase = $first ? self::hsl($p)[0] : ($second ? $sHue + self::AVATAR_STAGGER : self::HUES['avatar']);
        $evenBase = $second ? $sHue : $oddBase + self::AVATAR_STAGGER;
        $avatarSat = max(0.45, min(0.75, (self::hsl($p)[1] + self::hsl($s)[1]) / 2));
        for ($i = 1; $i <= 8; $i++) {
            $base = $i % 2 === 1 ? $oddBase : $evenBase;
            $hue = self::avoidReds(fmod($base + 90 * intdiv($i - 1, 2), 360.0));
            $r['avatar_initials_' . $i] = self::reach(self::fromHsl($hue, $avatarSat, 0.36), [$onDark, $legible], self::TEXT);
        }
        $r['shimmer_base'] = self::mix($card, $ink, $mode === 'light' ? 0.12 : 0.14);
        $r['shimmer_highlight'] = self::mix($card, $ink, $mode === 'light' ? 0.04 : 0.24);

        return $r;
    }

    /**
     * The ink on the fixed dark surfaces (the welcome screen, the backdrop, the website's footer and store buttons): the card colour made
     * near white. The card moved only to 4.5:1 was not enough: a dark card (a night-blue identity) gave a mid blue that reads as disabled.
     * The hue of the card stays, with at most a tint of its saturation, so a white card gives white.
     */
    private static function inkOnDark(array $card): array
    {
        [$h, $s, $l] = self::hsl($card);

        return self::fromHsl($h, min($s, self::INK_TINT), max($l, self::INK_LIGHTNESS));
    }

    /**
     * The colour as the palette reads it: the grey of the same lightness when it is within NEAR_GREY of one, else itself. Only the six the admin
     * types go through here; everything else is derived from them. A half goes to the nearer end of the range, so white a step off is white and
     * black a step off is black.
     *
     * @param  array{0: int, 1: int, 2: int}  $c
     * @return array{0: int, 1: int, 2: int}
     */
    private static function snapToGrey(array $c): array
    {
        $max = max($c);
        $min = min($c);
        if ($max - $min > self::NEAR_GREY) {
            return $c;
        }
        $sum = $max + $min;
        $grey = intdiv($sum + ($sum >= 255 ? 1 : 0), 2);

        return [$grey, $grey, $grey];
    }

    /** A colour with no colour in it (white, any grey, black): the three channels are equal, and the hue hsl() reports for it means nothing. */
    private static function isNeutral(array $c): bool
    {
        return $c[0] === $c[1] && $c[1] === $c[2];
    }

    /** A warm page: reds, oranges and yellows, up to the greens' edge, with enough colour in it to be a hue. */
    private static function isWarm(array $c): bool
    {
        [$h, $s] = self::hsl($c);

        return $s >= 0.08 && ($h <= 75 || $h >= 330);
    }

    /**
     * The brand colour with its saturation raised (never greyer): the third brand colour is the brand, not a neutral between two. A brand
     * colour with no colour in it has none to raise: hsl() answers a hue of 0 for it, and raising the saturation of a grey at 0 made it red.
     */
    private static function tertiary(array $p): array
    {
        if (self::isNeutral($p)) {
            return $p;
        }

        [$h, $s, $l] = self::hsl($p);

        return self::fromHsl($h, min(1.0, max($s, 0.5) + 0.15), $l);
    }

    /**
     * What a flat brand colour is outlined with when it is too pale to be seen on the page (under 3:1): the colour 25% darker, and
     * at least 3:1. A colour that is already seen is its own outline.
     *
     * @param  list<array{0: int, 1: int, 2: int}>  $pages
     */
    private static function edge(array $p, array $pages): array
    {
        if (self::worst($p, $pages) >= self::GRAPHIC) {
            return $p;
        }
        [$h, $s, $l] = self::hsl($p);

        $darker = self::reach(self::fromHsl($h, $s, $l * 0.75), $pages, self::GRAPHIC, -1);

        // a page darker than the colour (a dark page under a pale brand) has no darker answer: the other way is allowed
        return self::worst($darker, $pages) >= self::GRAPHIC ? $darker : self::reach($darker, $pages, self::GRAPHIC);
    }

    /**
     * The danger red, told apart from the brand colour when the brand is itself near red (a hue within 25 degrees of it): moved in
     * lightness, the shortest way, to 1.5:1 against the brand colour while it keeps 3:1 on the card.
     */
    private static function apart(array $danger, array $p, array $card): array
    {
        [$ph, $ps] = self::hsl($p);
        $near = $ps >= 0.25 && min($ph, 360 - $ph) <= 25;
        if (! $near || self::contrast($danger, $p) >= self::DANGER_APART) {
            return $danger;
        }
        [$h, $s, $l] = self::hsl($danger);
        for ($step = 1; $step <= 400; $step++) {
            foreach ([$l - $step / 400, $l + $step / 400] as $try) {
                if ($try < 0 || $try > 1) {
                    continue;
                }
                $candidate = self::fromHsl($h, $s, $try);
                if (self::contrast($candidate, $p) >= self::DANGER_APART && self::contrast($candidate, $card) >= self::GRAPHIC) {
                    return $candidate;
                }
            }
        }

        return $danger;
    }

    /**
     * An avatar hue is not a red, a mustard or an olive: from 45 degrees before the danger red (315) to the end of the olive (90)
     * is moved out, to the nearer edge (a little inside the allowed side, so the 8-bit rounding of the colour cannot drag it back).
     */
    private static function avoidReds(float $hue): float
    {
        $hue = fmod($hue, 360.0);
        if ($hue > 90 && $hue < 315) {
            return $hue;
        }
        $h = $hue >= 315 ? $hue - 360 : $hue;

        return $h < 22.5 ? 312.0 : 93.0;
    }

    /** @param  array<string, mixed>  $look */
    private static function hexAll(array $look): array
    {
        $out = [];
        foreach (self::ROLES as $role) {
            $v = $look[$role];
            $out[$role] = isset($v['alpha']) ? '#' . $v['alpha'] . ltrim(self::hex($v['rgb']), '#') : self::hex($v);
        }

        return $out;
    }

    /** The one of the candidates that reads best on the background, moved until it reaches the text ratio. */
    public static function onColor(array $candidates, array $on): array
    {
        $best = $candidates[0];
        foreach ($candidates as $c) {
            if (self::contrast($c, $on) > self::contrast($best, $on)) {
                $best = $c;
            }
        }

        return self::reach($best, [$on], self::TEXT);
    }

    /**
     * The colour moved (lightness only, same hue and saturation) the shortest way to a ratio against every background; when no
     * lightness reaches it on all of them, the lightness that comes closest. $only = -1 or 1 allows one direction (darker or lighter) only.
     *
     * @param  list<array{0: int, 1: int, 2: int}>  $backgrounds
     */
    public static function reach(array $color, array $backgrounds, float $min, int $only = 0): array
    {
        if (self::worst($color, $backgrounds) >= $min) {
            return $color;
        }
        [$h, $s, $l] = self::hsl($color);
        $best = $color;
        $bestScore = self::worst($color, $backgrounds);
        // a coarse walk first (the usual answer is a few steps away); when it finds nothing the walk is repeated at a step fine
        // enough that no band of lightness narrower than one 8-bit colour step can hide between two tries
        foreach ([200, 4000] as $steps) {
            for ($step = 1; $step <= $steps; $step++) {
                foreach ([$l - $step / $steps, $l + $step / $steps] as $i => $try) {
                    if ($try < 0 || $try > 1 || ($only === -1 && $i === 1) || ($only === 1 && $i === 0)) {
                        continue;
                    }
                    $candidate = self::fromHsl($h, $s, $try);
                    $score = self::worst($candidate, $backgrounds);
                    if ($score >= $min) {
                        return $candidate;
                    }
                    if ($score > $bestScore) {
                        $best = $candidate;
                        $bestScore = $score;
                    }
                }
            }
        }

        return $best;
    }

    /** @param  list<array{0: int, 1: int, 2: int}>  $backgrounds */
    public static function worst(array $color, array $backgrounds): float
    {
        $w = INF;
        foreach ($backgrounds as $b) {
            $w = min($w, self::contrast($color, $b));
        }

        return $w;
    }

    /** WCAG contrast ratio of two colours. */
    public static function contrast(array $a, array $b): float
    {
        $la = self::luminance($a);
        $lb = self::luminance($b);

        return (max($la, $lb) + 0.05) / (min($la, $lb) + 0.05);
    }

    public static function luminance(array $c): float
    {
        $lin = fn (int $v): float => ($v /= 255) <= 0.04045 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;

        return 0.2126 * $lin($c[0]) + 0.7152 * $lin($c[1]) + 0.0722 * $lin($c[2]);
    }

    /** @return array{0: int, 1: int, 2: int} */
    public static function rgb(string $hex): array
    {
        $hex = ltrim($hex, '#');

        return [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
    }

    public static function hex(array $c): string
    {
        return sprintf('#%02X%02X%02X', $c[0], $c[1], $c[2]);
    }

    /** @return array{0: int, 1: int, 2: int} */
    public static function mix(array $a, array $b, float $t): array
    {
        return [(int) round($a[0] + ($b[0] - $a[0]) * $t), (int) round($a[1] + ($b[1] - $a[1]) * $t), (int) round($a[2] + ($b[2] - $a[2]) * $t)];
    }

    /** @return array{0: float, 1: float, 2: float} hue 0-360, saturation 0-1, lightness 0-1 */
    public static function hsl(array $c): array
    {
        [$r, $g, $b] = [$c[0] / 255, $c[1] / 255, $c[2] / 255];
        $max = max($r, $g, $b);
        $min = min($r, $g, $b);
        $l = ($max + $min) / 2;
        $d = $max - $min;
        if ($d == 0) {
            return [0.0, 0.0, $l];
        }
        $s = $d / (1 - abs(2 * $l - 1));
        $h = match ($max) {
            $r => fmod(($g - $b) / $d + 6, 6),
            $g => ($b - $r) / $d + 2,
            default => ($r - $g) / $d + 4,
        };

        return [$h * 60, $s, $l];
    }

    /** @return array{0: int, 1: int, 2: int} */
    public static function fromHsl(float $h, float $s, float $l): array
    {
        $h = fmod(fmod($h, 360) + 360, 360);
        $s = max(0.0, min(1.0, $s));
        $l = max(0.0, min(1.0, $l));
        $c = (1 - abs(2 * $l - 1)) * $s;
        $x = $c * (1 - abs(fmod($h / 60, 2) - 1));
        $m = $l - $c / 2;
        [$r, $g, $b] = match (true) {
            $h < 60 => [$c, $x, 0],
            $h < 120 => [$x, $c, 0],
            $h < 180 => [0, $c, $x],
            $h < 240 => [0, $x, $c],
            $h < 300 => [$x, 0, $c],
            default => [$c, 0, $x],
        };

        return [(int) round(($r + $m) * 255), (int) round(($g + $m) * 255), (int) round(($b + $m) * 255)];
    }
}
