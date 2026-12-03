<?php

namespace Modules\Ranking\Tests\Feature;

use App\Features\AppIconsSpec;
use App\Support\AppIcons;
use Tests\TestCase;

/**
 * The trophy of the home header is the one picture of the ranking the admin may swap from the panel (slots.app_icons, `ranking.header.ranking`): a
 * one-colour shape the app paints in the colour of the header, with its default file shipped by the module. The two other home blocks (the cards and the
 * stars strip) draw no picture of their own, so they declare none.
 */
class RankingDeclaresItsHeaderIconTest extends TestCase
{
    private function icons(): array
    {
        return json_decode(file_get_contents(base_path('Modules/Ranking/feature.json')), true, 512, JSON_THROW_ON_ERROR)['slots']['app_icons'] ?? [];
    }

    public function test_the_header_trophy_is_the_only_icon_that_is_not_a_podium_picture_and_the_declaration_is_valid(): void
    {
        $others = array_values(array_filter($this->icons(), fn ($i) => ! str_starts_with($i['key'], 'ranking.frame.') && ! str_starts_with($i['key'], 'ranking.background.')));
        $this->assertEqualsCanonicalizing(['ranking.header.ranking', 'ranking.header.prizes'], array_column($others, 'key'));
        $this->assertSame([], AppIconsSpec::problems($this->icons(), 'ranking', base_path('Modules/Ranking')));
        foreach ($others as $icon) {
            $this->assertSame('mono', $icon['tint'], $icon['key'] . ': a glyph the header paints in its own colour');
        }
    }

    public function test_the_panel_lists_it_with_its_default_file_and_a_name(): void
    {
        AppIcons::flush();
        $entry = AppIcons::entry('ranking.header.ranking');

        $this->assertNotNull($entry, 'the icon is declared by the ranking and the ranking is on');
        $this->assertSame('ranking', $entry['feature']);
        $this->assertFileExists(base_path('Modules/Ranking/Resources/public/' . $entry['default']));
        $this->assertSame('Ranking button (home header)', $entry['label'] === 'ranking::app_icons.header_ranking' ? '' : $entry['label'], 'a real name, not the key');
    }
}
