<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Tests\Feature;

use App\Admin\Support\AppAppearanceOptions;
use App\Admin\Support\PanelSlots;
use Tests\TestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * Rooms, Live and Reels all sit on slot 1 of the bottom bar. The App Appearance page names that slot by the lowest `order` (the rooms' 10),
 * not by whichever feature happened to register first; with the rooms off, the next one names it.
 */
final class PartyTabWinsTheFirstSlotOfTheAppearancePageTest extends TestCase
{
    private const OWNERS = ['audio_room' => 'voice_rooms', 'live' => 'live', 'reels' => 'reel'];

    /** @var array<string,array<string,mixed>> */
    private array $saved = [];

    /** @var array<string,true> the keys this test stood in for (nothing to put back) */
    private array $stoodIn = [];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (self::OWNERS as $key => $owner) {
            // live and reels are other features': when they are not installed (the rooms' own CI) the test stands in for the screen they
            // register, shaped like theirs (a bottom-bar slot 1, a later `order` than the rooms' 10)
            $data = PanelSlots::get('default_screen.option', $key);
            if ($data === null) {
                $data = $this->stand_in($key);
                $this->stoodIn[$key] = true;
            }
            $this->assertNotNull($data, "the {$key} first-screen option is registered");
            $this->saved[$key] = $data;
            PanelSlots::forget('default_screen.option', $key);
        }
    }

    /** @return array<string,mixed>|null */
    private function stand_in(string $key): ?array
    {
        return match ($key) {
            'live' => ['label' => 'Live', 'nav_tab' => 1, 'nav_label' => 'الرئيسية / Home', 'order' => 20, 'enabled' => fn () => true],
            'reels' => ['label' => 'Reels', 'nav_tab' => 1, 'nav_label' => 'الرئيسية / Home', 'order' => 30, 'enabled' => fn () => true],
            default => null,
        };
    }

    protected function tearDown(): void
    {
        foreach (self::OWNERS as $key => $owner) {
            PanelSlots::forget('default_screen.option', $key);
            if (! isset($this->stoodIn[$key])) {
                PanelSlots::register('default_screen.option', $key, $owner, $this->saved[$key]);
            }
        }
        app()->setLocale('en');
        parent::tearDown();
    }

    private function register(string ...$keys): void
    {
        foreach ($keys as $key) {
            PanelSlots::register('default_screen.option', $key, self::OWNERS[$key], $this->saved[$key] + ['enabled' => fn () => true]);
        }
    }

    public function test_the_rooms_name_slot_one_even_when_live_and_reels_registered_first(): void
    {
        $this->register('live', 'reels', 'audio_room');

        app()->setLocale('ar');
        $this->assertSame('حفلة', AppAppearanceOptions::navTabs()[1]);
        app()->setLocale('en');
        $this->assertSame('Party', AppAppearanceOptions::navTabs()[1]);
    }

    #[Group('needs:Live')]
    public function test_live_and_reels_alone_keep_naming_slot_one_home(): void
    {
        $this->register('reels', 'live');

        app()->setLocale('en');
        $this->assertSame('Home', AppAppearanceOptions::navTabs()[1]);
        app()->setLocale('ar');
        $this->assertSame('الرئيسية / Home', AppAppearanceOptions::navTabs()[1]);
    }
}
