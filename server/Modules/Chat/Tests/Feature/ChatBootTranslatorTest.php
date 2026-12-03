<?php

declare(strict_types=1);

namespace Modules\Chat\Tests\Feature;

use App\Admin\Support\PanelSlots;
use Tests\TestCase;

/**
 * The chat provider must not translate while it boots: the translator keeps the JSON it loaded first, so a __() at boot froze
 * the list before AppServiceProvider added the other features' JSON folders, and every key of theirs came out as the raw key.
 */
final class ChatBootTranslatorTest extends TestCase
{
    public function test_a_json_key_of_another_feature_is_translated_with_the_chat_installed(): void
    {
        $this->assertTrue(\Nwidart\Modules\Facades\Module::has('Chat'));
        if (! \Nwidart\Modules\Facades\Module::isEnabled('Profile') || ! is_file(base_path('Modules/Profile/Resources/lang/en.json'))) {
            $this->markTestSkipped('Profile is not installed in this tree');
        }
        $key = 'country_admin.in_use';
        $this->assertNotSame($key, __($key, [], 'en'));
        $this->assertNotSame($key, __($key, [], 'ar'));
    }

    public function test_the_two_vip_privilege_names_are_translated_when_the_list_is_read(): void
    {
        foreach ([\Modules\Chat\Support\ChatPrivacy::KIND_HIDE_LAST_SEEN, \Modules\Chat\Support\ChatPrivacy::KIND_HIDE_READ] as $kind) {
            $slot = PanelSlots::get('vip.privileges', (string) $kind);
            $this->assertNotNull($slot, "kind {$kind}");
            $base = 'chat::feature.' . ($kind === \Modules\Chat\Support\ChatPrivacy::KIND_HIDE_READ ? 'privilege_hide_read' : 'privilege_hide_last_seen');
            $this->assertSame($base, $slot['name'], 'the slot carries the translation key');
            $this->assertSame($base . '_title', $slot['title']);
            $this->assertArrayNotHasKey('name_en', $slot, 'one translatable field, no per-language pair');
            $this->assertArrayNotHasKey('title_en', $slot);
            foreach (['ar', 'en'] as $lang) {
                $this->assertNotSame($base, __($base, [], $lang));
                $this->assertNotSame($base . '_title', __($base . '_title', [], $lang));
            }
        }
    }
}
