<?php

declare(strict_types=1);

namespace Modules\GamesUtd\Tests\Feature\Admin;

use App\Admin\Support\AppAppearanceOptions;
use Illuminate\Support\Facades\App;
use Tests\TestCase;

/**
 * The name of the games' slot in the bottom bar, as the App Appearance settings show it: in the panel's language only.
 */
final class GamesTabNameInTheAppAppearanceTest extends TestCase
{
    private string $locale;

    protected function setUp(): void
    {
        parent::setUp();
        $this->locale = App::getLocale();
    }

    protected function tearDown(): void
    {
        App::setLocale($this->locale);
        parent::tearDown();
    }

    public function test_the_games_tab_is_named_in_arabic_only_in_an_arabic_panel(): void
    {
        App::setLocale('ar');

        $this->assertSame('استكشاف (أو الألعاب)', AppAppearanceOptions::navTabs()[2] ?? null);
    }

    public function test_the_games_tab_keeps_its_english_name_in_an_english_panel(): void
    {
        App::setLocale('en');

        $this->assertSame('Explore (or Games)', AppAppearanceOptions::navTabs()[2] ?? null);
    }
}
