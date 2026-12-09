<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Support;

use App\Support\FeatureCalls;
use Encore\Admin\Grid;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\LengthAwarePaginator as Paginator;

/**
 * What the agencies ask about a BD (business developer). The question is optional: a server without a BD add-on has no BD, so
 * nothing is found, no BD earning is written and the reports have no BD tab. An add-on that holds BDs answers
 * the names below through FeatureCalls; the answer given when nobody did is the one written here.
 *
 * Names asked: bd.find, bd.exists, bd.labels, bd.picker_page, bd.record_host_earning,
 * bd.report_total, bd.report_grid.
 */
class AgencyBdAnswers
{
    public function find(int|string|null $id): ?object
    {
        return FeatureCalls::call('bd.find', null, $id);
    }

    public function exists(int|string|null $id): bool
    {
        return FeatureCalls::call('bd.exists', false, $id);
    }

    public function labels(int|string|null $id): array
    {
        return FeatureCalls::call('bd.labels', [], $id);
    }

    public function pickerPage(string|int|null $key, ?array $countryIds, int $page, int $perPage): LengthAwarePaginator
    {
        return FeatureCalls::call('bd.picker_page', new Paginator([], 0, max(1, $perPage), $page), $key, $countryIds, $page, $perPage);
    }

    public function recordHostEarning(array $row): void
    {
        FeatureCalls::call('bd.record_host_earning', null, $row);
    }

    public function reportTotal(): ?float
    {
        return FeatureCalls::call('bd.report_total', null);
    }

    public function reportGrid(): ?Grid
    {
        return FeatureCalls::call('bd.report_grid', null);
    }
}
