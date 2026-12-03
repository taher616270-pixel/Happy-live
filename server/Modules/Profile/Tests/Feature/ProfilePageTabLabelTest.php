<?php

namespace Modules\Profile\Tests\Feature;

use Tests\TestCase;

/**
 * The Profile tab of Account Settings is named by a key of its own, `Profile page`: the base's `Profile` ("الملف الشخصي") is another sentence,
 * and the feature's own word for itself ("البروفايل") must not fight it for one key.
 */
class ProfilePageTabLabelTest extends TestCase
{
    public function test_the_tab_label_is_the_feature_own_key_and_reads_in_both_languages(): void
    {
        $old = app()->getLocale();
        try {
            app()->setLocale('ar');
            $this->assertSame('البروفايل', __('Profile page'));
            app()->setLocale('en');
            $this->assertSame('Profile', __('Profile page'));
        } finally {
            app()->setLocale($old);
        }
    }

    public function test_the_provider_labels_the_tab_with_it_and_the_feature_no_longer_defines_the_base_key(): void
    {
        $source = (string) file_get_contents(base_path('Modules/Profile/Providers/ProfileServiceProvider.php'));
        $this->assertStringContainsString("'label' => 'Profile page',", $source);
        $this->assertStringNotContainsString("'label' => 'Profile',", $source);

        foreach (['ar', 'en'] as $lang) {
            $map = json_decode((string) file_get_contents(base_path("Modules/Profile/Resources/lang/{$lang}.json")), true);
            $this->assertArrayNotHasKey('Profile', $map, $lang);
            $this->assertArrayHasKey('Profile page', $map, $lang);
        }
    }
}
