<?php

namespace Modules\PaymentGateways\Support;

use App\Models\Setting;
use App\Support\SettingsGuard;
use App\Support\SettingsGuardRule;
use Modules\PaymentGateways\Services\GatewayRegistry;

/**
 * What the payment gateways say about the settings table (untouched secret boxes, a gateway opened
 * without its secrets, the Stripe key through the Stripe driver). One rule for the whole feature, registered by
 * PaymentGatewaysServiceProvider: what is specific to one gateway is asked of its driver (GatewayRegistry), so a gateway
 * add-on that is not installed contributes nothing and the secrets' NAMES stay protected anyway (GatewaySecrets::KEYS).
 */
final class GatewaySettingsRule implements SettingsGuardRule
{
    public function normalize(array $data): array
    {
        foreach (app(GatewayRegistry::class)->all() as $driver) {
            $data = $driver->normalizeSettings($data);
        }

        return $data;
    }

    public function refusal(array $data): ?string
    {
        foreach (app(GatewayRegistry::class)->all() as $driver) {
            if (($message = $driver->settingsRefusal($data)) !== null) {
                return $message;
            }
        }

        return null;
    }

    public function activationRefusals(array $data): array
    {
        $refusals = [];

        foreach (array_keys(app(GatewayRegistry::class)->all()) as $type) {
            $field = "is_{$type}_active";

            if (! GatewaySecrets::isOn($data[$field] ?? null)) {
                continue;
            }

            if (! GatewaySecrets::isCanonicalOn($data[$field])) {
                $refusals[] = ['field' => $field, 'message' => __('validation.in', ['attribute' => $field]), 'toast' => false];

                continue;
            }

            $missing = GatewaySecrets::missingFor($type, $data);

            if ($missing !== []) {
                $refusals[] = ['field' => $field, 'message' => GatewaySecrets::missingMessage($missing), 'toast' => true];

                continue;
            }

            $unset = app(GatewayRegistry::class)->find($type)?->missingSettings($data) ?? [];

            if ($unset !== []) {
                $refusals[] = ['field' => $field, 'message' => __('gateway_settings_missing', ['keys' => GatewayActivation::labels($unset)]), 'toast' => true];

                continue;
            }

            // the users' gateway is opened only with a package (an amount of coins at a price) open inside it
            $row = GatewayActivation::usersRow($type);

            if ($row !== null && (int) $row->status !== 1 && GatewayActivation::openPackages((int) $row->id) === 0) {
                $refusals[] = ['field' => $field, 'message' => __('gateway_products_missing'), 'toast' => true];
            }
        }

        return $refusals;
    }

    public function ownsKey(string $key): bool
    {
        if (! SettingsGuard::isValidKey($key)) {
            return true;
        }

        $key = strtolower($key);

        if (GatewaySecrets::isSecret($key)) {
            return true;
        }

        // the switch of ANY gateway is the gateways' own, installed or not (a closed add-on keeps its switch row)
        foreach (array_unique(array_merge(GatewaySecrets::GATEWAY_TYPES, array_keys(app(GatewayRegistry::class)->all()))) as $type) {
            if ($key === "is_{$type}_active") {
                return true;
            }
        }

        return false;
    }

    public function keepsStoredOnBlank(string $key, mixed $value): bool
    {
        return GatewaySecrets::isSecret($key) && GatewaySecrets::isBlank($value);
    }

    public function saving(Setting $setting): void
    {
        $name = mb_strtolower(trim((string) $setting->key));

        // a blank write to an existing secret row leaves the stored value as it is, for every writer (panel savers, seeders, tinker)
        if (GatewaySecrets::isSecret($name) && ! ($setting->exists && ! $setting->isDirty('value'))) {
            $value = is_string($setting->value) ? trim($setting->value) : $setting->value;

            if ($setting->exists && ($value === null || $value === '' || $value === SettingsGuard::SECRET_PLACEHOLDER)) {
                $setting->value = $setting->getOriginal('value');

                return;
            }
        }

        foreach (app(GatewayRegistry::class)->all() as $driver) {
            $driver->guardSaving($setting);
        }
    }
}
