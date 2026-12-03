<?php

namespace Modules\Profile\PersonalData\Http\Controllers;

use App\Errors\AppError;
use Modules\Profile\PersonalData\Contracts\CountryCatalog;
use Modules\Profile\PersonalData\Services\CountryMode;
use App\Helpers\Common;
use App\Http\Controllers\Controller;
use Modules\Profile\PersonalData\Entities\Country;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The signed-in user's own country: read it (with the suggestion to
 * pre-select when none is chosen yet) and set/change it.
 */
class MyCountryController extends Controller
{
    public function __construct(private CountryCatalog $catalog) {}

    /** GET me/country?region=EG */
    public function show(Request $request): JsonResponse
    {
        $user = $request->user();
        $current = $user->country_id ? $this->catalog->find((int) $user->country_id) : null;
        $mode = [
            'mode'     => CountryMode::current(),
            'required' => CountryMode::requiredFor($user),
            'editable' => ! CountryMode::lockedFor($user),
        ];

        // The suggestion is worked out only while nothing is chosen and is never stored; the phone sign-in offers its number through `phone.country_hint`, otherwise the device region decides.
        $suggested = $current ? null : $this->catalog->suggest(\App\Support\FeatureCalls::call('phone.country_hint', null, $user), app(\Modules\Profile\PersonalData\Services\IpCountry::class)->iso($request));

        return Common::apiResponse(1, '', [
            'country'   => $current ? $this->payload($current) : null,
            'suggested' => $suggested ? $this->payload($suggested) : null,
        ] + $mode);
    }

    /** PUT me/country {country_id} */
    public function update(Request $request): JsonResponse
    {
        if (CountryMode::lockedFor($request->user())) {
            return AppError::of('profile.country_locked')->response();
        }

        $data = $request->validate([
            'country_id' => ['required', 'integer', Rule::exists('countries', 'id')->where('status', 1)],
        ]);

        $request->user()->forceFill(['country_id' => (int) $data['country_id']])->save();

        return Common::apiResponse(1, __('Your country has been changed successfully'), [
            'country' => $this->payload($this->catalog->find((int) $data['country_id'])),
        ]);
    }

    private function payload(Country $country): array
    {
        return [
            'id'         => $country->id,
            'iso'        => $country->iso,
            'name'       => $this->catalog->nameOf($country),
            'flag'       => $country->flag,
            'phone_code' => $country->phone_code,
        ];
    }
}
