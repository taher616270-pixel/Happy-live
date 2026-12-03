<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Observers\SettingObserver;
use App\Support\PanelColors;
use Tests\TestCase;

/**
 * SettingObserver::themeKeys() is the list of settings keys the observer treats as the ones the colours answer is built from: it drops their
 * cached slots on every settings save, and it is shared with the version bump. It listed twenty names (card_color, icon_color,
 * button_text_color, text_primary_color, the bottom_nav_* colours, dark_mode_color, light_mode_color, the *_grad ones...) and not one of them is
 * a row: they are fields of the answer, worked out from the six colours. It lists what the answer is built from now: the six colours the panel
 * owns (palette_<role>); the bottom-bar icons are no rows (app_icons, whose writes move the version themselves).
 */
class SettingObserverListsOnlyRowsTest extends TestCase
{
    /** the names the old list held: fields of the colours answer, never rows */
    private const FIELDS_OF_THE_ANSWER = [
        'bottom_nav_bottom_color', 'bottom_nav_active_color', 'bottom_nav_inactive_color', 'card_color', 'icon_color', 'button_text_color',
        'dark_mode_color', 'light_mode_color',
        'text_primary_color', 'text_secondary_color', 'app_primary_color', 'background_color', 'text_header_color',
        'app_primary_color_grad', 'text_header_color_grad', 'button_text_color_grad', 'text_primary_color_grad', 'text_secondary_color_grad',
        'icon_color_grad', 'card_color_grad',
    ];

    /** @return list<string> */
    private function listed(): array
    {
        return (new \ReflectionMethod(SettingObserver::class, 'themeKeys'))->invoke(new SettingObserver());
    }

    public function test_the_list_is_the_six_rows_the_colours_answer_is_built_from(): void
    {
        // the bottom bar's icons are no settings rows any more: they live in app_icons, whose writes move the colours version themselves (AppIcons::publish)
        $six = array_map(fn (string $role): string => PanelColors::key($role), PanelColors::roles());

        $this->assertEqualsCanonicalizing($six, $this->listed(), 'the six rows of the palette and nothing else');
        $this->assertCount(6, $this->listed());
    }

    public function test_no_field_of_the_answer_is_listed_as_if_it_were_a_row(): void
    {
        $this->assertSame([], array_values(array_intersect(self::FIELDS_OF_THE_ANSWER, $this->listed())));
    }
}
