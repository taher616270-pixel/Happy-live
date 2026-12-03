<?php

namespace Tests\Feature\Admin;

use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

/**
 * A payment gateway's logo (x-panel.avatar in the lead of a card, size lg 56px) spilled out of the card icon's 36px square: a circle over a pale
 * green square, glued to the title. The lead that holds an avatar now takes the avatar's own size and the logo sits whole inside it (contain).
 * Also pins that a label and its number are one isolate in both directions ("ID: 2" and "UID: 7483778", never "2 ID:").
 */
class PanelCardLeadLogoStaysInsideItsFrameTest extends TestCase
{
    public function test_the_lead_wraps_the_avatar_directly_so_the_css_can_size_it_to_the_picture(): void
    {
        $html = Blade::render("<x-panel.card title=\"NowPayments\" subtitle=\"Payment Gateway\">\n<x-slot:lead>\n<x-panel.avatar src=\"/logo.png\" name=\"NowPayments\" size=\"lg\" />\n</x-slot:lead>\nbody\n</x-panel.card>");

        $this->assertMatchesRegularExpression('~<span class="pnl-card__icon pnl-card__icon--lead"[^>]*>\s*<span class="pnl-av pnl-av--lg[^"]*"[^>]*><img src="/logo.png"~', $html, $html);
    }

    public function test_the_kit_sizes_the_lead_to_the_avatar_and_fits_the_logo_whole(): void
    {
        $css = (string) file_get_contents(public_path('css/panel-kit.css'));

        $this->assertMatchesRegularExpression('~\.pnl-card__icon--lead:has\(>\.pnl-av\)\{width:auto;height:auto;background:none~', $css);
        $this->assertMatchesRegularExpression('~\.pnl-card__icon--lead>\.pnl-av img\{object-fit:contain\}~', $css);
    }

    /** @dataProvider locales */
    public function test_a_label_and_its_latin_number_are_one_isolate_in_both_directions(string $locale): void
    {
        app()->setLocale($locale);
        $html = Blade::render('<x-panel.user-identity id="2" :extra="[[\'UID\', \'7483778\']]" />');

        $this->assertSame(2, preg_match_all('~<bdi dir="auto">(?:<bdi[^>]*>)?[^<]*(?:UID|ID):(?:</bdi>)? ?<bdi dir="ltr"[^>]*>[0-9]+</bdi></bdi>~u', $html), $html);
    }

    public static function locales(): array
    {
        return ['en' => ['en'], 'ar' => ['ar']];
    }
}
