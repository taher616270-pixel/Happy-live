<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Support;

use App\Support\FeatureCalls;
use Illuminate\Contracts\Pagination\LengthAwarePaginator as PaginatorContract;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;

/**
 * The host agencies belong to the agencies feature. This feature asks it through feature calls and answers for itself when that feature
 * is absent: no host agency to pick, none to open.
 */
final class HostAgencies
{
    public static function search(?string $key, int $page, int $perPage): PaginatorContract
    {
        $found = FeatureCalls::call('host_agencies.search', null, $key, $page, $perPage);

        return $found instanceof PaginatorContract ? $found : new LengthAwarePaginator([], 0, $perPage, $page);
    }

    public static function find(int $id): mixed
    {
        return FeatureCalls::call('host_agencies.find', null, $id);
    }

    public static function findActive(int|string|null $id): mixed
    {
        return FeatureCalls::call('host_agencies.find_active', null, $id);
    }

    /** the agency's card: the agencies feature's own when it answers, else the few plain fields of the row, never its contact details: any signed-in user can read any agency's card (never null: callers resolve() it) */
    public static function card(mixed $agency): JsonResource
    {
        // a charge agency's card is this feature's own (the same keys the agencies feature's card carries for it)
        if ($agency instanceof \Modules\PaymentGateways\Entities\ShippingAgency) {
            return new \Modules\PaymentGateways\Http\Resources\ChargeAgencyCardResource($agency);
        }
        $card = FeatureCalls::call('host_agencies.card', null, $agency);

        return $card instanceof JsonResource
            ? $card
            : new JsonResource(Arr::only($agency->attributesToArray(), ['id', 'name', 'image', 'status', 'is_frozen']));
    }

    public static function averageCoins(?\Closure $scope): float|int
    {
        return FeatureCalls::call('host_agencies.average_coins', 0, $scope);
    }
}
