<?php

namespace Modules\VoiceRooms\Tests\Feature\Rooms;

use App\Support\StripPlaces;
use Tests\TestCase;

/**
 * The rooms list has a strip of banners on top, and the banners feature knows no page: the rooms announce the place from their provider, so it
 * exists exactly while the voice rooms are installed, and it is where the banner of a country manager is shown.
 */
class RoomsListAnnouncesItsBannerStripTest extends TestCase
{
    public function test_the_rooms_list_is_an_announced_banner_place_and_the_country_managers_one(): void
    {
        $this->assertContains('rooms_list', StripPlaces::ids());
        $this->assertSame('rooms_list', StripPlaces::countryPlace());
    }

    public function test_the_place_has_a_name_in_both_languages_not_its_key(): void
    {
        $this->assertNotSame('Rooms list', __('Rooms list', [], 'ar'), 'the Arabic name is a translation');
        $this->assertSame('قائمة الغرف', __('Rooms list', [], 'ar'));
        $this->assertSame('Rooms list', StripPlaces::labels()['rooms_list']);
    }
}
