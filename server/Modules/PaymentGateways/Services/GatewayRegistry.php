<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Services;

use App\Services\AppFeatureService;
use Modules\PaymentGateways\Contracts\PaymentGatewayDriver;

/**
 * The gateways that are installed on this server, by payment_coins.type. Each add-on registers its driver from its provider:
 *
 *   $this->app->extend(GatewayRegistry::class, fn (GatewayRegistry $r) => $r->register(new StripeDriver()));
 *
 * The feature (CoinService, the package list, the settings rule) asks it and never names an add-on. A type nobody registered is
 * not a gateway on this server: buyCoins refuses it, as it always refused one it had no code for.
 */
final class GatewayRegistry
{
    /** @var array<string, PaymentGatewayDriver> */
    private array $drivers = [];

    public function register(PaymentGatewayDriver $driver): self
    {
        $type = $driver->type();
        if (isset($this->drivers[$type]) && $this->drivers[$type]->addon() !== $driver->addon()) {
            throw new \LogicException("payment gateway '{$type}' is already registered by '" . $this->drivers[$type]->addon() . "' (second registration by '" . $driver->addon() . "')");
        }
        $this->drivers[$type] = $driver;

        return $this;
    }

    /** the driver of this type whatever its switch says (settling and settings need it even when new purchases are closed) */
    public function find(?string $type): ?PaymentGatewayDriver
    {
        return $type === null ? null : ($this->drivers[$type] ?? null);
    }

    /** the driver a NEW purchase may use: installed and its switch open */
    public function open(?string $type): ?PaymentGatewayDriver
    {
        $driver = $this->find($type);

        return $driver !== null && AppFeatureService::isEnable($driver->addon()) ? $driver : null;
    }

    /** @return array<string, PaymentGatewayDriver> */
    public function all(): array
    {
        return $this->drivers;
    }

}
