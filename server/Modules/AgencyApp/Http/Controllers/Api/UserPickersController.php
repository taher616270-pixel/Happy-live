<?php

namespace Modules\AgencyApp\Http\Controllers\Api;

use App\Admin\Support\AccountPickers;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Modules\AgencyApp\Services\AgencyUserSearch;

/** The panel's pickers that choose an agency owner or an agency (api/search/users3, agencies...). Moved as it was from the base UserController. */
class UserPickersController extends Controller
{
    private const PER_PAGE = 10;

    public function __construct(private readonly AgencyUserSearch $search) {}

    public function userAgency(Request $request)
    {
        $key = $request->q;
        $page = $request->get('page', 1);
        $users = $this->search->searchUserAgency($key, $page, self::PER_PAGE, AccountPickers::tenantAreaIds());

        return response()->json($users);
    }

    public function agencies(Request $request)
    {
        $key = $request->q;
        $page = $request->get('page', 1);
        $users = $this->search->searchInAgency($key, $page, self::PER_PAGE);

        return response()->json($users);
    }

    public function countryAgencies(Request $request)
    {
        $key = $request->q;
        $page = $request->get('page', 1);
        $countryIds = AccountPickers::scopedAreaIds($request->get('country_id'));

        $users = $this->search->countryAgencies($key, $page, self::PER_PAGE, $countryIds);

        return response()->json($users);
    }

    public function hostAgencies(Request $request)
    {
        $key = $request->q;
        $page = $request->get('page', 1);
        $users = $this->search->searchInHostAgency($key, $page, self::PER_PAGE);

        return response()->json($users);
    }

    public function userAgencyShipping(Request $request)
    {
        $key = $request->q;
        $page = $request->get('page', 1);
        $users = $this->search->searchUserAgencyShipping($key, $page, self::PER_PAGE, AccountPickers::tenantAreaIds());

        return response()->json($users);
    }
}
