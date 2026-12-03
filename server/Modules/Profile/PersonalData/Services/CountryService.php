<?php

namespace Modules\Profile\PersonalData\Services;

use Modules\Profile\PersonalData\Entities\Country;
use Modules\Profile\PersonalData\Repositories\CountryRepository;


class CountryService
{
    public function __construct(
        private readonly CountryRepository $countryRepository,
    ) {}

    public function index()
    {
        // The registration list (GET auth/all-countries): a disabled country must vanish, so `status` is honored here.
        return Country::query()
            ->select('id', 'name', 'e_name', 'flag', 'iso', 'phone_code', 'translations')
            ->where('status', 1)
            ->orderByDesc('id')
            ->get()
            // the reader's language in `name` (and in the old `e_name` key), the whole map stays for the apps that pick a language themselves
            ->map(fn (Country $country) => array_merge($country->toArray(), [
                'name' => app(\Modules\Profile\PersonalData\Contracts\CountryCatalog::class)->nameOf($country),
                'e_name' => app(\Modules\Profile\PersonalData\Contracts\CountryCatalog::class)->nameOf($country),
            ]));
    }

    public function searchCountries($key, $page, $regionAccountId = null)
    {
        $perPage = 10;
        return $this->countryRepository->searchCountry($key, $page, $perPage, $regionAccountId);
    }

    public function changeRequest($data): true
    {
        $user = request()->user();

        $user->country_id = $data['country_id'];
        $user->save();

        return true;
    }
}
