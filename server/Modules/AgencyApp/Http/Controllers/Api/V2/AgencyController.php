<?php

namespace Modules\AgencyApp\Http\Controllers\Api\V2;

use App\Support\Boundaries;
use Modules\AgencyApp\Transformers\JoinedAgencyResource;
use Cache;
use Modules\AgencyApp\Entities\Agency;
use App\Helpers\Common;
use Illuminate\Http\Request;
use Modules\AgencyApp\Entities\AgencyUserJob;
use Modules\AgencyApp\Entities\AgencyJoinRequest;
use Modules\AgencyApp\Services\Domain\AgencyService;
use App\Http\Controllers\Controller;
use Illuminate\Validation\ValidationException;
use Modules\AgencyApp\Transformers\Api\V1\AdminsAgencyResource;
use Modules\AgencyApp\Transformers\Api\V1\AgencyDetailsResource;
use Modules\AgencyApp\Transformers\Api\V1\AgencyJoinReqResource;
use Modules\AgencyApp\Transformers\Api\V1\AllDataAgencyResource;
use Modules\AgencyApp\Support\AgencyBdAccess;
use Modules\AgencyApp\Transformers\Api\V1\PublicAgencyResource;
use Modules\AgencyApp\Transformers\Api\V1\HistoryAgencyResource;
use Modules\AgencyApp\Transformers\Api\V1\MyDataForAgencyResource;
use Modules\AgencyApp\Transformers\Api\V1\MyDataForAgencyNewResource;
use Modules\Gifts\Support\GiftLedger\GiftLedger;
use Modules\AgencyApp\Traits\AuthorizesAgencyAccess;
use Modules\AgencyApp\Entities\UserTargetEarning;
use Carbon\Carbon;

class AgencyController extends Controller
{
    use \Modules\AgencyApp\Http\Controllers\Api\Concerns\AgencyFailureMessage;
    use AuthorizesAgencyAccess;

    protected $agencyService;

    public function __construct(AgencyService $agencyService)
    {
        $this->agencyService = $agencyService;
    }

    public function joinRequest(Request $request)
    {
        $app_feature = Cache::get('host_agency');
        if (!$app_feature) {
            throw new \Exception(__('Agency Feature is Disabled, Contact the administration'));
        }

        $user   = $request->user();
        if ($user->is_bd) return Common::apiResponse(false, 'You are BD, You can\'t join agency', null, 407);

        if (!$request->agency_id) return Common::apiResponse(0, __('api_responses.missing_params'), null, 422);

        try {
            $requests = $this->agencyService->joinAgency($user, $request);
        } catch (\Exception $exception) {
            $message = $this->agencyFailureMessage($exception, 'AgencyController: request failed');
            return Common::apiResponse(0, $message, null, 400);
        }

        return Common::apiResponse(1, __('agencyapp::api_responses.request_sent'), AgencyJoinReqResource::collection($requests));
    }

    public function view(Request $request)
    {
        $app_feature = Cache::get('host_agency');
        if (!$app_feature) {
            throw new \Exception(__('Agency Feature is Disabled, Contact the administration'));
        }
        $agencyId = request()->get('id', $request->user()->agency_id);

        // the page of an agency is open to every user (owner 11-20), but what is the agency's own - its phone, its target, its gifts, its admins and
        // members - is for those who belong to it: anybody else is given the public page, never a refusal
        if (!$this->belongsToAgency($request->user(), $agencyId) && !AgencyBdAccess::isBdOf($request->user(), $agencyId)) {
            try {
                $agency = $this->agencyService->find($agencyId);
            } catch (\Exception $exception) {
                return Common::apiResponse(0, $this->agencyFailureMessage($exception, 'AgencyController: request failed'), null, 400);
            }

            return Common::apiResponse(1, '', new PublicAgencyResource($agency));
        }

        $asked = $this->askedMonth($request);
        if ($asked === null) {
            return $this->monthRefused();
        }
        [$year, $month] = $asked;

        try {
            $agency = $this->agencyService->find($agencyId);

            $giftData = Cache::remember("agency_gifts_{$agencyId}_{$year}_{$month}", 600, function () use ($agencyId, $year, $month) {
                return $this->computeAgencyGiftData($agencyId, $year, $month);
            });
        } catch (\Exception $exception) {
            $message = $this->agencyFailureMessage($exception, 'AgencyController: request failed');
            return Common::apiResponse(0, $message, null, 400);
        }

        return Common::apiResponse(1, '', new AllDataAgencyResource($agency, $giftData));
    }

    public function agencyDetails($id, Request $request)
    {
        $app_feature = Cache::get('host_agency');
        if (!$app_feature) {
            return Common::apiResponse(0, __('Agency Feature is Disabled, Contact the administration'), null, 400);
        }

        if (!$this->belongsToAgency($request->user(), $id)) {
            return Common::apiResponse(0, __('agencyapp::api_responses.notAdmin'), null, 403);
        }

        $asked = $this->askedMonth($request);
        if ($asked === null) {
            return $this->monthRefused();
        }
        [$year, $month] = $asked;

        try {
            // Cache the agency model (relations only, no gift aggregates)
            $agency = Cache::remember("agency_details_v2_{$id}_{$year}_{$month}", 600, function () use ($id) {
                return $this->agencyService->find($id);
            });

            // Cache gift aggregations separately so they are always current
            $giftData = Cache::remember("agency_details_gifts_v2_{$id}_{$year}_{$month}", 600, function () use ($id, $year, $month) {
                return $this->computeAgencyDetailsGiftData($id, $year, $month);
            });
        } catch (\Exception $exception) {
            $message = $this->agencyFailureMessage($exception, 'AgencyController: request failed');
            return Common::apiResponse(0, $message, null, 400);
        }

        return Common::apiResponse(1, '', new AgencyDetailsResource($agency, $giftData));
    }

    public function history($id, Request $request)
    {
        $user = $request->user();
        $app_feature = Cache::get('host_agency');
        if (!$app_feature) {
            // throw new \Exception(__('Agency Feature is Disabled, Contact the administration'));

            return Common::apiResponse(0, __('Agency Feature is Disabled, Contact the administration'), null, 400);
        }

        if (!$this->belongsToAgency($user, $id)) {
            return Common::apiResponse(0, __('agencyapp::api_responses.notAdmin'), null, 403);
        }

        $asked = $this->askedMonth($request);
        if ($asked === null) {
            return $this->monthRefused();
        }
        [$year, $month] = $asked;

        try {
            // Cache for 10 minutes (600 seconds) as recommended by DevOps report
            // This fixes the 0.3s-6.5s latency issue for agencies/history/{id}
            // Cache key includes year/month since history changes monthly
            $cacheKey = "agency_history_v2_{$id}_{$year}_{$month}";

            $agency = Cache::remember($cacheKey, 600, function () use ($id) {
                return $this->agencyService->find($id);
            });

            request()->is_onwer_agency = ($user->id !=  $agency->app_owner_id);
        } catch (\Exception $exception) {
            $message = $this->agencyFailureMessage($exception, 'AgencyController: request failed');
            return Common::apiResponse(0, $message, null, 400);
        }
        return Common::apiResponse(1, '', (new HistoryAgencyResource($agency))->forMonth($year, $month));
    }

    /**
     * The agency's admin list, as shown on the visit-an-agency screen.
     *
     * Public to any authenticated caller: the same list, through the same
     * AdminsAgencyResource, is already handed out for every agency by
     * /api/agencies/filter. See AuthorizesAgencyAccess::agencyRosterIsPublic().
     */
    public function admin($id, Request $request)
    {
        if (!$this->agencyRosterIsPublic($id)) {
            return Common::apiResponse(0, __('agencyapp::api_responses.agency'), null, 404);
        }

        try {
            $agency = $this->agencyService->find($id);
        } catch (\Exception $exception) {
            $message = $this->agencyFailureMessage($exception, 'AgencyController: request failed');
            return Common::apiResponse(0, $message, null, 400);
        }
        return Common::apiResponse(1, '', AdminsAgencyResource::collection($agency->admins));
    }

    public function agencyTargetDetails($agencyId, Request $request)
    {
        $user = $request->user();

        // Every member's salary in dollars and the agency's share of it. The
        // owner's ruling: a host reads their own host centre, never the payroll
        // of the people sitting next to them. Managers only, and only for the
        // agency named in the URL.
        if (!$this->managesAgency($user, $agencyId)) {
            return Common::apiResponse(0, __('agencyapp::api_responses.notAdmin'), null, 403);
        }

        try {
            // Cache for 10 minutes (600 seconds) as recommended by DevOps report
            // This fixes the 1.0s-5.3s latency issue for agencies/target-details/{id}
            //
            // The payload is PERSONAL, not per-agency: agencyTarget() computes
            // newUserSalary($user->id), that user's live hours and that user's
            // profile block. Keyed on the agency alone, the first caller's own
            // numbers were served to every other caller for ten minutes. Page
            // is in the key for the same reason - page 2 was returning page 1.
            // year and month are whole numbers or the request is refused, before any query and before the cache key (11-21: they went
            // into a raw SQL string as the request wrote them)
            $asked = $this->askedMonth($request);
            $page = \Modules\AgencyApp\Support\TargetMonth::page($request->input('page'));
            if ($asked === null || $page === null) {
                return $this->monthRefused();
            }
            [$year, $month] = $asked;
            $cacheKey = "agency_target_{$agencyId}_{$user->id}_{$year}_{$month}_{$page}";

            $response = Cache::remember($cacheKey, 600, function () use ($agencyId, $user, $year, $month, $page) {
                return $this->agencyService->agencyTarget($agencyId, $user, $year, $month, $page);
            });
        } catch (\Exception $exception) {
            $message = $this->agencyFailureMessage($exception, 'AgencyController: request failed');
            return Common::apiResponse(0, $message, null, 400);
        }
        return Common::apiResponse(
            1,
            $response['message'],
            $response['data'],
            $response['status'],
            '',
            'users_target'
        );
    }

    /**
     * The agency's top gift receivers, as shown on the visit-an-agency screen.
     * Public for the same reason as admin() above - /api/agencies/filter
     * already publishes this leaderboard through ReceiverGiftLogResource.
     */
    public function star($id, Request $request)
    {
        if (!$this->agencyRosterIsPublic($id)) {
            return Common::apiResponse(0, __('agencyapp::api_responses.agency'), null, 404);
        }

        $asked = $this->askedMonth($request);
        $page = \Modules\AgencyApp\Support\TargetMonth::page($request->input('page'));
        if ($asked === null || $page === null) {
            return $this->monthRefused();
        }

        try {
            $data = $this->agencyService->stars($id, $asked[0], $asked[1], $page);
        } catch (\Exception $exception) {
            $message = $this->agencyFailureMessage($exception, 'AgencyController: request failed');
            return Common::apiResponse(0, $message, null, 400);
        }
        return Common::apiResponse(1, '',  app(\Modules\Gifts\Support\Gifts\GiftPresenter::class)->receivers($data), 200);
    }

    public function heroes($id, Request $request)
    {
        if (!$this->belongsToAgency($request->user(), $id)) {
            return Common::apiResponse(0, __('agencyapp::api_responses.notAdmin'), null, 403);
        }

        $asked = $this->askedMonth($request);
        $page = \Modules\AgencyApp\Support\TargetMonth::page($request->input('page'));
        if ($asked === null || $page === null) {
            return $this->monthRefused();
        }

        try {
            $data = $this->agencyService->heroes($id, $asked[0], $asked[1], $page);
        } catch (\Exception $exception) {
            $message = $this->agencyFailureMessage($exception, 'AgencyController: request failed');
            return Common::apiResponse(0, $message, null, 400);
        }
        return Common::apiResponse(1, '',  app(\Modules\Gifts\Support\Gifts\GiftPresenter::class)->senders($data), 200);
    }

    public function agencyMembers(Request $request)
    {
        $agencyId  = $request->user()->agency_id;
        $page      = (int) $request->get('page', 1);
        $perPage   = (int) $request->get('per_page', 20);
        try {
            $members = $this->agencyService->agencyMembers($agencyId, $page, $perPage);
        } catch (\Exception $exception) {
            $message = $this->agencyFailureMessage($exception, 'AgencyController: request failed');
            return Common::apiResponse(0, $message, null, 400);
        }

        return Common::apiResponse(1, '', MyDataForAgencyResource::collection($members), 200, \App\Services\Http\ApiResponseService::getPaginates($members));
    }

    public function show_request(Request $request)
    {
        $userId = $request->user()->id;

        try {
            $requestList = $this->agencyService->showRequests($userId);
        } catch (\Exception $exception) {
            $message = $this->agencyFailureMessage($exception, 'AgencyController: request failed');
            return Common::apiResponse(0, $message, null, 400);
        }
        return Common::apiResponse(1, '', MyDataForAgencyResource::collection($requestList));
    }

    public function Accept_request(Request $request)
    {
        $accept    = $request->accept;
        $owner     = $request->user();
        if (!$request->user_id || !isset($request->accept)) {
            return Common::apiResponse(0, 'missing params');
        }
        try {
            $this->agencyService->requestAction($owner, $request);
        } catch (\Exception $exception) {
            $message = $this->agencyFailureMessage($exception, 'AgencyController: request failed');
            return Common::apiResponse(0, $message, null, 400);
        }
        if ($accept === 0 || $accept === false) {

            return Common::apiResponse(1, 'joinfalse');
        } elseif ($accept === 1 || $accept === true) {
            return Common::apiResponse(1, 'joinSacsesAg');
        }
    }

    public function list_options_his(Request $request)
    {
        $agencyId      = $request->user()->agency_id;
        // Add the current month and year
        $monthsToInclude = $this->agencyService->listOption($agencyId);
        return Common::apiResponse(1, '', $monthsToInclude);
    }

    public function historyAgencySearch(Request $request)
    {
        // no month is the past-months view of historySearch: only a sent value that is not one is refused (Mariam 11-21)
        if (! \Modules\AgencyApp\Support\TargetMonth::sentAreMonths($request->input('year'), $request->input('month'))
            || \Modules\AgencyApp\Support\TargetMonth::page($request->input('page')) === null) {
            return $this->monthRefused();
        }
        $agencyId         = $request->user()->agency_id;
        $responseData = $this->agencyService->historySearch($agencyId, $request);
        return Common::apiResponse(1, '', $responseData);
    }

    public function update(Request $request, $id)
    {
        $app_feature = Cache::get('host_agency');
        if (!$app_feature) {
            throw new \Exception(__('Agency Feature is Disabled, Contact the administration'));
        }

        $userId = $request->user()->id;

        try {
            $agency = $this->agencyService->update($userId, $id, $request);

            // Clear agency cache after update (current month + gift aggregations)
            $year  = Carbon::now()->year;
            $month = Carbon::now()->month;
            Cache::forget("agency_details_v2_{$id}_{$year}_{$month}");
            Cache::forget("agency_history_v2_{$id}_{$year}_{$month}");
            Cache::forget("agency_details_gifts_v2_{$id}_{$year}_{$month}");
            Cache::forget("agency_gifts_{$id}_{$year}_{$month}");
        } catch (\Exception $e) {
            $message = $this->agencyFailureMessage($e, 'AgencyController: cache refresh failed');
            return Common::apiResponse(0, $message, null, 500);
        }

        return Common::apiResponse(1, __('agencyapp::api_responses.agency_updated'), new AllDataAgencyResource($agency));
    }

    public function make_user_handling_requests(Request $request)
    {
        $user = $request->user();
        $type = $request->type ?? null;
        $agency = $user->ownAgency;
        if (!$user->ownAgency)   return Common::apiResponse(0, __('agencyapp::api.agency_not_found'), []);

        //        try {
        $mass =  $this->agencyService->userHandlingRequest($request->user_id, $agency->id, $type);
        /*  } catch (ValidationException $exception){
            return Common::apiResponse(0, $exception->getMessage(), null, 422);
        } catch (\Exception $e) {
            return Common::apiResponse(0, $e->getMessage(), null, 500);
        }*/

        return Common::apiResponse(1, $mass, []);
    }

    public function showAgencyRequest(Request $request)
    {
        $user   = $request->user();
        $type = $request->type;

        $admin = AgencyUserJob::where('user_id', $user->id)->where('type', 'requestManger')->first();
        if ($admin) {
            $agency = Agency::where('id', $admin->agency_id)->first();
        } else {
            $agency = Agency::where('app_owner_id', $user->id)->first();
        }

        if (!$agency) {
            return Common::apiResponse(0, __('agencyapp::api_responses.notAdmin'));
        }

        $agency_id = $agency->id;
        $list_req = AgencyJoinRequest::where('agency_id', $agency_id)->whereHas('user')->orderByDesc('id');

        if ($type == "application") {
            $list_req1 = $list_req->where('status', 0)->with(['user.profile', 'user.country'])->paginate(10);
            $list_req = MyDataForAgencyNewResource::collection($list_req1, 'application');
        } elseif ($type == "record") {
            $list_req1 = $list_req->where('status', '!=', 0)->with(['user.profile', 'user.country', 'admin'])->paginate(10);
            $list_req = MyDataForAgencyNewResource::collection($list_req1, 'record');
        }

        if ($list_req) {
            return Common::apiResponse(1, '', $list_req, 200);
        }
        return Common::apiResponse(0, __('agencyapp::api.no_data'), []);
    }

    public function agenciesCharge(Request $request)
    {

        try {
            $agencies = $this->agencyService->allAgencyCharged($request->agency_id);
        } catch (\Exception $exception) {
            $message = $this->agencyFailureMessage($exception, 'AgencyController: request failed');
            return Common::apiResponse(0, $message, null, 400);
        }
        return Common::apiResponse(1, '',  AllDataAgencyResource::collection($agencies));
    }

    // public function showAgencyRequest(Request $request)
    // {
    //     $user = $request->user();
    //     $type = $request->type;

    //     // استدعاء الخدمة لمعالجة الطلب
    //     $data = $this->agencyService->showAgencyRequest($user, $type);
    //     return Common::apiResponse(1, '',$data);
    // }

    public function gitOldAgencies(Request $request)
    {
        $userId   = $request->user()->id;
        try {
            $agency = $this->agencyService->gitOldAgencies($userId);
        } catch (\Exception $exception) {
            $message = $this->agencyFailureMessage($exception, 'AgencyController: request failed');
            return Common::apiResponse(0, $message, null, 400);
        }
        return Common::apiResponse(1, '', JoinedAgencyResource::collection($agency));
    }

    public function allTargets(Request $request)
    {
        try {
            $targets = $this->agencyService->allTargets($request->user());
        } catch (\Exception $exception) {
            $message = $this->agencyFailureMessage($exception, 'AgencyController: request failed');
            return Common::apiResponse(0, $message, null, 400);
        }
        return Common::apiResponse(1, '', $targets);
    }

    // -------------------------------------------------------------------------
    // Private helpers: compute gift aggregations in the controller so they can
    // be cached independently and are never executed inside JsonResource::toArray
    // -------------------------------------------------------------------------

    /**
     * Gift data for AgencyDetailsResource (agencyDetails endpoint).
     *
     * Stars: top-3 receivers in the last 30 days (fix1 — was all-time, no date filter).
     * Heroes: top senders for the requested month/year.
     * Admins: first 3 admins (eager relation, no extra query needed via get()).
     */
    /**
     * The month a screen of the agency is asked for, from the query or the body alike (Mariam 11-21: a check of the query let a body value
     * through to a resource that read request()): whole numbers, or null. The app sends "2026 " / " 4"; TrimStrings has trimmed them.
     *
     * @return array{0:int,1:int}|null
     */
    private function askedMonth(Request $request): ?array
    {
        return \Modules\AgencyApp\Support\TargetMonth::of($request->input('year'), $request->input('month'));
    }

    private function monthRefused(): \Illuminate\Http\JsonResponse
    {
        return Common::apiResponse(0, __('validation.integer', ['attribute' => 'year / month / page']), null, 422);
    }

    private function computeAgencyDetailsGiftData(int $agencyId, int $year, int $month): array
    {
        $cutoff = Boundaries::startOfDate(Boundaries::today(now()->subDays(30)));

        $stars = \Modules\AgencyApp\Services\Agencies\HostGiftReads::board(GiftLedger::SIDE_RECEIVER, $agencyId, $cutoff, null, 3);        // last-30-days filter (fix1)
        $heroes = \Modules\AgencyApp\Services\Agencies\HostGiftReads::board(
            GiftLedger::SIDE_SENDER,
            $agencyId,
            Boundaries::startOfDate(sprintf('%04d-%02d-01', $year, $month)),
            Boundaries::window(Boundaries::MONTH, Boundaries::startOfDate(sprintf('%04d-%02d-01', $year, $month)))[1],
        );

        // Load admins here (3 rows) so the resource never touches the DB
        $admins = \Modules\AgencyApp\Entities\AgencyUserJob::where('agency_id', $agencyId)
            ->with('user.profile')
            ->take(3)
            ->get();

        return compact('stars', 'heroes', 'admins');
    }

    /**
     * Gift data for AllDataAgencyResource (view endpoint).
     *
     * Includes target calculation (UserTargetEarning + Target) and top-5 gift logs
     * for receivers/senders within the requested month/year (last-30-days window).
     */
    private function computeAgencyGiftData(int $agencyId, int $year, int $month): array
    {
        $cutoff = Boundaries::startOfDate(Boundaries::today(now()->subDays(30)));

        // Target calculation (moved from resource — fix2)
        $salaryTotal = UserTargetEarning::where('user_agency_id', $agencyId)->sum('agency_earning_usd');
        $minValue    = app(\Modules\AgencyApp\Contracts\TargetLadder::class)->lastUnderUsd($salaryTotal);
        $target      = ($minValue ? ($minValue->agency_share / 100) * $salaryTotal : 0);

        $stars = \Modules\AgencyApp\Services\Agencies\HostGiftReads::board(GiftLedger::SIDE_RECEIVER, $agencyId, $cutoff, null, 5);        // last-30-days filter (fix1)
        $heroes = \Modules\AgencyApp\Services\Agencies\HostGiftReads::board(GiftLedger::SIDE_SENDER, $agencyId, $cutoff, null, 5);        // last-30-days filter (fix1)

        return compact('target', 'stars', 'heroes');
    }

}
