<?php

declare(strict_types=1);

namespace Modules\Banners\Support\NullPorts;

use Modules\Banners\Contracts\BannerMarketplace;
use Illuminate\Database\Eloquent\Model;
use RuntimeException;

/** a base without the banners feature: there are no banners to book, and nothing may be filed or paid for */
final class NullBannerMarketplace implements BannerMarketplace
{
    public function available(): bool
    {
        return false;
    }

    public function bannerModel(): Model
    {
        throw $this->closed();
    }

    public function requestModel(): Model
    {
        throw $this->closed();
    }

    public function scopeToCountry(object $query, int $countryId): void
    {
    }

    public function countryScope(int $countryId, array $bannerIds): array
    {
        return ['found' => 0, 'shared' => false];
    }

    public function deletionRefusal(string $ids): ?string
    {
        return null;
    }

    public function showInCountry(Model $banner, int $countryId, int $input, int $form): void
    {
        throw $this->closed();
    }

    public function durationRule(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail): void {
        };
    }

    public function file(int $bannerId, int $requesterId, string $requesterName, string $placement, int $hours, int $coinsPaid, string $payerType, int $payerId): int
    {
        throw $this->closed();
    }

    private function closed(): RuntimeException
    {
        return new RuntimeException('The banners feature is not installed.');
    }
}
