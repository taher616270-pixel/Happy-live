<?php

namespace Modules\Profile\PersonalData\Services;

use Modules\Profile\PersonalData\Entities\Country;
use App\Models\User;
use App\Support\UserColumns;
use Illuminate\Http\Request;

/** What the app reports about where the user is on every presence ping (headers iso, lat, long): the coordinates and the country. */
class PresenceLocation
{
    public function apply(User $user, Request $request): void
    {
        $lat = $request->header('lat');
        $long = $request->header('long');
        $iso = $request->header('iso');

        $countryId = $user->country_id;

        if (!$countryId && !CountryMode::isAuto()) {
            if ($iso) {
                $country = Country::where('iso', strtoupper($iso))->first();
                if ($country) {
                    $countryId = $country->id;
                }
            }
        }

        // the coordinates are columns a feature adds to users (nearby search): a server without them keeps only the country
        if (UserColumns::has('lat') && UserColumns::has('long') && is_numeric($lat) && $lat >= -90 && $lat <= 90 && is_numeric($long) && $long >= -180 && $long <= 180) {
            User::whereId($user->id)->update([
                "lat"   => $lat,
                "long"  => $long,
            ]);
        }

        if ($countryId) {
            $user->update([
                "country_id"   => $countryId,
            ]);
        }
    }
}
