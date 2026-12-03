<?php

namespace Modules\Profile\PersonalData\Http\Controllers;

use Exception;
use App\Errors\AppError;
use App\Helpers\Common;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Http\JsonResponse;
use App\Http\Controllers\Controller;
use Modules\Profile\PersonalData\Services\CountryService;

class CountryController extends Controller
{

    public function __construct(private CountryService $countryService) {}

    public function index()
    {
        return $this->countryService->index();
    }

    public function searchCountries(Request $request)
    {
        $key = $request->q;
        $page = $request->get('page', 1);
        $regionAccountId = $request->regionAccountId;
        $countries = $this->countryService->searchCountries($key, $page, $regionAccountId);
        return response()->json($countries);
    }

    public function changeRequest(Request $request): JsonResponse
    {
        $data = $request->validate([
            // only enabled countries are selectable: countries.status gates every read and pick.
            'country_id' => ['required', 'integer', Rule::exists('countries', 'id')->where('status', 1)],
        ]);

        if (\Modules\Profile\PersonalData\Services\CountryMode::lockedFor($request->user())) return AppError::of('profile.country_locked')->response();
        if ($request->user()->country_id == $request->country_id) return AppError::of('profile.country_already_chosen')->response();
        try {
            $this->countryService->changeRequest($data);
        } catch (Exception $exception) {
            // ChangeRequest() throws nothing of its own: any exception here is internal.
            \Log::error('CountryController::changeRequest failed', ['error' => $exception->getMessage()]);
            return AppError::of('profile.country_change_failed')->response();
        }
        return Common::apiResponse(1, __('Your country has been changed successfully'), null, 200);
    }
}
