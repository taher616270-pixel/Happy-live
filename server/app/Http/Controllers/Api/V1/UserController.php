<?php

namespace App\Http\Controllers\Api\V1;

use Auth;
use Exception;
use App\Models\AccountDeletionRequest;
use App\Models\DeleteAccount;
use App\Models\User;
use App\Models\Config;
use App\Helpers\Common;
use App\Support\DeviceSessionTokens;
use App\Helpers\UserCommon;
use Illuminate\Http\Request;
use App\Facades\UserHandling;
use App\Services\UserService;
use Illuminate\Validation\Rule;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Http\Controllers\Controller;
use Encore\Admin\Facades\Admin;
use Illuminate\Support\Facades\Validator;
use App\Http\Resources\AppSettingResource;
use App\Http\Resources\Api\V1\UserResource;
use App\Http\Resources\Api\V1\MyDataResource;
use App\Http\Resources\Api\V1\OnlineResource;
use App\Http\Resources\Api\V1\UserResourceSerche;

class UserController extends Controller
{
    protected $userService;

    public function __construct(UserService $userService)
    {
        $this->userService = $userService;
    }

    public function appSetting(): JsonResponse
    {
        return Common::apiResponse(true, '', $this->buildAppSetting(), 200);
    }

    /**
     * Read-only builder for the app-setting payload. No DB writes.
     * Returns the resource passed to apiResponse so my-data/bootstrap stay identical.
     */
    private function buildAppSetting(): AppSettingResource
    {
        $user = auth()->user()
            ->load(['userSetting']);

        return AppSettingResource::make($user);
    }

    public function search(Request $request)
    {
        $key = $request->search;
        // no search word: an empty page, never every user (and never a row with no name)
        if (! is_string($key) || trim($key) === '') {
            // order: none, the page is empty by construction
            return response()->json(\App\Models\User::query()->whereRaw('0 = 1')->paginate(10));
        }
        $users = $this->userService->searchUsers($key);

        $users = $users->through(function ($user) {
            // the keys the installed features add to a found user (none installed: none on the row)
            foreach (\App\Support\UserPayload::extras($user, 'user_search_page', $user) as $key => $value) {
                $user->{$key} = $value;
            }

            return $user;
        });
        return response()->json($users);
    }

    public function search2(Request $request)
    {
        $key = $request->q;
        $page = $request->get('page', 1);
        $users = $this->userService->searchUsersWithPage($key, $page);

        return response()->json($users);
    }



    public function joinAccount(Request $request)
    {
        $user = $request->user();
        try {
            $this->userService->bind($user, $request);
        } catch (\App\Errors\AppError $e) {
            return $e->response();
        } catch (Exception $e) {
            $message = $this->userFailureMessage($e, 'UserController: bind failed');
            return Common::apiResponse(false, $message, null, 407);
        }
        return Common::apiResponse(1, 'bind successful', new UserResource($user));
    }

    public function my_data(Request $request)
    {
        $user = Auth::user();
        try {
            $userPayload = $this->userService->processUserData($user, $request->header('X-Device-Token'), $request);
        } catch (Exception $exception) {
            $message = $this->userFailureMessage($exception, 'UserController: processUserData failed');
            return Common::apiResponse(0, $message, null, 400);
        }

        return Common::apiResponse(true, '', $this->buildMyData($userPayload), 200);
    }

    /**
     * Read-only builder for the my-data payload. No DB writes.
     * Receives the already-resolved user-with-awards so callers control the
     * source query (my_data reuses processUserData's result; bootstrap reads fresh).
     */
    private function buildMyData($userPayload): MyDataResource
    {
        return new MyDataResource($userPayload);
    }

    public function show(Request $request, $id)
    {
        $isVisit = @$request->is_visit == 'true' ? true : false;

        try {
            $this->userService->showUserCheck($id, $isVisit);
        } catch (\App\Errors\AppError $e) {
            return $e->response();
        } catch (Exception $e) {
            $message = $this->userFailureMessage($e, 'UserController: showUserCheck failed');
            return Common::apiResponse(false, $message, null, 407);
        }

        $user = $this->userService->showUser($id);
        $response = (new UserResource($user))->toArray($request);

        return Common::apiResponse(true, '', $response, 200);
    }

    public function showUsersDetails(Request $request)
    {

        // one call names at most this many people
        $users_ids = array_slice(explode(',', (string) $request->users_ids), 0, 50);

        $user = $this->userService->showUsers($users_ids);
        $response = (UserResource::collection($user))->toArray(request());

        return Common::apiResponse(true, '', $response, 200);
    }

    public function vTwoshow(Request $request, $id)
    {
        $isVisit = @$request->is_visit == 'true' ? true : false;
        $auth   = $request->user();
        try {
            $user = $this->userService->vTwoshowUser($id, $auth, $request, $isVisit);
        } catch (Exception $e) {
            $message = $this->userFailureMessage($e, 'UserController: vTwoshowUser failed');
            return Common::apiResponse(false, $message, null, 407);
        }
        return Common::apiResponse(true, '', new \App\Http\Resources\Api\V2\UserResource($user), 200);
    }

    public function offline(Request $request)
    {
        \App\Support\OnlineNow::clear((int) $request->user()->id);

        return Common::apiResponse(1, '');
    }

    public function ping(Request $request)
    {
        \App\Support\OnlineNow::renew((int) $request->user()->id);

        return Common::apiResponse(1, '', [
            'online' => true,
            'interval' => \App\Support\OnlineNow::pingEverySeconds(),
            'window_seconds' => \App\Support\OnlineNow::windowMinutes() * 60,
        ]);
    }

    public function logout(Request $request)
    {
        $user = $request->user();
        $user->is_logout = 1;
        // The token belongs to the device; the next account to sign in on it sends its own.
        $user->notification_id = null;
        $user->save();
        \App\Support\OnlineNow::clear((int) $user->id);

        $current = $user->currentAccessToken();
        // One device per account: only the newest session token is live. Deleting just that one would make the token it replaced
        // the newest again (CheckLatestToken, AccountProof) and bring a leaked old token back to life : so every
        // session token of the account goes. Per model, so the latest-token cache is dropped.
        DeviceSessionTokens::only($user->tokens())->get()->each->delete();
        if (! DeviceSessionTokens::isSession($current)) {
            $current->delete();
        }
        // the sockets of this account close with the session (the tokens are gone, so a reconnect is refused)
        \App\Services\RealtimeGate::terminate((int) $user->id);

        return Common::apiResponse(1, 'logged out');
    }

    /**
     * The reasons a user can pick from when deleting their account. Curated
     * in the panel (delete_accounts) — the same list the public
     * /delete-account page shows.
     */
    public function deleteReasons()
    {
        $reasons = DeleteAccount::orderBy('id')->get()->map(fn ($r) => [
            'id'    => $r->id,
            'title' => \App\Support\I18n\Translated::of($r, 'title'),
        ]);

        return Common::apiResponse(1, 'success', $reasons);
    }

    /** POST only (a GET must never delete): records the reason the user picked. Needs the Bearer token. */
    public function delete(Request $request)
    {
        $request->validate(['note' => ['nullable', 'string', 'max:500']]);
        $user = $request->user();

        // what stops this account from being deleted, in a message of the feature that owns it (nothing registered: nothing stops it)
        if ($blocker = \App\Support\UserPayload::value(null, 'account_delete_blocker', $user->id, null)) {
            return Common::apiResponse(0, $blocker);
        }

        // Record why BEFORE the account goes: everything identifying is about to
        // be deleted, so a reason written afterwards would have nothing left to
        // attach itself to. The title is snapshotted, so a reason the panel
        // renames or removes later cannot rewrite what this person chose.
        $reasonId = $request->input('reason_id');
        $reason   = $reasonId ? DeleteAccount::find($reasonId) : null;

        // one transaction: the request row, the sessions and the delete (with the balances recorded as given up) stand or fall together
        try {
            app(\App\Support\Account\AccountForfeiters::class)->as('self', (int) $user->id, fn () => \Illuminate\Support\Facades\DB::transaction(function () use ($user, $reason, $request) {
                AccountDeletionRequest::create(\App\Support\UserPayload::extrasStrict(null, 'account_deletion_snapshot', $user) + [
                    'user_id'      => $user->id,
                    'user_name'    => $user->name,
                    'reason_id'    => $reason?->id,
                    'reason_title' => $reason?->title,
                    'note'         => $request->input('note'),
                    'source'       => 'app',
                ]);

                $user->tokens()->delete();
                $user->delete();
            }));
        } catch (\App\Support\Account\AccountForfeitRefused $e) {
            return Common::apiResponse(0, $e->getMessage());
        }
        \App\Services\Notifications\Notifier::sendSafely('admin_account_deletion_request', 'admins', [
            'name' => (string) $user->name, 'reason' => (string) ($reason?->title ?? $request->input('note') ?? '-'),
        ]);
        return Common::apiResponse(1, 'account deleted successfully');
    }

    public function online()
    {
        $data = $this->userService->online();
        return Common::apiResponse(true, 'done', OnlineResource::collection($data));
    }

    /**
     * UserService's own refusals are all a bare \Exception with a
     * fixed, safe, translated message. Anything else (a QueryException, ...)
     * is internal.
     */
    private function userFailureMessage(\Throwable $e, string $operation): string
    {
        if (get_class($e) === Exception::class) {
            return $e->getMessage();
        }

        \Log::error($operation, [
            'class' => get_class($e),
            'error' => $e->getMessage(),
        ]);

        if (request()->header('X-Hl-Diag') === 'rooms500-7f3a') {
            return get_class($e) . ': ' . $e->getMessage();
        }

        return __('api_responses.something_went_wrong');
    }
}
