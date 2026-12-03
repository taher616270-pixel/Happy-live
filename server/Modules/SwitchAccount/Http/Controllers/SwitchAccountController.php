<?php

namespace Modules\SwitchAccount\Http\Controllers;

use Modules\SwitchAccount\Support\AccountHelper;
use Modules\SwitchAccount\Support\AccountProof;
use App\helper\TryCatchHelper;
use App\Models\User;
use App\Helpers\Common;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\SwitchAccount\Entities\UserAccount;
use Modules\SwitchAccount\Transformers\AccountResource;

class SwitchAccountController extends Controller
{


    public function add_account(Request $request)
    {
        $user = $request->user();

        if (!$request->token_new_account) {
            return Common::apiResponse(false, 'missing params', null, 422);
        }

        return TryCatchHelper::handle(function () use ($request, $user) {
            $otherUser = $this->getOtherUser($request);

            if ($otherUser->id == $user->id) {
                throw new \Exception('can not add yourself');
            }

            $userAccount = AccountHelper::linkAccountWithDevice(
                $user->id,
                $otherUser->id,
                $user->device_token
            );

            $accounts = $this->getAllAccounts($user->id);

            return [
                'current' => [
                    'image'      => \App\Support\Avatar::of($user),
                    'name'       => $user->name,
                    'key'        => $userAccount->key,
                    'expire'     => $userAccount->expire,
                    'can_switch' => false,
                ],
                'other' => AccountResource::collection($accounts),
            ];
        }, 200, 400);
    }
    /**
     * The accounts this one was linked with by POST /api/add-account (the caller held the other account's token).
     * Never read by device token: that value is the client's own claim (#149).
     */
    public function getAllAccounts($userId)
    {
        $accounts = UserAccount::query()
            ->where(function ($query) use ($userId) {
                $query->where('parent_user_id', $userId)
                    ->orWhere('child_user_id', $userId);
            })
            ->get();

        $userIds = $accounts->flatMap(function ($account) {
            return [$account->parent_user_id, $account->child_user_id];
        })->unique()->filter(function ($id) use ($userId) {
            return $id != $userId;
        })->values();

        return User::whereIn('id', $userIds)->get();
    }
    public function getOtherUser($request)
    {
        // only the other account's own live session token proves it is theirs (AccountProof): not a service token, not one
        // they have since replaced by signing in again
        $otherUser = app(AccountProof::class)->owner((string) $request->token_new_account);
        if ($otherUser === null) {
            throw new \Exception('user token not found');
        }

        return $otherUser;
    }

    public function switch_account(Request $request)
    {
        $user = $request->user();
        if (!$request->key) return Common::apiResponse(0, 'missing params', null, 422);
        if (!$request->token) return Common::apiResponse(0, 'token not valid', null, 422);
        $user_account = UserAccount::query()->where("key", $request->key)->first();
        if (!$user_account) return Common::apiResponse(0, 'missing params', null, 422);

        $currentUserId = $user->id;
        //        info('current user'.$currentUserId);
        //        info('parent id'.$user_account->parent_user_id);
        //        info('child id'.$user_account->child_user_id);
        if (
            $user_account->parent_user_id != $currentUserId &&
            $user_account->child_user_id != $currentUserId
        ) {
            return Common::apiResponse(0, __('forbidden'), null, 403);
        }

        $otherUser = $user_account->parent_user_id === $currentUserId
            ? $user_account->childUser
            : $user_account->parentUser;

        // a malformed token is simply not a valid one (no "|" once answered 500)
        $given = $request->token;
        $validToken = is_string($given) && substr_count($given, '|') === 1 && app(AccountProof::class)->proves($otherUser, $given);
        if (!$validToken) return Common::apiResponse(0, 'token not valid', null, 422);

        // The account switched INTO is the other side of the link this request
        // just proved it owns - never an id the caller supplies.
        //
        // It used to be `User::find($request->id)`, compared against nothing:
        // not the link, not $otherUser, not even checked for null. Linking two
        // accounts is self-service (POST /api/add-account), so any user could
        // link two of their own, pass their own valid key and token, and set
        // `id` to a stranger's - and be handed a live Sanctum token for that
        // stranger. The victim was even marked is_logout = 0, so the takeover
        // looked like an ordinary login in their own account.
        $new_account = $otherUser;

        // Switching mints a session for the OTHER account, which generalBan never looked at (it
        // judges the caller). A banned account must not be reachable by being switched into.
        $banGuard = app(\App\Services\BanGuard::class);
        if ($ban = $banGuard->activeLoginBan($new_account->uid, $request)) {
            return $banGuard->loginRefusal($ban);
        }

        $token = $new_account->createToken('api_token')->plainTextToken;
        $user->is_logout = 1;
        $user->save();
        $new_account->is_logout = 0;
        $new_account->save();
        $new_account->auth_token = $token;
        
        $data = [
            'id'            => $new_account->id,
            'is_first'      => @(bool)$new_account->is_first_login,
            'auth_token'    => $new_account->auth_token
        ];
        return Common::apiResponse(1, 'success', $data, 200);
    }

    public function myAccounts()
    {
        $user = \Auth::user();
        $currentUser = User::find($user->id);
        $total_unread_message = \App\Support\FeatureCalls::call('chat.unread_count', 0, (int) $user->id);

        $accounts = $this->getAllAccounts($user->id);
        $user_acount = UserAccount::query()->where(function ($q) use ($user) {
            $q->where("parent_user_id", $user->id)->orWhere("child_user_id", $user->id);
        })->first();

        $frame = $this->getFrame($currentUser);
        $data = [
            'current'           => [
                'image'         =>  \App\Support\Avatar::of($currentUser),
                'name'          =>  $currentUser->name,
                'uid'          => $currentUser->uid,
                'user_type'     => $currentUser->type_user,
                'sender_level'  => $currentUser->sender_level ?? 0,
                'received_level'  => $currentUser->received_level ?? 0,
                'unread_messages'  => $total_unread_message ?? 0,
                'key'           =>  $user_acount?->key,
                'expire'        =>  $user_acount?->expire,
                'can_switch'    =>  false,
                'vip' => \App\Support\FeatureCalls::call('vip.card', new \stdClass(), 'card', $currentUser),
                ...\App\Support\UserIdFields::fields($currentUser),
                'level' => AccountResource::levelImages($currentUser),
                'user_types' => $currentUser->user_types,
                'frame' => $frame,
                'frame_id' => $frame ? @$currentUser->dress_1 : 0,
                'country' => AccountResource::country($currentUser),
            ],
            'other'         => AccountResource::collection($accounts)
        ];
        return Common::apiResponse(1, 'success', $data, 200);
    }

    private function getFrame(User $user)
    {
        // the worn frame comes from the bag (a base without it answers the empty look)
        $worn = \App\Support\UserPayload::value($this, 'worn_look_v2', $user, ['frame' => ['img1' => '', 'img2' => ''], 'bubble' => ['show_img' => ''], 'intro' => ['img1' => '', 'img2' => '', 'image_type' => '']]);

        return $worn['frame']['img2'] ?: $worn['frame']['img1'];
    }

}
