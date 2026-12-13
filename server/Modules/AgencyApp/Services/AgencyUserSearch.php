<?php

namespace Modules\AgencyApp\Services;

use App\Contracts\AdminRecordScope;
use App\Models\AdminUser;
use App\Models\User;

/** The pickers the panel offers to make a user an agency owner, and the agencies themselves. Moved as it was from the base UserSearchRepository. */
class AgencyUserSearch
{
    public function searchUserAgency($key, $page, $perPage, array $countryIds = [])
    {

        return User::selectRaw('CONCAT(COALESCE(name, ""), " - ", '.\App\Support\Identity\UserNumber::column().') as name, id')
            ->where(\App\Admin\Support\AccountPickers::unflagged('agency_id'))
            ->where(\App\Admin\Support\AccountPickers::unflagged('is_bd'))->where(\App\Admin\Support\AccountPickers::unflagged('is_super_admin'))->where(\App\Admin\Support\AccountPickers::unflagged('is_sub_super_admin'))
            ->whereDoesntHave('hostAgency', function ($query) {
                $query->where('type', 1);
            })
            //            ->whereDoesntHave('shippingAgency')
            ->where(function ($query) use ($key) {
                $query->where('name', 'like', \App\Support\IdSearch::containsText($key))
                    ->orWhere(\App\Support\Identity\UserNumber::column(), 'like', \App\Support\IdSearch::contains($key))
                    ->orWhere('id', 'like', \App\Support\IdSearch::contains($key))->orWhereIn('id', \App\Support\Identity\IdentityMethods::resolve((string) $key))
                    ->orWhereIn('id', app(\App\Contracts\DisplayId::class)->userIdsMatching((string) $key));
            })
            // [] = no limit (the platform); a tenant portal passes its own countries, never an empty list (see AccountPickers::scopedAreaIds)
            ->when($countryIds, fn ($q) => $q->whereIn('country_id', $countryIds))
            ->orderBy('id')
            ->paginate($perPage, ['*'], 'page', $page);
    }

    public function searchInAgency($key, $page, $perPage)
    {
        return \Modules\AgencyApp\Support\AgencyDirectories::current()->shippingAgencies($key, (int) $page, (int) $perPage);
    }

    public function countryAgencies($key, $page, $perPage, array $countryIds = [])
    {
        return \Modules\AgencyApp\Support\AgencyDirectories::current()->shippingAgencies($key, (int) $page, (int) $perPage, $countryIds);
    }

    public function searchInHostAgency($key, $page, $perPage)
    {
        return \Modules\AgencyApp\Support\AgencyDirectories::current()->hostAgencies($key, (int) $page, (int) $perPage);
    }

    public function searchUserAgencyShipping($key, $page, $perPage, array $countryIds = [])
    {
        return User::selectRaw('concat(name, " - ", '.\App\Support\Identity\UserNumber::column().') as name, id')
            //            ->whereDoesntHave('shippingAgency', function ($query) {
            //                $query->where('type', 2)->where('deleted_at' , null);
            //            })
            ->whereDoesntHave('shippingAgency')
            ->where(\App\Admin\Support\AccountPickers::unflagged('is_bd'))->where(\App\Admin\Support\AccountPickers::unflagged('is_area_manager'))->where(\App\Admin\Support\AccountPickers::unflagged('sub_area_manger'))->where(\App\Admin\Support\AccountPickers::unflagged('is_super_admin'))->where(\App\Admin\Support\AccountPickers::unflagged('is_sub_super_admin'))
            ->where(function ($query) use ($key) {
                $query->where('name', 'like', \App\Support\IdSearch::containsText($key))
                    ->orWhere(\App\Support\Identity\UserNumber::column(), 'like', \App\Support\IdSearch::contains($key))
                    ->orWhere('id', 'like', \App\Support\IdSearch::contains($key))->orWhereIn('id', \App\Support\Identity\IdentityMethods::resolve((string) $key))
                    ->orWhereIn('id', app(\App\Contracts\DisplayId::class)->userIdsMatching((string) $key));
            })
            ->when($countryIds, fn ($q) => $q->whereIn('country_id', $countryIds))
            ->orderBy('id')
            ->paginate($perPage, ['*'], 'page', $page);
    }
}
