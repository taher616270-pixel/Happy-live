<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Support\PanelPalette;
use App\Support\PanelTheme;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\PanelCssReader as Css;
use Tests\TestCase;

/**
 * Khaled, 2026-11-10 (the login-method tabs, x-panel.tabs variant="pill"): every pill was underlined like a link, and in the dark look the pill the admin is on was a
 * chip 1.12:1 from its strip (the card colour on a strip of the text colour at 9%), told apart by its weight alone. The pill that is chosen is now the brand pill, a 1px line
 * of the brand edge and the active text, for any six, in both looks; the ones that are not read as text on the strip; and no tab is underlined.
 * Measured the way PanelActiveItemIsSeenForAnySixTest measures the item the admin is on: the rules as written, the real tokens of the six.
 */
class PanelPillTabsAreSeenForAnySixTest extends TestCase
{
    private const SHEET = 'public/css/panel-kit.css';

    /** WCAG 1.4.11: the line that shows the chosen pill is 3:1 on what it is drawn on */
    private const LINE = 3.0;

    /** the text of the chosen pill on its chip (AA: it is the text colour of the page on a tint of the brand colour) */
    private const TEXT = 4.5;

    /** a pill that is not chosen: text on the strip (AA) */
    private const QUIET = 4.5;

    /** the chip is a visibly different shade from its strip as well; the line is what tells it (3:1), so this only says "not the same colour" (a pale brand tints a grey strip by 7-12%) */
    private const CHIP = 1.05;

    /** the strip sits on the card or on the page */
    private const SITS = ['--surface', '--app-bg'];

    /** @return array<string, array{0: array<string, string>}> */
    public static function everySix(): array
    {
        return PanelActiveItemIsSeenForAnySixTest::everySix();
    }

    private function ratio(string $a, string $b): float
    {
        return PanelPalette::contrast(PanelPalette::rgb($a), PanelPalette::rgb($b));
    }

    private function paint(array $rule, string $property, array $t, array $derived, string $over, string $label): string
    {
        $this->assertArrayHasKey($property, $rule, "$label: the rule declares $property");
        $colour = Css::paint($rule[$property], $t, $derived, $over);
        $this->assertNotNull($colour, "$label: $property ({$rule[$property]}) is a colour the tokens give");

        return $colour;
    }

    #[DataProvider('everySix')]
    public function test_the_chosen_pill_is_a_chip_a_line_and_a_text_that_are_seen_on_its_strip(array $six): void
    {
        $strip = Css::declarations(self::SHEET, '.pnl-tabs--pill');
        $chosen = Css::declarations(self::SHEET, '.pnl-tabs--pill .pnl-tab.is-active');

        foreach (PanelTheme::tokens($six) as $look => $t) {
            $derived = Css::derived($look);
            foreach (self::SITS as $sits) {
                $label = "$look pill tabs on $sits";
                $bar = $this->paint($strip, 'background', $t, $derived, $t[$sits], $label);
                $chip = $this->paint($chosen, 'background', $t, $derived, $bar, $label);
                $line = $this->paint($chosen, 'border-color', $t, $derived, $bar, $label);
                $ink = $this->paint($chosen, 'color', $t, $derived, $chip, $label);

                $this->assertGreaterThanOrEqual(self::LINE, $this->ratio($line, $bar), "$label: the line ($line) of the chosen pill on its strip ($bar)");
                $this->assertGreaterThanOrEqual(self::TEXT, $this->ratio($ink, $chip), "$label: the text ($ink) on the chosen chip ($chip)");
                $this->assertGreaterThanOrEqual(self::CHIP, $this->ratio($chip, $bar), "$label: the chip ($chip) from its strip ($bar)");
            }
        }
    }

    #[DataProvider('everySix')]
    public function test_a_pill_that_is_not_chosen_reads_on_the_strip(array $six): void
    {
        $strip = Css::declarations(self::SHEET, '.pnl-tabs--pill');
        $tab = Css::declarations(self::SHEET, '.pnl-tab');

        foreach (PanelTheme::tokens($six) as $look => $t) {
            $derived = Css::derived($look);
            foreach (self::SITS as $sits) {
                $bar = $this->paint($strip, 'background', $t, $derived, $t[$sits], "$look pill tabs on $sits");
                $ink = $this->paint($tab, 'color', $t, $derived, $bar, "$look a quiet pill on $sits");

                $this->assertGreaterThanOrEqual(self::QUIET, $this->ratio($ink, $bar), "$look: the text ($ink) of a pill that is not chosen on its strip ($bar) over $sits");
            }
        }
    }

    public function test_no_tab_is_underlined_like_a_link_and_a_pill_keeps_room_for_its_line(): void
    {
        $css = (string) file_get_contents(dirname(__DIR__, 3) . '/' . self::SHEET);

        $this->assertMatchesRegularExpression('/\.pnl-tab,\.pnl-tab:hover,\.pnl-tab:focus\{text-decoration:none\}/', $css, 'a tab is an anchor in a link strip: no underline at rest, on hover or on focus');
        $this->assertStringContainsString('.pnl-tabs a.pnl-tab,.pnl-tabs a.pnl-tab:hover,.pnl-tabs a.pnl-tab:focus,.pnl-tabs a.pnl-tab:active,.pnl-tabs a.pnl-tab:visited{text-decoration:none}', $css, 'stronger than a rule for a plain link in a page (the engine a:hover, .box a): (0,2,1) at rest, (0,3,1) in a state');
        $pill = Css::declarations(self::SHEET, '.pnl-tabs--pill .pnl-tab');
        $this->assertSame('1px solid transparent', $pill['border'] ?? null, 'every pill has the 1px border the chosen one colours, so choosing one does not move the others');
    }
}
