<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Support\FeatureCalls;
use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

/**
 * x-panel.secret-input read "is it saved" from the payment gateways' feature call, so without that feature every key box in the panel (OTP, any
 * feature) said "not saved" even when the key was. The feature that owns the setting now passes :saved; the call stays the fallback for the
 * gateways' own boxes; and a hint line can be given.
 */
class PanelSecretInputSavedPropTest extends TestCase
{
    private function box(string $attrs): string
    {
        return Blade::render('<x-panel.secret-input name="twilio_sid" label="SID" ' . $attrs . ' />');
    }

    protected function tearDown(): void
    {
        FeatureCalls::flush();
        parent::tearDown();
    }

    public function test_saved_true_and_false_decide_the_placeholder(): void
    {
        FeatureCalls::flush();

        $this->assertStringContainsString(__('admin.secret_saved'), $this->box(':saved="true"'));
        $this->assertStringNotContainsString(__('admin.secret_enter'), $this->box(':saved="true"'));
        $this->assertStringContainsString(__('admin.secret_enter'), $this->box(':saved="false"'));
    }

    public function test_it_works_with_no_payment_gateways_and_says_not_saved_without_saved(): void
    {
        FeatureCalls::flush();
        $this->assertFalse(FeatureCalls::has('secrets.is_saved'));

        $html = $this->box('');

        $this->assertStringContainsString(__('admin.secret_enter'), $html);
        $this->assertStringContainsString('type="password"', $html);
    }

    public function test_without_saved_it_still_asks_the_gateways_call_and_saved_wins_over_it(): void
    {
        FeatureCalls::flush();
        FeatureCalls::register('secrets.is_saved', 'payment_gateways', fn (string $key): bool => $key === 'twilio_sid');

        $this->assertStringContainsString(__('admin.secret_saved'), $this->box(''));
        $this->assertStringContainsString(__('admin.secret_enter'), $this->box(':saved="false"'));
    }

    public function test_a_hint_is_drawn_and_linked_to_the_box(): void
    {
        FeatureCalls::flush();

        $html = $this->box('hint="Starts with AC"');

        $this->assertStringContainsString('Starts with AC', $html);
        $this->assertStringContainsString('aria-describedby="twilio_sid-hint"', $html);
        $this->assertStringNotContainsString('aria-describedby', $this->box(''));
    }
}
