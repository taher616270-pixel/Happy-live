<?php

namespace Modules\Mall\Tests\Feature\Enums;

use Modules\Mall\Enums\WareType;
use Tests\TestCase;

/**
 * A kind whose name is shipped by a feature that is not installed (the seat effect, 21) showed its translation key as the name of a privilege.
 */
class WareTypeLabelNeverRawKeyTest extends TestCase
{
    public function test_no_kind_is_named_by_its_translation_key(): void
    {
        foreach (['en', 'ar'] as $locale) {
            foreach (WareType::cases() as $case) {
                $label = $case->label($locale);
                $this->assertNotSame('', trim($label), "{$case->name} ({$locale})");
                $this->assertStringNotContainsString('ware_type_', $label, "{$case->name} ({$locale}) shows its key");
                $this->assertNotSame($case->key(), $label, "{$case->name} ({$locale}) shows its key");
            }
        }
        $this->assertStringNotContainsString("ware_type_", WareType::labelFor(21));   // 21 (the seat effect) left the store: an unknown kind is never named by its key
    }
}
