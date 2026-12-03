<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Support;

use App\Support\FeatureCalls;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\LengthAwarePaginator as Paginator;

/**
 * What the charge filters ask about BDs: a name or id search. Optional: without a BD add-on the page is empty. An add-on that holds
 * BDs answers bd.search through FeatureCalls.
 */
class ChargeBdAnswers
{
    public function search(string|int|null $key, int $page, int $perPage): LengthAwarePaginator
    {
        return FeatureCalls::call('bd.search', new Paginator([], 0, max(1, $perPage), $page), $key, $page, $perPage);
    }
}
