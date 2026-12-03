<?php

namespace Modules\VoiceRooms\Tests\Feature\I18n;

use Tests\TestCase;

/**
 * The app texts of the rooms' Me tab: the key is the English text itself, and its Arabic must keep the {count} / {name} placeholders as they are.
 */
class MeTabAppTextsHaveArabicTest extends TestCase
{
    private const KEYS = [
        'Live now', 'My room', '{count} in the room', 'Enter the room', 'Open the room', 'You have no room yet',
        'Create your room and invite your friends', 'Create my room', "Your friends' rooms now", 'Rooms of the people you follow now',
        'Newest rooms', 'Room owner: {name}', '{count} listeners', 'Explore rooms', 'Enter',
        'Friends', 'Following', 'Newest', 'No rooms of the people you follow now', 'They will appear here when they open',
    ];

    public function test_every_text_of_the_me_tab_has_an_arabic_with_the_same_placeholders(): void
    {
        $ar = json_decode((string) file_get_contents(base_path('Modules/VoiceRooms/Resources/i18n/app/ar.json')), true, 512, JSON_THROW_ON_ERROR);

        foreach (self::KEYS as $key) {
            $this->assertArrayHasKey($key, $ar, "no Arabic for «{$key}»");
            $this->assertNotSame('', trim((string) $ar[$key]), $key);
            preg_match_all('/\{\w+\}/', $key, $in);
            preg_match_all('/\{\w+\}/', (string) $ar[$key], $out);
            $this->assertSame($in[0], $out[0], "the placeholders of «{$key}» are changed in its Arabic");
        }
        $this->assertSame('إنشاء غرفتي', $ar['Create my room']);
        $this->assertArrayNotHasKey('{name} is in the room', $ar);
    }
}
