<?php

declare(strict_types=1);

namespace Modules\Vip\Tests\Feature\WithStore\Vip;

use App\Admin\Support\PanelSlots;
use Modules\Mall\Enums\WareType;
use Modules\Mall\Services\StoreTypes;
use Modules\Vip\Admin\Support\VipWareFormFields;
use Modules\Vip\Support\Privileges\PrivilegeKinds;
use Tests\TestCase;

/**
 * A VIP item kind is the SAME number as the ware type of its product (wares.type, packs.type). Gift banner first took 30, which
 * the backgrounds feature sells as a background: a VIP's banner pack came out of OwnedWares::heldBy(user, 30) as a background in the bag.
 * So the number of a kind VIP lists in its product form (VipWareFormFields::BY_TYPE) belongs to ONE feature:
 *  - not a `const TYPE = <n>` of another module (SpecialId 25, the backgrounds 30 and 31, SeatsCard 100 ...),
 *  - not offered to the store by another feature (StoreTypes::offer), and
 *  - a number the store itself names (WareType, StoreTypes::OWN_KINDS) is the store's: no other feature registers it as a VIP kind.
 */
#[\PHPUnit\Framework\Attributes\Group('needs:Mall')]
final class VipWareKindsDoNotCollideTest extends TestCase
{
    use \Modules\Vip\Tests\Support\RequiresTheStore;

    protected array $needsFeatures = ['Vip'];

    /** the numbers of the form table that the store's own enum or tabs name (frame, bubble, entrance, wabble, profile frame, and the old 7) */
    private const STORE_OWN_IN_THE_FORM = [4, 5, 6, 7, 12, 28];

    /** @return list<int> */
    private function formKinds(): array
    {
        $table = (new \ReflectionClass(VipWareFormFields::class))->getReflectionConstant('BY_TYPE')->getValue();

        return array_map('intval', array_keys($table));
    }

    /** @return array<int, list<string>> number => the modules that declare it as `const TYPE = <n>` */
    private function declaredTypes(): array
    {
        $found = [];
        foreach (glob(base_path('Modules/*'), GLOB_ONLYDIR) as $dir) {
            $module = basename($dir);
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
            foreach ($files as $file) {
                $path = str_replace('\\', '/', $file->getPathname());
                if ($file->getExtension() !== 'php' || str_contains($path, '/Tests/') || str_contains($path, '/Database/')) {
                    continue;
                }
                if (preg_match_all('/\bconst\s+(?:WARE_)?TYPE\s*=\s*(\d+)\s*;/', (string) file_get_contents($path), $m)) {
                    foreach ($m[1] as $n) {
                        $found[(int) $n][$module] = $module;
                    }
                }
            }
        }

        return array_map('array_values', $found);
    }

    public function test_a_number_of_the_vip_product_form_is_not_a_ware_type_another_feature_declares(): void
    {
        $declared = $this->declaredTypes();
        $this->assertArrayHasKey(30, $declared, 'control: the scan finds the backgrounds\' 30');

        $clash = [];
        foreach (array_diff($this->formKinds(), self::STORE_OWN_IN_THE_FORM) as $kind) {
            if (isset($declared[$kind])) {
                $clash[$kind] = $declared[$kind];
            }
        }

        $this->assertSame([], $clash, 'VIP form kinds that another module declares as its ware type: ' . json_encode($clash));
    }

    public function test_a_registered_vip_kind_is_not_a_kind_another_feature_offers_to_the_store(): void
    {
        $property = (new \ReflectionClass(StoreTypes::class))->getProperty('kinds');
        $offered = $property->getValue();

        $clash = [];
        foreach (PrivilegeKinds::types() as $kind) {
            $owner = PanelSlots::ownerOf(PrivilegeKinds::PLACE, (string) $kind);
            $seller = $offered[$kind]['slug'] ?? null;
            if ($seller !== null && $seller !== $owner && ! in_array($kind, [32], true)) {
                $clash[$kind] = "registered by {$owner}, sold by {$seller}";
            }
        }

        $this->assertSame([], $clash);
    }

    public function test_a_number_the_store_names_is_not_registered_as_a_vip_kind_by_a_feature_that_is_not_the_store_or_its_owner(): void
    {
        $storeNumbers = array_merge(array_map(fn (WareType $t) => $t->value, WareType::cases()), array_keys(StoreTypes::OWN_KINDS));
        // the features that own the kinds the enum names (the enum is the one place that names a ware type and a VIP privilege type)
        $mayRegister = ['vip', 'mall', 'profile', 'chat', 'test'];
        // the kinds of a feature that is not open (it names itself when it opens): their numbers are the enum's, registered by that feature
        $ofAFeatureThatIsNotOpen = [9, 15, 17];

        $clash = [];
        foreach (PrivilegeKinds::types() as $kind) {
            $owner = PanelSlots::ownerOf(PrivilegeKinds::PLACE, (string) $kind);
            if (in_array($kind, $storeNumbers, true) && ! in_array($owner, $mayRegister, true) && ! in_array($kind, $ofAFeatureThatIsNotOpen, true)) {
                $clash[$kind] = $owner;
            }
        }

        $this->assertSame([], $clash);
    }
}
