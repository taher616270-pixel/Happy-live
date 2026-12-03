<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Support;

use Illuminate\Support\Collection;

/** PORT-P10: a base without the charging feature. */
final class NullCoinPackageCatalog implements CoinPackageCatalog
{
    public function types(): array
    {
        return [];
    }

    public function titles(): array
    {
        return [];
    }

    public function gatewayRows(): Collection
    {
        return collect();
    }

    public function typeOf(int|string $id): ?string
    {
        return null;
    }

    public function setStatus(int|string $id, mixed $status): void
    {
    }
}
