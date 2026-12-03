<?php

namespace Modules\Profile\PersonalData\Repositories;


use App\Domain\Repositories\AbstractRepository;
use Modules\Profile\PersonalData\Entities\Country;

class CountryRepository extends AbstractRepository
{


    /**
     * @param Model $model
     */
    public function __construct()
    {
        parent::__construct(new Country());
    }


    public function searchCountry($key, $page, $perPage, $regionAccountId = null)
    {
        // No account named = the signed-in caller's own scope; naming an account is judged fail-closed (areaCountriesV2: [0] for one with nothing to reach).
        $countriesIds = blank($regionAccountId) || (int) $regionAccountId === 0
            ? \App\Support\Scope\PortalScope::current()->areaIds()
            : app(\App\Contracts\AdminRecordScope::class)->scopedIdsFor($regionAccountId);

        // one name in the reader's language (it was "Arabic - English" in one string); found by any of the names
        $catalog = app(\Modules\Profile\PersonalData\Contracts\CountryCatalog::class);

        return $this->model
            ->query()
            ->select('id', 'name', 'e_name', 'translations')
            ->when(!empty($countriesIds), function ($q) use ($countriesIds) {
                $q->whereIn('id', $countriesIds);
            })
            ->where(function ($q) use ($key) {
                $q->where('name', 'like', "%{$key}%")
                    ->orWhere('e_name', 'like', "%{$key}%")
                    ->orWhereRaw('CAST(translations AS CHAR) like ?', ["%{$key}%"])
                    ->orWhere('id', 'like', "%{$key}%");
            })
            ->paginate($perPage, ['*'], 'page', $page)
            ->through(function (Country $country) use ($catalog) {
                $name = $catalog->nameOf($country);
                $country->setRawAttributes(['id' => $country->id, 'name' => $name], true);

                return $country;
            });
    }
}




