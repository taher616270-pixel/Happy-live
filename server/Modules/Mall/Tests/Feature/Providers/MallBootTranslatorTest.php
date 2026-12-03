<?php

namespace Modules\Mall\Tests\Feature\Providers;

use App\Admin\Support\PanelSlots;
use App\Support\FeatureCalls;
use Modules\Mall\Services\StoreTypes;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * The store's provider must not translate while it boots: the translator keeps the JSON it loaded first, so a __() at boot froze the
 * list before AppServiceProvider added the other features' JSON folders, and every key of theirs came out as the raw key.
 */
class MallBootTranslatorTest extends RegressionTestCase
{
    public function test_a_json_key_of_another_feature_is_translated_with_the_store_installed(): void
    {
        $this->assertTrue(\Nwidart\Modules\Facades\Module::has('Mall'));
        $key = 'country_admin.in_use';
        if (! is_file(base_path('Modules/Profile/Resources/lang/en.json')) || ! \Nwidart\Modules\Facades\Module::isEnabled('Profile')) {
            $this->markTestSkipped('Profile is not installed in this tree');
        }
        $this->assertNotSame($key, __($key, [], 'en'));
        $this->assertNotSame($key, __($key, [], 'ar'));
    }

    public function test_the_store_privilege_names_are_translated_when_the_list_is_read(): void
    {
        foreach (['4', '28', '5', '6', '12', '18'] as $kind) {
            $slot = PanelSlots::get('vip.privileges', $kind);
            $this->assertNotNull($slot, "kind {$kind}");
            $this->assertArrayNotHasKey('name_en', $slot);
            $this->assertStringStartsWith('mall::vip.', (string) $slot['name'], 'the slot names itself with one translation key');
            foreach (['en', 'ar'] as $language) {
                $this->assertStringNotContainsString('mall::', __($slot['name'], [], $language), "the key has a text in {$language}");
            }
        }
    }

    public function test_the_type_options_the_vip_gets_carry_a_registered_kind_that_is_not_a_ware_type(): void
    {
        $prop = new \ReflectionProperty(StoreTypes::class, 'kinds');
        $saved = $prop->getValue();
        StoreTypes::offer(29, 'mall', 90, null);
        try {
            $options = FeatureCalls::call('vip_wares.type_options', [], [4, 29]);
            $this->assertArrayHasKey(4, $options);
            $this->assertArrayHasKey(29, $options);
        } finally {
            $prop->setValue(null, $saved);
        }
    }
}
