<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Support;

use Modules\PaymentGateways\Entities\Coin;
use Modules\Wallet\Entities\CoinLog;
use App\Models\Setting;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Modules\PaymentGateways\Contracts\PaymentGatewayDriver;

/** Defaults for a gateway that only settles: it is always offered, starts nothing through buyCoins, needs no secret and guards no setting. */
abstract class GatewayDriver implements PaymentGatewayDriver
{
    public function offered(): bool
    {
        return true;
    }

    public function begin(Request $request, Coin $coin, CoinLog $order, Model $payer): mixed
    {
        return null;
    }

    public function requiredSecrets(): array
    {
        return [];
    }

    public function missingSettings(array $posted): array
    {
        return [];
    }

    public function normalizeSettings(array $data): array
    {
        return $data;
    }

    public function settingsRefusal(array $data): ?string
    {
        return null;
    }

    public function guardSaving(Setting $setting): void
    {
    }

    public function settingsToConfig(array $settings): array
    {
        return [];
    }

    public function secretConfig(): array
    {
        return [];
    }

    public function secretFromEnv(string $key): ?string
    {
        return null;
    }
}
