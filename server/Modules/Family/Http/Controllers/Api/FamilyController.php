<?php

namespace Modules\Family\Http\Controllers\Api;

use Modules\Wallet\Support\InsufficientBalance;
use Modules\Family\Services\FamilyNotifications;
use App\Support\Errors\SafeRefusal;
use Exception;
use Modules\Family\Entities\Family;
use App\Helpers\Common;
use Modules\Family\Services\FamilyService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\Family\Http\Resources\V1\FamilyResource;
use Modules\Family\Http\Resources\V1\FamilyRankResource;
use Modules\Family\Http\Resources\V1\MembersUserResource;
use Modules\Family\Http\Resources\V1\NewFamilyUserResource;

class FamilyController extends Controller
{

    public function __construct(private FamilyService $familyServices)
    {
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function index(Request $request)
    {
        $search = $request->search;
        $data = $this->familyServices->getWithSearch($search);
        return Common::apiResponse(1, '', $data);
    }

    public function ranking(Request $request)
    {
        $time = $request->time;
        if (!$time) return Common::apiResponse(0, 'time is required', null, 422);
        try {
            $data =  $this->familyServices->ranking($time);
        } catch (Exception $e) {
            $message = $this->familyFailureMessage($e, 'FamilyController: ranking failed');
            return Common::apiResponse(0, $message, null, 422);
        }


        $data = FamilyRankResource::collection($data);
        return Common::apiResponse(1, '',$data);
    }



    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function store(Request $request)
    {
        $user = $request->user();

        // An unpriced feature is CLOSED, not free: a missing row, '', '0', a negative and a stray word are one state,
        // nobody has priced this, and that state refuses the purchase. The families-settings page and the Families
        // grid say so on the panel.
        //
        // The cast is needed: getConfig() hands back the raw configs string, and `$user->coin_balance < '250,000'` is
        // a STRING comparison in PHP 8 for a non-numeric right-hand side. is_numeric() rejects it first, and
        // everything after compares numbers.
        $family_price = Common::getConfig('family_price');
        if (!is_numeric($family_price) || (float) $family_price <= 0) {
            return Common::apiResponse(0, 'Not available now', null, 407);
        }
        $family_price = (float) $family_price;

        if ($user->coin_balance < $family_price) {
            return InsufficientBalance::response((int) $family_price, (int) $user->coin_balance);
        }


        try {
            $family =   $this->familyServices->create($user, $request, $family_price);


        } catch (\Modules\Wallet\Exceptions\NotInfMoneyException $e) {
            // The refusal the gate above cannot see: a balance that dropped
            // after it read $user->coin_balance.
            return InsufficientBalance::response($e->required, $e->available, $e->getMessage());
        } catch (\Exception $e) {

            // 422 belongs in $statusCode, not in $data: the app reads this endpoint as BaseResponse<int>, so a number
            // in `data` would be taken as a family id.
            $message = $e !== null ? $this->familyFailureMessage($e, 'FamilyController: store failed') : 'missing params';
            return Common::apiResponse(0, $message, null, 422);
        }
        FamilyNotifications::family($family, $user);

        return Common::apiResponse(1, 'created', ['id' => $family->id]);
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function show($id)
    {
        $family = $this->familyServices->show($id);
        if (!$family) return Common::apiResponse(0, 'not found', null, 404);
        return Common::apiResponse(1, '', new FamilyResource($family));
    }

    public function update(Request $request, $id)
    {
        $userId = $request->user()->id;
        try {
            $family = $this->familyServices->update($userId, $request, $id);
        } catch (Exception $e) {
            $message = $this->familyFailureMessage($e, 'FamilyController: update failed');
            return Common::apiResponse(0, $message, null, 422);
        }

        return Common::apiResponse(1, '', new FamilyResource($family));
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function destroy(Request $request, $id)
    {
        $user = $request->user();

        try {
            $this->familyServices->assertCanDelete($user, $id);
        } catch (\Exception $exception) {
            $message = $this->familyFailureMessage($exception, 'FamilyController: destroy failed');
            return Common::apiResponse(0, $message, null, 400);
        }

        DB::beginTransaction();
        try {

            [$family, $memberIds] = $this->familyServices->delete($user, $id);
            DB::commit();
            FamilyNotifications::familyDeleted($family, $memberIds);

            return Common::apiResponse(1, 'success', null, 200);
        } catch (\Exception $exception) {
            DB::rollBack();
            $message = $this->familyFailureMessage($exception, 'FamilyController: destroy failed');
            return Common::apiResponse(0, $message, null, 400);
        }
    }

    public function join(Request $request)
    {
        $user = $request->user();
        $familyId = $request->family_id;
        try {
            $family = $this->familyServices->join($user, $familyId);

            FamilyNotifications::requestJoinFamily($family, $user);

            return Common::apiResponse(1, __('joinSacses') . ' ' . $family->name);
        } catch (\Exception $e) {
            $message = $this->familyFailureMessage($e, 'FamilyController: join failed');
            return Common::apiResponse(0, $message, null, 400);
        }
    }

    public function req_list(Request $request)
    {
        $userId = $request->user()->id;

        try {
            $list = $this->familyServices->requestList($userId);
        } catch (\Exception $e) {
            $message = $this->familyFailureMessage($e, 'FamilyController: join failed');
            return Common::apiResponse(0, $message, null, 400);
        }
        $data = NewFamilyUserResource::collection($list);
        return Common::apiResponse(1, '', $data, 200);
    }

    public function RequestFamilyAction(Request $request)
    {
        $auth = Auth::user();

        DB::beginTransaction();
        try {

             $user = $this->familyServices->actionRequest($request, $auth);
             DB::commit();

            if ($request->status == 1){
                request()->family_status = 0;
                $resource = new MembersUserResource($user);
            }

            return Common::apiResponse(1, 'success', @$resource ?? null, 200);
        } catch (\Exception $exception) {
            DB::rollBack();
            $message = $this->familyFailureMessage($exception, 'FamilyController: RequestFamilyAction failed');
            return Common::apiResponse(0, $message, null, 400);
        }
    }

    public function changeFamilyUserType(Request $request)
    {
        if ($request->type == null || !$request->user_id || !$request->family_id || !in_array($request->type, [0, 1])) {
            return Common::apiResponse(0, __('invalid data'), null, 422);
        }
        try {
            [$family, $user] = $this->familyServices->familyUserType($request, $request->user());
        } catch (\Exception $exception) {
            $message = $this->familyFailureMessage($exception, 'FamilyController: changeFamilyUserType failed');
            return Common::apiResponse(0, $message, null, 400);
        }
        if ($request->type == 1) {
            FamilyNotifications::adminFamily($family, $user);
        }

        return Common::apiResponse(1, 'success', [], 200);
    }

    public function removeUser(Request $request)
    {
        if (!$request->family_id || !$request->user_id) return Common::apiResponse(0, 'missing params', null, 422);
        $authId = $request->user()->id;
        $userId = $request->user_id;

        try {

            [$family, $user] = $this->familyServices->removeUserFromFamily($userId, $request->family_id, $authId);

            FamilyNotifications::removeFamilyUser($family, $user);
            return Common::apiResponse(1, 'success', new FamilyResource(Family::find($family->id)), 200);
        } catch (\Exception $exception) {
            $message = $this->familyFailureMessage($exception, 'FamilyController: removeUser failed');
            return Common::apiResponse(0, $message, null, 400);
        }
    }

    public function getMembersList(Request $request)
    {
        // Validate family_id
        if (!$request->family_id) {
            return Common::apiResponse(0, 'missing params', null, 422);
        }

        try {
            [$owner, $admins, $members] = $this->familyServices->memberList($request->family_id);
        } catch (\Exception $exception) {
            $message = $this->familyFailureMessage($exception, 'FamilyController: getMembersList failed');
            return Common::apiResponse(0, $message, null, 400);
        }

        // the worn VIP icon (picture and shape) of everyone on the page in one read, never one per row
        \Modules\Family\Support\FamilyVipIcons::preload(collect([$owner->id])->merge($admins->pluck('id'))->merge($members->getCollection()->pluck('id')));

        request()->family_status = 2;
        $owner->family_id = $request->family_id;
        $membersUserResource = (new MembersUserResource($owner, $request->family_id))->toJson();

        // Set family_status for admins
        request()->family_status = 1;
        $anonymousResourceCollection = MembersUserResource::collection($admins)->additional([
            'family_id' => $request->family_id, // Pass family_id to the collection
        ])->toJson();

        // Set family_status for members
        request()->family_status = 0;
        $anonymousResourceCollection1 = MembersUserResource::collection($members)->additional([
            'family_id' => $request->family_id, // Pass family_id to the collection
        ])->toJson();

        // Prepare the response data
        $data = [
            'owner' => json_decode($membersUserResource),
            'admins' => json_decode($anonymousResourceCollection),
            'members' => json_decode($anonymousResourceCollection1),
        ];

        return Common::apiResponse(1, '', $data, 200);
    }

    public function exitFamily(Request $request)
    {
        $user = $request->user();
        try {
            $this->familyServices->exitMember($user);
        } catch (\Exception $e) {
            return Common::apiResponse(0, $this->familyFailureMessage($e, 'FamilyController: exitFamily failed'), null, 400);
        }
        return Common::apiResponse(1, 'done', null, 201);
    }

    /**
     * FamilyService's own refusals are all a bare \Exception with a
     * fixed, safe, translated message (NotInfMoneyException is handled
     * separately where it applies). Anything else (a QueryException, ...)
     * is internal.
     */
    private function familyFailureMessage(\Throwable $e, string $operation): string
    {
        if (($safe = SafeRefusal::message($e)) !== null) {
            return $safe;
        }

        \Log::error($operation, [
            'class' => get_class($e),
            'error' => $e->getMessage(),
        ]);

        return __('api_responses.something_went_wrong');
    }
}
