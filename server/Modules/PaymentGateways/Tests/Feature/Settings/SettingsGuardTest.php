<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Feature\Settings;

use App\Models\Setting;
use Modules\PaymentGateways\Support\GatewaySettingsRule;
use App\Services\SettingsService;
use App\Support\SettingsGuard;
use App\Support\SettingsGuardRule;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * PORT-P9: the base asks SettingsGuard, the gateways answer through GatewaySettingsRule. The behaviour of the answers is
 * pinned by tests/Feature/Payment; here: the registry itself, and that the base really goes through it.
 */
final class SettingsGuardTest extends TestCase
{
    use DatabaseTransactions;
    use \Modules\PaymentGateways\Tests\Support\RequiresFeatures;

    protected function tearDown(): void
    {
        SettingsGuard::flush();
        SettingsGuard::register('payment_gateways', new GatewaySettingsRule());
        parent::tearDown();
    }

    private function rule(array $over = []): SettingsGuardRule
    {
        return new class($over) implements SettingsGuardRule {
            public function __construct(private array $o)
            {
            }

            public function normalize(array $data): array
            {
                return isset($this->o['normalize']) ? ($this->o['normalize'])($data) : $data;
            }

            public function refusal(array $data): ?string
            {
                return $this->o['refusal'] ?? null;
            }

            public function activationRefusals(array $data): array
            {
                return $this->o['activation'] ?? [];
            }

            public function ownsKey(string $key): bool
            {
                return in_array($key, $this->o['owns'] ?? [], true);
            }

            public function keepsStoredOnBlank(string $key, mixed $value): bool
            {
                return $this->o['keeps'] ?? false;
            }

            public function saving(Setting $setting): void
            {
                if (isset($this->o['saving'])) {
                    ($this->o['saving'])($setting);
                }
            }
        };
    }

    public function test_the_gateways_register_themselves_at_boot(): void
    {
        $this->assertContains('payment_gateways', SettingsGuard::registered());
    }

    public function test_with_no_rule_nothing_is_changed_refused_or_dropped(): void
    {
        SettingsGuard::flush();

        $this->assertSame(['stripe_test_secret_key' => ''], SettingsGuard::normalize(['stripe_test_secret_key' => '']));
        $this->assertNull(SettingsGuard::refusal(['stripe_secret_key' => 'sk_test_x']));
        $this->assertSame([], SettingsGuard::activationRefusals(['is_strip_active' => '1']));
        // a gateway's secret is the gateways' rule's, and the base holds it by itself too while the add-on that owns it is installed (the secrets inventory, secrets phase 1)
        $this->assertSame(in_array('stripe_secret_key', SettingsGuard::secretKeys(), true), SettingsGuard::keepsStoredOnBlank('stripe_secret_key', ''));
    }

    public function test_a_blank_secret_write_is_dropped_only_while_the_gateways_are_registered(): void
    {
        $key = 'paypal_client_secret';
        Setting::query()->updateOrCreate(['key' => $key], ['value' => 'kept-value']);
        Cache::flush();

        (new SettingsService())->set($key, '');
        $this->assertSame('kept-value', Setting::query()->where('key', $key)->value('value'), 'registered: the blank box means unchanged');

        SettingsGuard::flush();
        (new SettingsService())->set($key, '');
        // without the rule the base still holds a secret an installed add-on declares (the secrets inventory); a key nobody declares is the writer's own
        $this->assertSame(in_array($key, SettingsGuard::secretKeys(), true) ? 'kept-value' : '', (string) Setting::query()->where('key', $key)->value('value'), 'a base without the gateway rule protects only what the installed add-ons declare');
    }

    public function test_normalize_chains_in_registration_order_and_the_first_refusal_wins(): void
    {
        SettingsGuard::flush();
        SettingsGuard::register('a', $this->rule(['normalize' => fn ($d) => $d + ['a' => 1], 'refusal' => 'first']));
        $b = new class implements SettingsGuardRule {
            public function normalize(array $data): array
            {
                return $data + ['b' => $data['a'] ?? 'missing'];
            }

            public function refusal(array $data): ?string
            {
                return 'second';
            }

            public function activationRefusals(array $data): array
            {
                return [['field' => 'f', 'message' => 'm', 'toast' => true]];
            }

            public function ownsKey(string $key): bool
            {
                return false;
            }

            public function keepsStoredOnBlank(string $key, mixed $value): bool
            {
                return $key === 'k';
            }

            public function saving(Setting $setting): void
            {
            }
        };
        SettingsGuard::register('b', $b);

        $this->assertSame(['a' => 1, 'b' => 1], SettingsGuard::normalize([]), 'b sees what a produced');
        $this->assertSame('first', SettingsGuard::refusal([]));
        $this->assertCount(1, SettingsGuard::activationRefusals([]));
        $this->assertTrue(SettingsGuard::keepsStoredOnBlank('k', ''));
        $this->assertFalse(SettingsGuard::keepsStoredOnBlank('other', ''));
    }

    public function test_a_second_class_on_a_taken_slug_is_a_boot_error_and_the_same_class_replaces(): void
    {
        SettingsGuard::flush();
        SettingsGuard::register('x', new GatewaySettingsRule());
        SettingsGuard::register('x', new GatewaySettingsRule());
        $this->assertSame(['x'], SettingsGuard::registered());

        $this->expectException(\LogicException::class);
        SettingsGuard::register('x', $this->rule());
    }

    public function test_the_model_guard_goes_through_the_registry(): void
    {
        SettingsGuard::flush();
        $seen = [];
        SettingsGuard::register('spy', $this->rule(['saving' => function (Setting $s) use (&$seen) {
            $seen[] = $s->key;
        }]));

        Setting::query()->create(['key' => 'p9_probe_' . uniqid(), 'value' => '1']);

        $this->assertCount(1, $seen);
        $this->assertStringStartsWith('p9_probe_', $seen[0]);
    }

    public function test_the_gateway_rule_keeps_a_secret_on_blank_and_nothing_else(): void
    {
        $rule = new GatewaySettingsRule();

        $this->assertTrue($rule->keepsStoredOnBlank('paypal_client_secret', ''));
        $this->assertFalse($rule->keepsStoredOnBlank('paypal_client_secret', 'a-new-secret'));
        $this->assertFalse($rule->keepsStoredOnBlank('pusher_secret', null), 'a base secret is the base guard, not the gateways');
        $this->assertTrue(SettingsGuard::keepsStoredOnBlank('pusher_secret', null));
        $this->assertFalse($rule->keepsStoredOnBlank('app_title', ''));
    }

    public function test_a_blank_secret_write_issues_no_write_at_all(): void
    {
        $key = 'paypal_client_secret';
        Setting::query()->updateOrCreate(['key' => $key], ['value' => 'kept-value']);
        $writes = [];
        \Illuminate\Support\Facades\DB::listen(function ($q) use (&$writes) {
            if (preg_match('/^\s*(insert|update|delete)/i', $q->sql)) {
                $writes[] = $q->sql;
            }
        });

        (new SettingsService())->set($key, '');

        $this->assertSame([], $writes, 'SettingsService::set drops it before touching the table');
    }

    public function test_a_writer_that_is_not_the_gateway_page_loses_the_gateway_secrets_and_switches(): void
    {
        $this->requireFeatures('PaymentPayPal');
        $payload = [
            'stripe_secret_key' => 'sk_live_x', 'stripe_webhook_secret' => 'whsec_x', 'paypal_client_secret' => 'p',
            'is_strip_active' => '1', 'IS_PAYPAL_ACTIVE' => '1', 'target_percentage' => '10', 'app_title' => 't',
        ];

        $kept = SettingsGuard::withoutOwnedKeys($payload, $stripped);

        $this->assertSame(['target_percentage' => '10', 'app_title' => 't'], $kept);
        $this->assertEqualsCanonicalizing(['stripe_secret_key', 'stripe_webhook_secret', 'paypal_client_secret', 'is_strip_active', 'IS_PAYPAL_ACTIVE'], $stripped);

        SettingsGuard::flush();
        // no gateway rule: the switches are nobody's and stay in the payload; a secret an installed add-on declares is still the base's (the secrets inventory)
        $declared = array_values(array_filter(array_keys($payload), fn ($k) => in_array(strtolower($k), SettingsGuard::secretKeys(), true)));
        $this->assertSame(array_diff_key($payload, array_flip($declared)), SettingsGuard::withoutOwnedKeys($payload), 'a base without the feature owns no switch');
        $this->assertSame('1', SettingsGuard::withoutOwnedKeys($payload)['is_strip_active']);
    }

    public function test_the_gateway_rule_still_answers_like_the_stripe_checks(): void
    {
        $rule = new GatewaySettingsRule();

        $this->assertSame([], $rule->normalize(['stripe_secret_key' => '']));
        $this->assertSame(['stripe_secret_key' => 'sk_live_x'], $rule->normalize(['stripe_test_secret_key' => ' sk_live_x ']));
        $this->assertNull($rule->refusal(['stripe_secret_key' => 'sk_live_x']));
    }
}
