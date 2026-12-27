<?php

/** The agencies feature's AgencyDirectory (U4): what the base user screens and pickers used to read from Agency / Bd / ShippingAgency themselves; registered in AgencyAppServiceProvider::boot(). */

namespace Modules\AgencyApp\Services;

use Modules\AgencyApp\Contracts\AgencyDirectory;
use Modules\AgencyApp\Entities\Agency;
use Modules\PaymentGateways\Entities\ShippingAgency;
use App\Models\User;
use App\Support\Scope\PortalScope;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

final class EloquentAgencyDirectory implements AgencyDirectory
{
    public function ownedAgencyIdsQuery(PortalScope $scope): \Illuminate\Database\Query\Builder|\Illuminate\Database\Eloquent\Builder
    {
        return $scope->constrainOwned(Agency::query()->select('id'), 'bd_id');
    }

    public function agencyCard(User $user): string
    {
        $agency = $user->agency;

        return $agency ? app(\Modules\AgencyApp\Presenters\AgencyCardPresenter::class)->adminAgencyData($agency) : '';
    }

    public function ownsAgency(int $userId): bool
    {
        return Agency::where('app_owner_id', $userId)->exists();
    }

    public function liveType(int $agencyId): ?int
    {
        // the table, not the Agency model: that model only sees host agencies (HostAgencyScope)
        $type = \Illuminate\Support\Facades\DB::table('agencies')->where('id', $agencyId)->whereNull('deleted_at')->value('type');

        return $type === null ? null : (int) $type;
    }

    public function ownsChargeAgency(int $userId): bool
    {
        return \Illuminate\Support\Facades\DB::table('agencies')->where('type', 2)->where('app_owner_id', $userId)->whereNull('deleted_at')->exists();
    }

    public function isChargeAgent(User $user): bool
    {
        return app(\Modules\AgencyApp\Services\Agencies\ChargeAgents::class)->isChargeAgent($user);
    }

    public function withoutChargeAgents(\Illuminate\Database\Eloquent\Builder $users): \Illuminate\Database\Eloquent\Builder
    {
        return app(\Modules\AgencyApp\Services\Agencies\ChargeAgents::class)->exclude($users);
    }

    public function nextLadderDiamonds(int $diamonds): ?int
    {
        $next = app(\Modules\AgencyApp\Contracts\TargetLadder::class)->levelAbove($diamonds)?->diamonds;

        return $next === null ? null : (int) $next;
    }

    /**
     * Ownership is app_owner_id (AgencyObserver, Agency::owner()); the requestManger jobs are the managers. agency_manger_id used to
     * be read too, but owner decision 2026-09-18 (#100) makes that column a mirror of app_owner_id
     * (Modules\AgencyApp\Traits\AgencyManagerMirrorsOwner + chk_agencies_manager_is_owner), so a second read could only repeat the first, and
     * dropping it keeps a stale value on a not-yet-migrated client from showing anyone else's scores.
     */
    public function managedAgencyIds(int $userId): array
    {
        $owned = \Illuminate\Support\Facades\DB::table('agencies')
            ->whereNull('deleted_at')
            ->where('app_owner_id', $userId)
            ->pluck('id');

        $managed = \Illuminate\Support\Facades\DB::table('agency_user_jobs')
            ->where('user_id', $userId)
            ->where('type', 'requestManger')
            ->pluck('agency_id');

        return $owned->merge($managed)->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    public function bds(string|int|null $key, int $page, int $perPage): LengthAwarePaginator
    {
        return app(\Modules\AgencyApp\Support\AgencyBdAnswers::class)->pickerPage($key, null, $page, $perPage);
    }

    public function bdsInCountries(array $countryIds, string|int|null $key, int $page, int $perPage): LengthAwarePaginator
    {
        return app(\Modules\AgencyApp\Support\AgencyBdAnswers::class)->pickerPage($key, $countryIds, $page, $perPage);
    }

    public function shippingAgencies(string|int|null $key, int $page, int $perPage, array $countryIds = []): LengthAwarePaginator
    {
        return ShippingAgency::selectRaw('concat(name, " - ", id) as name, id')
            ->when($countryIds, fn ($q) => $q->whereIn('country_id', $countryIds))
            ->where(function ($query) use ($key) {
                $query->where('name', 'like', \App\Support\IdSearch::containsText($key))
                    ->orWhere('id', 'like', \App\Support\IdSearch::contains($key));
            })
            ->orderBy('id')
            ->paginate($perPage, ['*'], 'page', $page);
    }

    public function pageInCountries(array $countryIds, int $perPage, string $pageName, bool $withOwner = false, bool $newestFirst = true): LengthAwarePaginator
    {
        return Agency::query()
            ->whereIn('country_id', $countryIds)
            ->when($withOwner, fn ($q) => $q->with('owner.profile'))
            ->when($newestFirst, fn ($q) => $q->orderByDesc('id'))
            ->paginate($perPage, ['*'], $pageName);
    }

    public function hostAgencyById(int $id): ?\Illuminate\Database\Eloquent\Model
    {
        return Agency::query()->find($id);
    }

    public function agencyCardResource(\Illuminate\Database\Eloquent\Model $agency): \Illuminate\Http\Resources\Json\JsonResource
    {
        return new \Modules\AgencyApp\Transformers\Api\V1\AgencyResource($agency);
    }

    public function averageHostAgencyCoins(?\Closure $scope = null): ?float
    {
        $q = Agency::query();
        $scope && $scope($q);

        $avg = $q->avg('coins');

        return $avg === null ? null : (float) $avg;
    }

    public function hostAgencies(string|int|null $key, int $page, int $perPage): LengthAwarePaginator
    {
        return Agency::selectRaw('concat(name, " - ", id) as name, id')
            ->where(function ($query) use ($key) {
                $query->where('name', 'like', \App\Support\IdSearch::containsText($key))
                    ->orWhere('id', 'like', \App\Support\IdSearch::contains($key));
            })
            ->orderBy('id')
            ->paginate($perPage, ['*'], 'page', $page);
    }
}
