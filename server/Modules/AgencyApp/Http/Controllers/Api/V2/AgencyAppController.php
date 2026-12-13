<?php

namespace Modules\AgencyApp\Http\Controllers\Api\V2;

use Exception;
use Carbon\Carbon;
use App\Models\User;
use Modules\AgencyApp\Entities\Agency;
use App\Helpers\Common;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\AgencyApp\Services\Domain\AgencyService;
use Modules\AgencyApp\Entities\AgencyWalletLog;
use Modules\AgencyApp\Transformers\WalletLogResource;
use Modules\AgencyApp\Transformers\AgencyWalletLogResource;
use Modules\Wallet\Entities\WalletLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Validator;
use App\Services\Notifications\Notifier;
use Modules\AgencyApp\Entities\AdditionalInfo;
use Modules\AgencyApp\Entities\AgencyUserJob;
use Modules\AgencyApp\Classes\Agencies\AgencyDataSearch;
use Modules\AgencyApp\Transformers\AgencyRequestResource;
use Modules\AgencyApp\Transformers\Api\V1\FilterAgencyResource;
use Modules\AgencyApp\Transformers\Api\V1\FilterAgencyManagerResource;
use Modules\AgencyApp\Traits\AuthorizesAgencyAccess;
use Modules\AgencyApp\Services\Earnings\HostEarningsService;
use Modules\AgencyApp\Services\Earnings\RegularTarget;
use Modules\AgencyApp\Services\Earnings\TargetEarningDistributionRatioMisconfigured;

class AgencyAppController extends Controller
{
    use \Modules\AgencyApp\Http\Controllers\Api\Concerns\AgencyFailureMessage;
    use AuthorizesAgencyAccess;

    protected $agencyService;

    public function __construct(AgencyService $agencyService)
    {
        $this->agencyService = $agencyService;
    }

    public function createAgency(Request $request)
    {
        $user = $request->user();
        // `salary` is what published APKs send (multipart); `target_earning` is the new name. The service keeps reading `salary`.
        if ($request->filled('target_earning')) {
            $request->merge(['salary' => $request->input('target_earning')]);
        }
        $validator = Validator::make($request->all(), [
            'name' => 'required',
            'phone' => 'required',
            'img' => 'nullable|mimes:jpg,jpeg,png',
            'email' => [
                'nullable',
                'email',
                function ($attribute, $value, $fail) {
                    if ($value && !str_contains($value, '@gmail.com')) {
                        $fail($attribute . __('agencyapp::api.gmail'));
                    }
                },
            ],
            'face_image' => 'required|mimes:jpg,jpeg,png',
            'back_image' => 'required|mimes:jpg,jpeg,png',
            'country' => 'nullable',
            'apps' => 'required',
            // additional_infos.salary is an INT (an applicant's answer in whole dollars, Salim 11-17): past it the insert failed with a 500
            'salary' => 'required|integer|max:2147483647',
            'host' => 'required|integer',
            'uid' => 'nullable|exists:users,uid',
            'video' => 'nullable|file|mimes:mp4,ogx,oga,ogv,ogg,webm'
        ]);

        if ($validator->fails()) {
            $errors = implode(',', $validator->errors()->all());
            // voice-room/meow-live-backend#197: 200 was never a status this
            // call could reach the client as (it landed in $data instead,
            // then $statusCode defaulted to 422 anyway since this is a
            // failure) - 422 is what every sibling validation failure in this
            // codebase already uses, and what the app's NetworkExceptions
            // switch reads the real message for.
            return Common::apiResponse(0, $errors, null, 422);
        }
        if ($user->is_bd) return Common::apiResponse(false, 'You are BD ,You can\'t create agency', null, 407);
        try {
            // create() inserts the agency row, then uploads three files, then
            // inserts additional_infos — and AgencyObserver::created() has
            // already moved the user into the agency and granted the milestone
            // before the first upload runs. A failure anywhere after that first
            // insert used to leave a live agency with no request behind it, and
            // its UNIQUE(app_owner_id, type) row then blocks the applicant from
            // ever applying again. One unit of work, or none of it.
            $agencyWithAdditionalInfo = DB::transaction(fn () => $this->agencyService->create($user->id, $request));
        } catch (\Illuminate\Database\QueryException $e) {
            // Everything this endpoint returns is shown to the applicant, and
            // AgencyService::create()'s own messages are written for them. A
            // QueryException's message is not: it is the entire failed INSERT —
            // table, column list, values and index name. Re-applying after a
            // cancelled request hits uq_agencies_app_owner_id_type and used to
            // hand the app that statement verbatim.
            Log::error('agency request could not be written', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);
            return Common::apiResponse(false, __('api_responses.something_went_wrong'), null, 407);
        } catch (Exception $e) {
            $message = $this->agencyFailureMessage($e, 'AgencyAppController: request failed');
            return Common::apiResponse(false, $message, null, 407);
        }

        $this->notifyStaffOfAgencyRequest($agencyWithAdditionalInfo);

        return Common::apiResponse(1, __("agencyapp::api_responses.created"), null,  200);
    }

    /**
     * The agency is committed before this runs, so a notification failure must
     * never be reported to the app as a failed request: the applicant sees
     * "failed", retries, and is turned away by the "you already applied" guard
     * in AgencyService::create() — stuck with a request they were told had
     * never happened.
     *
     * The staff are told on their bell (the event agencies.creation_request of slots.notification_types: its text on the templates page,
     * its type in each employee's notification settings), with the browser push queued on 'notification', which the shipped worker
     * consumes. It used to be a mail to the `gmail` setting. sendSafely: a failure is logged, and nothing in here gets to decide the
     * request's outcome.
     */
    private function notifyStaffOfAgencyRequest($agency): void
    {
        Notifier::sendSafely('agencies.creation_request', 'admins', [
            'user' => (string) ($agency->owner?->name ?? ''),
            'agency' => (string) ($agency->name ?? ''),
        ], ['data' => ['preview_url' => self::REQUEST_LINK, 'agency_id' => $agency->id ?? null]]);
    }

    /** the key the bell row stores to open the requests screen (AgencyAppServiceProvider registers its link) */
    public const REQUEST_LINK = 'agency_request';

    public function actionRequestAgency(Request $request)
    {
        if (!$this->isAppAdmin($request->user())) {
            return Common::apiResponse(0, __('agencyapp::api_responses.notAdmin'), null, 403);
        }
        try {
            $this->agencyService->actionRequestAgency($request);
        } catch (Exception $e) {
            $message = $this->agencyFailureMessage($e, 'AgencyAppController: request failed');
            return Common::apiResponse(false, $message, null, 407);
        }
        if ($request->status != 1) {
            return Common::apiResponse(1, 'deleted request', null,  200);
        } else {
            return Common::apiResponse(1, 'accept request', null,  200);
        }
    }

    public function allAgencyRequest(Request $request)
    {
        if (!$this->isAppAdmin($request->user())) {
            return Common::apiResponse(0, __('agencyapp::api_responses.notAdmin'), null, 403);
        }
        $agencies = $this->agencyService->allRequest();
        $agencies->loadMissing('owner');
        return Common::apiResponse(1, '', AgencyRequestResource::collection($agencies),  200);
    }

    public function agency_last_thirty_day(Request $request)
    {
        $userUid = \request('uid');
        if (!$userUid) return Common::apiResponse(0, 'missing parameters', []);
        $target = User::query()->searchByUid($userUid)->first();
        if (!$target) return Common::apiResponse(0, 'missing parameters', []);
        if (!$this->canViewUserReport($request->user(), $target)) {
            return Common::apiResponse(0, __('agencyapp::api_responses.notAdmin'), null, 403);
        }
        $data = $this->agencyService->historyLastThirtyDays($userUid);
        return Common::apiResponse(1, '', $data);
    }

    public function agency_total_reports(Request $request)
    {
        $agencyId  = \request('agency_id');
        if (!$agencyId) return Common::apiResponse(0, 'missing parameters', []);
        if (!$this->canAccessAgency($request->user(), (int) $agencyId)) {
            return Common::apiResponse(0, __('agencyapp::api_responses.notAdmin'), null, 403);
        }

        $data = $this->agencyService->agencyReport($agencyId);
        return Common::apiResponse(1, '', $data);
    }

    public function leave_agency(Request $request)
    {
        $user = $request->user();
        if (!$user->agency) return Common::apiResponse(0, __("agencyapp::api_responses.agency"), []);
        $agency = $user->agency;
        // owner 11-16: the host leaves by himself only where the admin chose it, whenever he likes (no day window)
        if (!\Modules\AgencyApp\Support\AgencyLeaveSettings::hostMayLeave()) {
            return Common::apiResponse(0, __(\Modules\AgencyApp\Support\AgencyLeaveSettings::ownerMayRemove()
                ? 'agencyapp::api_responses.host_leaves_through_the_owner'
                : 'agencyapp::api_responses.host_cannot_leave_agency'), []);
        }
        try {
            $this->agencyService->leaveAgency($user->id, $agency);
        } catch (Exception $e) {
            $message = $this->agencyFailureMessage($e, 'AgencyAppController: request failed');
            return Common::apiResponse(false, $message, null, 407);
        }
        return Common::apiResponse(1, __('agencyapp::api_responses.left_the_agency'), []);
    }

    public function historyDataAgency(Request $request)
    {
        $user = $request->user();
        if (!$user->agency_id || !$this->canAccessAgency($user, (int) $user->agency_id)) {
            return Common::apiResponse(0, __('agencyapp::api_responses.notAdmin'), null, 403);
        }
        // no month is the open period (AgencyDataSearch::isCurrentPeriod): only a sent value that is not one is refused
        if (! \Modules\AgencyApp\Support\TargetMonth::sentAreMonths($request->input('year'), $request->input('month'))
            || \Modules\AgencyApp\Support\TargetMonth::page($request->input('page')) === null) {
            return self::monthRefused();
        }
        $data = (new AgencyDataSearch())->fetchData($request);
        return Common::apiResponse(1, '', $data);
    }

    /**
     * Comprehensive wallet ledger: every dollar movement (incoming + outgoing)
     * for the authenticated user, straight from the single source of truth
     * (wallet_logs), so nothing is reconstructed from salary/charge tables.
     *
     * `relatedUser`, `relatedAgency` and `target` are eager-loaded so the
     * resource can name the counterpart without an N+1. All three hang off
     * `related_id`, and the resource picks the one `related_type` names —
     * `relatedAgency` is loaded because a transfer to a shipping agency stores
     * an `agencies.id` here, which used to be read back as a `users.id` and
     * named a stranger on the customer's screen (one client's wallet_logs).
     */
    public function walletLog(Request $request)
    {
        $logs = WalletLog::where('user_id', $request->user()->id)
            ->with(['relatedUser:id,name', 'relatedAgency:id,name', 'target:id,level'])
            ->orderByDesc('id')
            ->paginate(15);

        return Common::apiResponse(1, '', WalletLogResource::collection($logs), 200);
    }

    /**
     * The agency's OWN wallet ledger (Modules\AgencyApp\Entities\AgencyWalletLog) — separate
     * from the personal wallet-log above since the owner's commission now
     * lands in agency_wallets, not their personal wallet (owner 2026-08-31).
     *
     * The agency is resolved from the caller's OWNERSHIP only (their own
     * agency, or a delegated requestManger job) — never from request input,
     * so no one can read another agency's money movements by passing an id.
     *
     * `sourceUser`, `target`, `relatedUser` and `relatedAgency` are
     * eager-loaded so the resource can name the host and the counterpart
     * without an N+1; the latter three all hang off `related_id`, and the
     * resource reads whichever one matches the row's (type, operation).
     */
    public function agencyWalletLog(Request $request)
    {
        $agency = $this->ownedOrManagedAgency($request->user());
        if (!$agency) {
            return Common::apiResponse(0, __('agencyapp::api_responses.notAdmin'), null, 403);
        }

        $logs = AgencyWalletLog::where('agency_id', $agency->id)
            ->with(['sourceUser:id,name', 'target:id,level', 'relatedUser:id,name', 'relatedAgency:id,name'])
            ->orderByDesc('id')
            ->paginate(15);

        return Common::apiResponse(1, '', AgencyWalletLogResource::collection($logs), 200);
    }

    private function ownedOrManagedAgency($user): ?Agency
    {
        if (!$user) return null;
        if ($user->ownAgency) return $user->ownAgency;

        $managerJob = AgencyUserJob::where('user_id', $user->id)->where('type', 'requestManger')->first();
        return $managerJob ? Agency::find($managerJob->agency_id) : null;
    }

    public function make_user_handling_requests(Request $request)
    {
        $user = $request->user();
        $agency = $user->ownAgency;
        if (!$user->ownAgency)   return Common::apiResponse(0, __('agencyapp::api.agency_not_found'), []);
        try {
            $this->agencyService->handlingRequest($agency->id, $request->user_id);
        } catch (Exception $e) {
            $message = $this->agencyFailureMessage($e, 'AgencyAppController: request failed');
            return Common::apiResponse(false, $message, null, 407);
        }
        return Common::apiResponse(1, __('agencyapp::api.user_added_successfully'), []);
    }

    public function kick_of_agency(Request $request)
    {
        $user = $request->user();
        $kickOutStartPerDays = Common::getConfig('kick_out_less_than_day') ?? 5;
        $kickOutEndPerDays = Common::getConfig('kick_out_greater_than_day') ?? 10;

        // if (Carbon::now()->day < $kickOutStartPerDays || Carbon::now()->day > $kickOutEndPerDays) return Common::apiResponse(0,__('agencyapp::api.kickRole', ['startDay' => $kickOutStartPerDays, 'endDay' => $kickOutEndPerDays], ), []);
        if (!$request->user_id) return Common::apiResponse(0, 'missing_parameters', null, 404);
        $user_kicked = User::find($request->user_id);
        try {
            $this->agencyService->kickAgency($user, $request->user_id);
        } catch (Exception $e) {
            $message = $this->agencyFailureMessage($e, 'AgencyAppController: request failed');
            return Common::apiResponse(false, $message, null, 407);
        }
        return Common::apiResponse(1, __('agencyapp::api.user_removed_successfully'), []);
    }

    /** a year, month or page that is not one (Mariam 11-21): refused before any read */
    private static function monthRefused(): \Illuminate\Http\JsonResponse
    {
        return Common::apiResponse(0, __('validation.integer', ['attribute' => 'year / month / page']), null, 422);
    }

    public function agency_filter(Request $request)
    {
        $app_feature = Cache::get('host_agency');
        if (!$app_feature) {
            // Return 422 instead of throwing Exception to prevent error log pollution
            // when host_agency feature is intentionally disabled
            return Common::apiResponse(0, __('Agency Feature is Disabled, Contact the administration'), null, 422);
        }

        if (! \Modules\AgencyApp\Support\TargetMonth::sentAreMonths($request->input('year'), $request->input('month'))) {
            return self::monthRefused();
        }

        $keyword = $request->keyword;
        // a keyword is text: keyword[]= was a 500 (Mariam's review of 1.8.27)
        if ($keyword !== null && ! is_scalar($keyword)) {
            return Common::apiResponse(0, __('validation.string', ['attribute' => 'keyword']), null, 422);
        }
        [$agencies, $agencyManager] = $this->agencyService->filter($keyword);
        $data = [
            'agencies' => FilterAgencyResource::collection($agencies),
            'agency_masters' => FilterAgencyManagerResource::collection($agencyManager),
        ];
        // paginationKey: من غيره apiResponse مابيبصّش على الـpaginator جوّه
        // المصفوفة، فـ paginates كانت بترجع null دايمًا والتطبيق مايعرفش إن فيه
        // صفحة تانية. الريسورس بيفضل زي ما هو: collectResource بيعمل
        // setCollection على الـpaginator نفسه، فـ getCollection() بترجّع
        // FilterAgencyResource مش الموديلات الخام. (نفس نمط WalletController:29)
        return Common::apiResponse(1, '', $data, 200, null, 'agencies');
    }

    public function dailyReport()
    {
        if (! \Modules\AgencyApp\Support\TargetMonth::sentAreMonths(request()->input('year'), request()->input('month'))) {
            return self::monthRefused();
        }
        $user  = \Auth::user();
        $month = request()->month ?? now()->format('m');
        $year = request()->year ?? now()->year;
        // Agency is always the caller's CURRENT agency, from the token — never
        // client input. This endpoint only ever renders the authenticated
        // user's own report (no target-user param exists), and a host who
        // switched agencies must see the new one, not a stale/forged id.
        $agencyId = $user->agency_id;

        if (!$user instanceof User) return;
        $userId        = $user->id;

        // MADE READ-ONLY (voice-room/meow-live-backend#192): AgencyService::
        // dailyReport() reads user_target for the CURRENT window to answer
        // current_target/next_target/percentage_achieved, and on a
        // daily/sub-monthly agency target period that window resets every day
        // while users:update-salaries only sweeps every ten minutes. Dropping
        // the call entirely left AgencyHostCenterTargetPeriodTest red: a quiet
        // day's report showed yesterday's tier as "next", because no
        // user_target row existed yet for today's window. HostEarningsService
        // is now split (see there): updateProgressOnly() refreshes user_target
        // for this window ONLY - it never locks a salary row, never opens a
        // transaction, and never writes user_target_earnings, so this call cannot
        // move a single cent. calculateTarget() (the wallet-moving half) stays
        // on the sweep (users:update-salaries) and on the two callers that
        // fire on an explicit user action (UserController, UserService when a
        // host joins/changes agency), never on a plain read. The key below no
        // longer collides with UserController::user_statistic's, which
        // stopped writing on read in the same change.
        //
        // Shares its bucket with users:update-salaries (UserEarningsTrait) —
        // same {user}-{year}-{month} format for the anchor===null (current
        // period) case. HostEarningsService($user) with no month/year resolves
        // to the same Carbon::now() period the sweep resolves its bucket from,
        // so a key of its own let this call and the sweep both run on the same
        // host inside the same 30s window (adversarial review, 2026-09-20).
        // CORRECTED, second adversarial review 2026-09-23: this check used to
        // live INSIDE the Cache::add(...30s) block below, so it only ever ran
        // for the ONE request that won that 30-second dedup race - every
        // other request in that window (any concurrent host, or literally
        // every host for the 30 seconds right after users:update-salaries
        // sweeps them, since it shares this same cache-key bucket) fell
        // straight through to a plain 200 with whatever agencyService->
        // dailyReport() computed on top of a pass that never actually
        // priced anyone - a silent, all-zero report, not the 422 this
        // endpoint exists to return. Checked here, unconditionally, on every
        // request: resolveWeights() is a handful of settings reads with no
        // side effect, cheap enough to not need the dedup gate at all.
        //
        // TIERED ONLY. The weights price the tier ladder; under the unit
        // system HostEarningsService::calculateTarget() returns before it
        // reads them, so there is no silent all-zero pass to guard against -
        // and refusing here would hide the unit card, whose figures never
        // touch these settings, behind an error about ones that do not apply.
        if (! \App\Support\FeatureCalls::call('unit_targets.is_unit', false)) {
            try {
                (new RegularTarget())->resolveWeights();
            } catch (TargetEarningDistributionRatioMisconfigured $e) {
                Log::error('dailyReport: salary distribution ratio settings are misconfigured', [
                    'user_id' => $user->id,
                    'error' => $e->getMessage(),
                ]);

                return Common::apiResponse(0, __('earnings_distribution_ratio_misconfigured'), null, 422);
            }
        }

        try {
            $now = now();
            $cacheKey = "cache-data-mystore-{$user->id}-{$now->year}-{$now->month}";
            if (Cache::add($cacheKey, true, now()->addSeconds(30))) {
                try {
                    (new HostEarningsService($user))->updateProgressOnly();
                } catch (TargetEarningDistributionRatioMisconfigured $e) {
                    // Already reported above, before the dedup gate - reachable
                    // here too only if the settings changed between that check
                    // and this call, a race too narrow to be worth a second
                    // 422 for; the sweep will pick this host up on its own.
                    Log::error('dailyReport: salary distribution ratio settings are misconfigured', [
                        'user_id' => $user->id,
                        'error' => $e->getMessage(),
                    ]);
                }
            }
            $data = $this->agencyService->dailyReport($user, $month, $year, $agencyId);
        } catch (TargetEarningDistributionRatioMisconfigured $e) {
            Log::error('dailyReport: salary distribution ratio settings are misconfigured', ['user_id' => $user->id, 'error' => $e->getMessage()]);

            return Common::apiResponse(0, __('earnings_distribution_ratio_misconfigured'), null, 422);
        } catch (\Throwable $e) {
            // the whole exception (class, file, trace) goes to the log; the host gets a clear refusal, never a bare 500
            Log::error('dailyReport: the host report failed', ['user_id' => $user->id, 'agency_id' => $agencyId, 'month' => $month, 'year' => $year, 'exception' => $e]);

            return Common::apiResponse(false, $this->agencyFailureMessage($e, 'AgencyAppController: host report failed'), null, 407);
        }
        $data = empty($data) ? new \stdClass() : $data;
        return Common::apiResponse(true, 'success', $data);
    }

    public function cancel_request_createAgency(Request $request)
    {
        $user = $request->user();
        if ($request->agency_id) {
            $agency = Agency::where('id', $request->agency_id)->where('app_owner_id', $user->id)->first();
        } else {
            $agency = Agency::where('app_owner_id', $user->id)->latest()->first();
        }
        if (!$agency) return Common::apiResponse(0, __('not found request'), []);

        if ($agency->status != 0 && $agency->status != 3) return Common::apiResponse(0, __("not cancel request"), []);
        if ($agency->status == 3) return Common::apiResponse(0, __('you already canceled'), []);

        // There is deliberately no time limit on cancelling.
        //
        // The code used to carry a 24-hour window, but its condition compared
        // created_at against created_at + 24h - false for every row that has
        // ever existed - so the window was never once enforced. Repairing the
        // condition would have started restricting people who had never been
        // restricted, and would have left anyone whose agency simply never
        // answered stuck: unable to cancel, and unable to apply anywhere else.
        //
        // Owner, 2026-09-07: "خليه يلغيه براحته مش كل 24 ساعة". The guard and
        // its message are removed rather than left as code that looks like a
        // rule and is not one.

        // The delete used to commit on its own and the request row was moved to
        // "cancelled" after it. When the second write did not happen the agency
        // was gone while additional_infos still read status 0, so
        // agency-request-info answered "you may apply" and the new application
        // then hit the UNIQUE(app_owner_id, type) row the soft-delete leaves
        // behind -- the applicant locked out of the thing they just cancelled.
        DB::transaction(function () use ($agency) {
            $agency->delete();
            AdditionalInfo::where('agency_id', $agency->id)->update(['status' => 3]);
        });

        return Common::apiResponse(1, __("The request has been successfully cancelled"), []);
    }

    public function agency_request_info(Request $request)
    {
        $user = $request->user();
        $additional = AdditionalInfo::where('owner_id', $user->id)->latest()->first();
        $can_make_request = true;
        $can_cancel_request = false;

        if ($additional) {
            if ($additional->status == 0 || $additional->status == 1) {
                $can_make_request = false;
            }

            // A pending request can be cancelled at any age (owner, 2026-09-07).
            // This must agree with cancel_request_createAgency() exactly - a
            // button offered for a request that endpoint would refuse is worse
            // than no button.
            if ($additional->status == 0) {
                $can_cancel_request = true;
            }
        }
        $chekAgency = Agency::where("app_owner_id", $user->id)->first();
        if ($chekAgency) {
            $can_make_request = false;
        }
        $data = [
            'can_make_request' => $can_make_request,
            'can_cancel_request' => $can_cancel_request,
        ];
        return Common::apiResponse(1, '', $data);
    }

    private function canAccessAgency($user, int $agencyId): bool
    {
        return $this->managesAgency($user, $agencyId);
    }

    private function canViewUserReport($user, $target): bool
    {
        if (!$user) return false;
        if ($this->isAppAdmin($user)) return true;
        if ((int) $user->id === (int) $target->id) return true;
        if (!$target->agency_id) return false;
        return $this->canAccessAgency($user, (int) $target->agency_id);
    }

}
