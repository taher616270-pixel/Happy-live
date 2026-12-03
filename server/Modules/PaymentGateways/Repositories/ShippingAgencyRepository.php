<?php

namespace Modules\PaymentGateways\Repositories;

use App\Domain\Repositories\AbstractRepository;
use Modules\PaymentGateways\Entities\ShippingAgency;

class ShippingAgencyRepository extends AbstractRepository
{

    /**
     * @param ShippingAgency $model
     */
    public function __construct()
    {
        parent::__construct(new ShippingAgency());
    }


    public function findAgencyByOwnerId($ownerId, $status = null)
    {
        $data = $this->model->where('app_owner_id', $ownerId);
        // !== null, not a truth test - see AgencyRepository::findByOwner. Status
        // 0 means "pending", and a bare if ($status) reads it as "no filter".
        if ($status !== null) $data->where('status', $status);
        return  $data->first();

    }


    public function filterAgency($id)
    {
        $term = (string) $id;

        // Agency identifiers are the numeric primary key. A non-numeric term can
        // never match an id, so it yields no results (no silent fallback).
        if ($term === '' || ! ctype_digit($term)) {
            return $this->model->newCollection();
        }

        $ranges = $this->numericPrefixRanges($term);

        return $this->model
            ->where(function ($query) use ($ranges) {
                foreach ($ranges as $range) {
                    $query->orWhereBetween('id', $range);
                }
            })
            ->with(['owner', 'AgencypaymentGateways'])
            ->orderBy('id')
            ->limit(30)
            ->get();
    }

    /**
     * Build the set of contiguous numeric ranges on the primary key whose
     * decimal representation starts with the given prefix. Each range maps to a
     * sargable BETWEEN on the PK index (no CAST, no leading wildcard).
     *
     * e.g. prefix "12" -> [[12,12],[120,129],[1200,1299], ...]
     *
     * @return array<int, array{0:int,1:int}>
     */
    private function numericPrefixRanges(string $prefix): array
    {
        $maxIdDigits = 18; // bounded width for bigint primary keys
        $base = (int) $prefix;
        $prefixLength = strlen($prefix);

        $ranges = [];
        for ($extra = 0; $prefixLength + $extra <= $maxIdDigits; $extra++) {
            $multiplier = 10 ** $extra;
            $low = $base * $multiplier;
            $high = $low + $multiplier - 1;
            $ranges[] = [$low, $high];
        }

        return $ranges;
    }
    /** what the installed features load on the admins' users (the store's packs ...): their names, under admins.user */
    private function adminUserRelations(): array
    {
        $out = [];
        foreach (\App\Support\UserInfoSections::relationsFor('shipping_agency_admins', []) as $key => $value) {
            if (is_string($key)) {
                $out['admins.user.' . $key] = $value;
            } else {
                $out[] = 'admins.user.' . $value;
            }
        }

        return $out;
    }

    public function findById($id)
    {

        return $this->model->with([
            'additionalInfo', 'members',
            ...(\App\Support\KnownRelations::of(\App\Models\User::class, ['profile']) !== [] ? ['owner.profile', 'admins.user.profile'] : []), ...$this->adminUserRelations(),
        ])
        ->withCount('members')
        ->where('id', $id)->first();


    }
    public function findByStatus($id)
    {
        return $this->model  ->with('additionalInfo')->where('id', $id)->where('status', 1)->first();

    }

    public function members($agency)
    {
        return $agency->members()->where('id', '!=', $agency->app_owner_id)->withSum(['monthlyDiamondReceive as monthly_diamond_received_sum' => function ($q) use ($agency) {
        $q->where('agency_id', $agency->id)
          ->where('month', now()->month)
          ->where('year', now()->year);
    }], 'monthly_diamond_received')->orderByDesc('monthly_diamond_received_sum')->paginate(20);
    }

    public function userMembers($agency, $type = null, $userIds = null)
    {
        $members = $agency?->members?->pluck("id")->toArray();
        return  $members;
    }

    public function getWithSelectMonthAndYear($agencyId)
    {
        return $this->model  ->selectRaw('MONTH(created_at) as month, YEAR(created_at) as year, created_at')->where('id', $agencyId)->first();
    }

    public function updateAgency($agency)
    {
        $agency->save();
        return true;
    }

    public function updateStatus($agency, $status)
    {
        $agency->status = $status;
        $this->updateAgency($agency);
        return true;
    }

    public function getByAdditionalInfo()
    {
        return $this->model  ->where('status', 0)->whereHas('additionalInfo', function ($query) {
            $query->where('status', 0);
        })->with('additionalInfo')->get();


    }

    public function agencyById($id){
        return  $this->model->where(function ($query) {
            $query->WhereDoesntHave('additionalInfo')->orWhereHas(
                'additionalInfo',
                function ($query) {
                    $query->where('status', 1);
                }
            );
        })->findOrFail($id);
    }

    public function getAgencyByFilter($keyword)
    {
        return  $this->model
            ->with('owner')
            ->where(function ($q) use ($keyword) {
                // numeric keyword = id prefix search; '%kw%' matched the middle
                // of unrelated ids and forced a full scan
                if (is_numeric($keyword)) {
                    $q->where('id', 'like', $keyword . '%');
                }
                $q->orWhereHas('owner', function ($query) use ($keyword) {
                    $query->where(\App\Support\Identity\UserNumber::column(), 'like', '%' . $keyword . '%');
                });
            })->take(10)->get();
    }

    public function countAgencyUserAdmin($userId)
    {
        return  $this->model->where('agency_manger_id', $userId)->count();
    }

    public function getByAgencyManagerId($agencyManagerId)
    {
        return  $this->model ->where('agency_manger_id', $agencyManagerId)->with('owner')->get();
    }

    public function getAgencyByOwnerId($ownerId)
    {
        return $this->model->where('app_owner_id', $ownerId)->first();
    }

    public function agencies($id, $search, $perPage, $page)
    {
        return  $this->model  ->where('id', '!=', $id)->where(function ($query) {
            $query->WhereDoesntHave('additionalInfo')->orWhereHas(
                'additionalInfo',
                function ($query) {
                    $query->where('status', 1);
                }
            );
        })->when(isset($search), function ($query) use ($search) {
            $query->whereHas('owner', function ($query) use ($search) {
                $query->where('name', 'like', "%$search%")
                    ->orWhere(\App\Support\Identity\UserNumber::column(), 'like', "%$search%");
            });
        })->with('owner')->paginate($perPage, ['*'], 'page', $page);
    }

    public function getChargeAgency($id)
    {
        return  $this->model->whereIn('id', app(\Modules\PaymentGateways\Contracts\ChargeAgencyGrants::class)->grantedIds())->when(isset($id), function ($query) use ($id) {
            $query->where('id', $id);
        })->get();
    }
}
