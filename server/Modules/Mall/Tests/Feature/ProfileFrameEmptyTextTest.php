<?php

namespace Modules\Mall\Tests\Feature;

use Tests\TestCase;

/** The empty tab of profile frames (store and bag) says it plainly, without exclamation marks, in Arabic and in English (design review v27); the key stays. */
class ProfileFrameEmptyTextTest extends TestCase
{
    private const KEY = 'No Profile Card now !!';

    public function test_the_empty_profile_frame_text_has_no_exclamation_in_arabic_and_english(): void
    {
        $ar = json_decode((string) file_get_contents(module_path('Mall', 'Resources/i18n/app/ar.json')), true);
        $en = json_decode((string) file_get_contents(module_path('Mall', 'Resources/i18n/app/en.json')), true);

        $this->assertArrayHasKey(self::KEY, $ar, 'the app asks for this key: it stays');
        $this->assertMatchesRegularExpression('/\p{Arabic}/u', $ar[self::KEY]);
        $this->assertStringNotContainsString('!', $ar[self::KEY]);
        $this->assertSame('No profile frames right now', $en[self::KEY] ?? null);
    }

    public function test_the_line_under_an_empty_store_tab_does_not_say_try_again_later(): void
    {
        $key = 'Nothing is on sale here right now. Please check back later.';
        $ar = json_decode((string) file_get_contents(module_path('Mall', 'Resources/i18n/app/ar.json')), true);
        $en = json_decode((string) file_get_contents(module_path('Mall', 'Resources/i18n/app/en.json')), true);

        $this->assertArrayHasKey($key, $ar, 'the app asks for this key: it stays');
        $this->assertMatchesRegularExpression('/\p{Arabic}/u', $ar[$key]);
        $this->assertStringNotContainsString('لاحق', $ar[$key], 'an empty tab is not an error: nothing to try again later');
        $this->assertStringNotContainsString('later', strtolower((string) ($en[$key] ?? '')));
        $this->assertNotEmpty($en[$key] ?? null);
    }

    public function test_the_empty_profile_frames_text_of_the_bag_does_not_say_try_again_later(): void
    {
        $ar = json_decode((string) file_get_contents(module_path('Mall', 'Resources/i18n/app/ar.json')), true);
        $en = json_decode((string) file_get_contents(module_path('Mall', 'Resources/i18n/app/en.json')), true);

        foreach (['no available Profile Card now please try again later...'] as $key) {
            $this->assertArrayHasKey($key, $ar, 'the app asks for this key: it stays');
            $this->assertStringNotContainsString('لاحق', $ar[$key], 'nothing to try again later');
            $this->assertStringNotContainsString('later', strtolower((string) ($en[$key] ?? '')));
            $this->assertNotEmpty($en[$key] ?? null);
        }
    }

    public function test_the_send_sheet_says_no_user_with_this_id_without_try_again_later(): void
    {
        $key = 'No one with this ID, now please try again later...';
        $ar = json_decode((string) file_get_contents(module_path('Mall', 'Resources/i18n/app/ar.json')), true);
        $en = json_decode((string) file_get_contents(module_path('Mall', 'Resources/i18n/app/en.json')), true);

        $this->assertSame('لا يوجد مستخدم بهذا ID', $ar[$key] ?? null, 'the key stays; the ID stays Latin');
        $this->assertSame('No user with this ID', $en[$key] ?? null);
    }
}
