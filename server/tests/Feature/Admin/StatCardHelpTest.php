<?php

namespace Tests\Feature\Admin;

use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

/** The stat tile carries its definition in a (!) mark with a tooltip, and the Overview's Users cards say what they count, in both languages. */
class StatCardHelpTest extends TestCase
{
    private const TEXTS = [
        'Online now: in the app right now',
        'Active today: opened the app at least once today',
        'Active this week: opened the app every day from the start of the week until today',
        'Active this month: opened the app at least once in every week from the start of the month until today',
    ];

    public function test_a_tile_with_help_shows_the_mark_and_its_text_and_a_tile_without_shows_none(): void
    {
        $with = Blade::render('<x-panel.stat-card label="Visits" value="1" help="What it counts" />');
        $this->assertStringContainsString('data-help', $with);
        $this->assertStringContainsString('data-tip="What it counts"', $with);

        $this->assertStringNotContainsString('pnl-stat__help', Blade::render('<x-panel.stat-card label="Visits" value="1" />'));
    }

    public function test_the_overview_cards_carry_the_four_definitions_in_english_and_arabic(): void
    {
        $view = file_get_contents(resource_path('views/admin/dashboard/sections/users.blade.php'));
        $en = json_decode(file_get_contents(resource_path('lang/en.json')), true);
        $ar = json_decode(file_get_contents(resource_path('lang/ar.json')), true);

        foreach (self::TEXTS as $text) {
            $this->assertStringContainsString("__('$text')", $view);
            $this->assertSame($text, $en[$text] ?? null);
            $this->assertNotSame($text, $ar[$text] ?? $text, "No Arabic text for: $text");
        }
        $this->assertSame('متصل الآن: موجود في التطبيق دلوقتي', $ar[self::TEXTS[0]]);
    }
}
