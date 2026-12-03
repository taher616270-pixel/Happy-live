<?php

namespace Modules\Mall\Tests\Feature\Store;

use Modules\Mall\Models\Pack;
use Modules\Mall\Support\WareTypes;
use Tests\TestCase;

/**
 * Owner rule 2026-11-05: nothing that belongs to a feature that is not installed shows in the panel, the app or the API. The store's lists of pack
 * types (the dedicate screen and its form, the Packs tab of a user, the user's packs in the API) name only what the store, VIP and Profile sell or
 * show; the kinds of the voice rooms, the gifts and the badge feature (kick / ban protection, hidden room, anonymous entry, seat effect, VIP gifts,
 * badge) come back through the feature that owns them, and the old gemstone / card scroll kinds are gone. The store's own words for them left its lang files.
 */
class StoreNamesNoClosedFeatureKindTest extends TestCase
{
    /** gemstone, card scroll, badge, kick protection, VIP gifts, ban protection, hidden room, anonymous entry, seat effect */
    private const CLOSED = [1, 3, 8, 9, 14, 15, 16, 17, 21];

    private const WORDS = ['Gemstone', 'Card Scroll', 'Badge', 'NoKick', 'vip gifts', 'no pan', 'hidden room', 'anonymous man', 'sound effect'];

    public function test_the_type_lists_of_the_store_name_no_kind_of_a_closed_feature(): void
    {
        foreach (['PACK_USER' => WareTypes::PACK_USER, 'DEDICATE' => WareTypes::DEDICATE, 'SELECTED_USED' => WareTypes::SELECTED_USED] as $list => $types) {
            $this->assertNotEmpty($types, $list . ' is empty: the guard is blind');
            $this->assertSame([], array_values(array_intersect(self::CLOSED, array_keys($types))), $list . ' lists a kind of a feature that is not installed');
        }
        $this->assertArrayHasKey(4, WareTypes::DEDICATE, 'the store keeps its own kinds');
        $this->assertArrayHasKey(12, WareTypes::DEDICATE);
    }

    public function test_the_dedicate_screens_type_dropdown_names_no_kind_of_a_closed_feature(): void
    {
        $this->assertNotSame([], array_intersect(self::CLOSED, array_keys(\Modules\Mall\Enums\WareType::options())), 'control: the whole enum (what the dropdown listed) does carry the closed kinds');
        $names = \Modules\Mall\Admin\Controllers\DedicateWareController::typeNames();

        $this->assertSame([], array_values(array_intersect(self::CLOSED, array_keys($names))), 'the dropdown lists a kind of a feature that is not installed');
        foreach (self::WORDS as $word) {
            $this->assertNotContains($word, $names);
        }
        $this->assertArrayHasKey(4, $names, 'the store keeps its own kinds');
        $this->assertArrayHasKey(12, $names);
    }

    public function test_a_pack_and_its_resource_have_no_name_for_a_closed_kind(): void
    {
        foreach (self::CLOSED as $type) {
            $this->assertSame('-', (new Pack(['type' => $type]))->getType(), 'Pack names type ' . $type);
            $resource = new \Modules\Mall\Http\Resources\Api\V1\PackUserResource(new Pack(['type' => $type]));
            $this->assertNull($resource->toArray(request())['type'], 'the API names type ' . $type);
        }
        $this->assertSame('Avatar Frame', (new Pack(['type' => 4]))->getType());
    }

    public function test_the_store_declares_no_permission_of_the_agency_or_family_screens(): void
    {
        $manifest = (string) file_get_contents(module_path('Mall', 'feature.json'));
        foreach (['edit-free-users', 'edit-users-family'] as $key) {
            $this->assertStringNotContainsString('"' . $key . '"', $manifest, 'feature.json declares ' . $key);
        }
        $this->assertStringContainsString('"create-gift-from-the-store"', $manifest, 'the store keeps its own gift permissions');
    }

    public function test_the_lang_files_of_the_store_carry_no_word_of_a_closed_kind(): void
    {
        foreach (['en', 'ar'] as $lang) {
            $texts = json_decode((string) file_get_contents(module_path('Mall', 'Resources/lang/' . $lang . '.json')), true);
            $this->assertIsArray($texts);
            foreach (self::WORDS as $word) {
                $this->assertArrayNotHasKey($word, $texts, $lang . '.json still has "' . $word . '"');
            }
        }
    }
}
