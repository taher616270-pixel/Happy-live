<?php

namespace Modules\AgencyApp\Tests\Feature\Ports;

use Modules\AgencyApp\Services\Earnings\AgencyTargetPeriod;
use App\Support\SettingsGuard;
use Modules\AgencyApp\Support\TargetPeriod;
use Modules\AgencyApp\Classes\AgencySettingsRule;
use Tests\TestCase;

/**
 * W6 U3 / agencies side of the settings guard: the REAL AgencyAppServiceProvider registers AgencySettingsRule under 'agencies'
 * (no flush), and through SettingsGuard it does what SettingsController::update did inline before the move: the agency target
 * period posted is one of the four TargetPeriod types or it becomes monthly, a payload without the key gets no key, every other key
 * is left alone, and the rule refuses and owns nothing (the old inline code refused nothing and protected no key).
 */
class AgencySettingsRuleRealRegistrationTest extends TestCase
{
    private const KEY = AgencyTargetPeriod::SETTING_KEY;

    public function test_the_agencies_feature_registers_its_rule(): void
    {
        $this->assertContains('agencies', SettingsGuard::registered());
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('periods')]
    public function test_a_known_period_stays_and_an_unknown_one_becomes_monthly(mixed $posted, string $expected): void
    {
        $out = SettingsGuard::normalize([self::KEY => $posted, 'color' => '#fff']);

        $this->assertSame($expected, $out[self::KEY]);
        $this->assertSame('#fff', $out['color'], 'another key is not touched');
    }

    public static function periods(): array
    {
        return [
            'daily' => [TargetPeriod::DAILY, 'daily'],
            'weekly' => [TargetPeriod::WEEKLY, 'weekly'],
            'fifteen days' => [TargetPeriod::FIFTEEN_DAYS, 'fifteen_days'],
            'monthly' => [TargetPeriod::MONTHLY, 'monthly'],
            'garbage' => ['yearly', 'monthly'],
            'wrong case' => ['Daily', 'monthly'],
            'padded' => [' daily', 'monthly'],
            'empty' => ['', 'monthly'],
            'null' => [null, 'monthly'],
            'a number' => [7, 'monthly'],
        ];
    }

    public function test_a_payload_without_the_period_is_not_given_one(): void
    {
        $out = SettingsGuard::normalize(['color' => '#fff']);

        $this->assertArrayNotHasKey(self::KEY, $out);
    }

    public function test_the_rule_alone_refuses_nothing_owns_no_key_and_drops_no_blank(): void
    {
        $rule = new AgencySettingsRule();
        $data = [self::KEY => 'weekly', 'a' => 1];

        $this->assertNull($rule->refusal($data));
        $this->assertSame([], $rule->activationRefusals($data));
        $this->assertFalse($rule->ownsKey(self::KEY));
        $this->assertFalse($rule->keepsStoredOnBlank(self::KEY, ''), 'a blank period write is not dropped');
        $this->assertSame($data, $rule->normalize($data), 'a valid payload is returned as it came');
    }
}
