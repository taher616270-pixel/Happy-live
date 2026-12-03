<?php

namespace Modules\Gifts\Tests\Feature;

use Modules\Gifts\Services\GiftSettingsRule;
use Modules\Gifts\Support\GiftComboSettings;
use App\Support\SettingsGuard;
use Tests\TestCase;

/**
 * PORT-P9 for the gifts feature: the combo-duration bounds reach the settings savers through SettingsGuard, not through the
 * base naming GiftComboSettings. The rule only forwards the existing check - these tests pin that it forwards ALL of it and
 * claims nothing else (no key owned, nothing normalized, no activation switch).
 */
class GiftSettingsRuleTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        SettingsGuard::flush();
        SettingsGuard::register('gifts', new GiftSettingsRule());
    }

    protected function tearDown(): void
    {
        SettingsGuard::flush();
        parent::tearDown();
    }

    public function test_out_of_range_combo_seconds_are_refused_with_the_same_message_as_before(): void
    {
        foreach ([
            [GiftComboSettings::NORMAL_KEY, '-1'],
            [GiftComboSettings::NORMAL_KEY, '11'],
            [GiftComboSettings::NORMAL_KEY, 'abc'],
            [GiftComboSettings::LUCKY_KEY, '0'],
            [GiftComboSettings::LUCKY_KEY, '11'],
        ] as [$key, $value]) {
            $data = [$key => $value];
            $expected = GiftComboSettings::rejectionMessage($data);
            $this->assertNotNull($expected, "{$key}={$value} must be refused by the bounds themselves");
            $this->assertSame($expected, SettingsGuard::refusal(SettingsGuard::normalize($data)), "{$key}={$value}");
        }
    }

    public function test_in_range_values_and_unrelated_keys_pass(): void
    {
        $this->assertNull(SettingsGuard::refusal([GiftComboSettings::NORMAL_KEY => '0', GiftComboSettings::LUCKY_KEY => '10']));
        $this->assertNull(SettingsGuard::refusal(['app_name' => 'x']));
        $this->assertSame([], SettingsGuard::activationRefusals([GiftComboSettings::NORMAL_KEY => '99']));
    }

    public function test_the_rule_owns_no_key_and_changes_no_payload(): void
    {
        $rule = new GiftSettingsRule();
        $payload = [GiftComboSettings::NORMAL_KEY => '3', 'other' => ['a' => 1]];

        $this->assertSame($payload, $rule->normalize($payload));
        $this->assertFalse($rule->ownsKey(GiftComboSettings::NORMAL_KEY));
        $this->assertFalse(SettingsGuard::ownsKey(GiftComboSettings::LUCKY_KEY));
        $this->assertFalse($rule->keepsStoredOnBlank(GiftComboSettings::NORMAL_KEY, ''));
    }
}
