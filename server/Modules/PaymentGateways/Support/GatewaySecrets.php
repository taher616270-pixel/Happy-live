<?php

namespace Modules\PaymentGateways\Support;

use App\Services\SettingsService;
use App\Support\SettingsGuard;
use Modules\PaymentGateways\Services\GatewayRegistry;

/**
 * The one list of payment-gateway secrets kept in the `settings` table.
 *
 * The panel never echoes these into HTML (see components/panel/secret-input) and a
 * blank/untouched box means "unchanged": SettingsService::set() drops a blank write to
 * any key listed here, so every settings saver is covered without a per-controller check.
 *
 * KEYS is a list of NAMES and lives here on purpose, whichever gateway add-ons are installed: a gateway that is removed leaves
 * its row in the table, and that row must stay a secret (never echoed, never wiped by a blank write). What a gateway needs to be
 * opened is not here: each add-on's driver says it (`requiredSecrets()`), and the feature asks the registry.
 */
final class GatewaySecrets
{
    public const KEYS = [
        'stripe_secret_key',
        'stripe_test_secret_key',
        'stripe_webhook_secret',
        'paypal_client_secret',
        'cashfree_secret_key',
        'opay_secret_key',
        'codapay_api_key',
        'nowpayments_api_key',
        'nowpayments_ipn_secret',
        'google_pay_service_account',
    ];

    /**
     * The types of every payment gateway there is (payment_coins.type), whichever add-ons are installed: the switch `is_<type>_active` of each is a
     * key only the gateways' own writer may write. A gateway that is not installed leaves its switch row in the table, so it stays refused too.
     */
    public const GATEWAY_TYPES = ['strip', 'paypal', 'cash_free', 'opay', 'codapay', 'nowpayments', 'google_pay', 'manual_transfer'];

    /**
     * A key that was renamed and whose old row is still read when the new one is empty (the Stripe key was stored as
     * `stripe_test_secret_key` for years). A stored old row counts as stored.
     */
    private const LEGACY_NAMES = [
        'stripe_secret_key' => ['stripe_test_secret_key'],
    ];

    /**
     * Secrets a gateway cannot work without, by payment_coins.type: the installed add-ons own.
     * Each name is also in KEYS (a test pins that).
     *
     * @return array<string, list<string>>
     */
    public static function required(): array
    {
        $required = [];

        foreach (app(GatewayRegistry::class)->all() as $type => $driver) {
            if ($driver->requiredSecrets() !== []) {
                $required[$type] = $driver->requiredSecrets();
            }
        }

        return $required;
    }

    /**
     * Secrets of this gateway that are neither stored nor part of the same save. Names
     * only - never a value. A blank/placeholder posted value is "unchanged", not "present".
     *
     * @param  array<string, mixed>  $posted
     * @return list<string>
     */
    public static function missingFor(string $type, array $posted = []): array
    {
        $missing = [];

        foreach (self::required()[$type] ?? [] as $key) {
            $value = $posted[$key] ?? null;

            if (is_string($value) && trim($value) !== '' && $value !== SettingsGuard::SECRET_PLACEHOLDER) {
                continue;
            }

            if (! self::isSaved($key) && ! self::supplied($type, $key)) {
                $missing[] = $key;
            }
        }

        return $missing;
    }

    /** The 422 text for an activation refused by missingFor(); lists key names only. */
    public static function missingMessage(array $missing): string
    {
        return __('gateway_secrets_missing', ['keys' => GatewayActivation::labels($missing)]);
    }

    /**
     * Whether a posted switch value means "on". MySQL coerces '01', ' 1', '1.0', 'true'
     * and the like to a number, so only an explicit off value is off; anything else is
     * treated as on and must pass the secrets check (and isCanonicalOn) before a write.
     */
    public static function isOn(mixed $value): bool
    {
        return ! in_array($value, [0, '0', 'off', false, null, ''], true);
    }

    /** The only spellings a switch is allowed to arrive in. */
    public static function isCanonicalOn(mixed $value): bool
    {
        return in_array($value, [1, '1', 'on', true], true);
    }

    public static function isSecret(string $key): bool
    {
        return in_array(mb_strtolower(trim($key)), self::KEYS, true);
    }

    public static function isBlank(mixed $value): bool
    {
        return $value === null || (is_string($value) && trim($value) === '');
    }

    /** Whether a non-empty value is stored (the value itself is never returned), under the key or its older name. */
    public static function isSaved(string $key): bool
    {
        foreach ([$key, ...(self::LEGACY_NAMES[$key] ?? [])] as $name) {
            $value = SettingsService::getSettingValue($name);

            if (is_string($value) && trim($value) !== '') {
                return true;
            }
        }

        return false;
    }

    /** Whether a deploy supplies this secret through .env instead of a settings row (the gateway's driver knows which, if any). */
    private static function supplied(string $type, string $key): bool
    {
        return app(GatewayRegistry::class)->find($type)?->secretFromEnv($key) !== null;
    }
}
