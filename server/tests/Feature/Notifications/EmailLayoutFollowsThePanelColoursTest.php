<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Services\Notifications\EmailLayout;
use App\Support\PanelColors;
use App\Support\PanelPalette;
use App\Support\PanelTheme;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Owner decision 2026-11-03: every colour of the product comes from Settings > App colors, none is typed in the code. The notification e-mail was the one
 * PHP file of the base that typed two (the text #222 and the app's name #777): an app painted green and cream sent a mail in grey-black. It is painted with
 * PanelTheme::mail(), the values the other e-mail of the base already reads (an e-mail cannot read a CSS variable).
 */
final class EmailLayoutFollowsThePanelColoursTest extends TestCase
{
    use DatabaseTransactions;

    private const SIX = ['primary' => '#047857', 'secondary' => '#7C3AED', 'background' => '#F4F1EA', 'card' => '#FFFFFF', 'text' => '#10201A', 'header' => '#E8F3EE'];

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

    private function html(): string
    {
        return strtolower(EmailLayout::html('A header', 'A line of text', 'The App', null, 'en'));
    }

    public function test_the_mail_is_painted_with_the_colours_of_the_app_and_follows_a_new_value(): void
    {
        $this->store(self::SIX);
        $first = PanelTheme::mail();
        $html = $this->html();

        $this->assertStringContainsString('color:' . strtolower($first['text']), $html, 'the text');
        $this->assertStringContainsString('color:' . strtolower($first['muted']), $html, 'the name of the app');
        $this->assertStringContainsString('background:' . strtolower($first['card']), $html, 'the surface the text was worked out against');

        $this->store(['text' => '#1B1230', 'card' => '#FBF7FF', 'background' => '#201A30', 'primary' => '#B91C1C']);
        $second = PanelTheme::mail();
        $again = $this->html();

        $this->assertNotSame($first['text'], $second['text'], 'the control: the six moved the colour of the text');
        $this->assertStringContainsString('color:' . strtolower($second['text']), $again);
        $this->assertStringContainsString('color:' . strtolower($second['muted']), $again);
        $this->assertStringContainsString('background:' . strtolower($second['card']), $again);
        $this->assertStringNotContainsString(strtolower($first['text']), $again, 'nothing of the old colours is left');
    }

    public function test_every_colour_of_the_mail_is_one_the_palette_gave_and_none_is_typed(): void
    {
        $this->store(self::SIX);
        $given = array_map('strtolower', PanelTheme::mail());

        preg_match_all('/#[0-9a-f]{3,8}\b/', $this->html(), $found);
        $this->assertNotEmpty($found[0]);
        foreach (array_unique($found[0]) as $hex) {
            $this->assertContains($hex, $given, $hex . ' is not a colour of the palette');
        }
        $this->assertSame(0, preg_match('/#[0-9a-fA-F]{3,8}\b/', (string) file_get_contents(app_path('Services/Notifications/EmailLayout.php'))), 'no colour typed in the layout');
    }

    public function test_the_text_reads_on_the_surface_it_is_drawn_on(): void
    {
        foreach ([self::SIX, array_merge(self::SIX, ['primary' => '#B91C1C', 'background' => '#101820', 'card' => '#16202B', 'text' => '#EDEDED'])] as $six) {
            $this->store($six);
            $m = PanelTheme::mail();

            $this->assertGreaterThanOrEqual(4.5, PanelPalette::contrast(PanelPalette::rgb($m['text']), PanelPalette::rgb($m['card'])), json_encode($six) . ' text on card');
            $this->assertGreaterThanOrEqual(4.5, PanelPalette::contrast(PanelPalette::rgb($m['muted']), PanelPalette::rgb($m['card'])), json_encode($six) . ' name on card');
        }
    }
}
