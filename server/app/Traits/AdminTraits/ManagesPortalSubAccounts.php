<?php

namespace App\Traits\AdminTraits;

use App\Admin\Fields\Password;
use App\Helpers\Common;
use App\Models\Admin;
use App\Models\User;
use App\Support\BatchIds;
use App\Support\Ids;
use App\Support\LinkedAppUser;
use Encore\Admin\Auth\Permission;
use Encore\Admin\Facades\Admin as AdminFacade;
use Encore\Admin\Form;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Redirect;

/**
 * The write side of the "sub accounts" screen (auth-users) of the scoped portals - what the portals' sub-accounts
 * classes did twice: store / update / destroy, the form's app-user select, and the two AJAX endpoints of the
 * edit modal (show-sub-… / update-sub-…). Every portal page behaves the same, so each of these has ONE
 * behaviour here:
 *
 *  - store / update: a redirect the form answered is passed through; anything else is "saved" - toastr and back;
 *  - destroy: the batch path for both portals - every id of the batch is checked (permission, the portal's own sub accounts,
 *    never the platform account or an admin/developer) BEFORE anything is deleted, so a batch is all-or-nothing - and the user that was
 *    linked to a deleted account stops being a sub manager. The delete is soft and goes through the Admin model (its deleting hook
 *    protects the owner account). One JSON answer: {status, success, message} (status is what the grid's own delete button reads).
 *
 * What differs between the portals is only data, answered by three small hooks: the model of a sub account, the flag a linked app
 * user gets while linked, and the areas that user may live in.
 */
trait ManagesPortalSubAccounts
{
    /** @return class-string<\Illuminate\Database\Eloquent\Model> the portal's sub-account model (the feature's own) */
    abstract protected function subAccountModel(): string;

    /** the users column set to 1 for the app user linked to a sub account (the flag the feature keeps on users) */
    abstract protected function subAccountSeatFlag(): string;

    /** @return int[] the areas an app user must live in to be linked to this portal (never empty-means-all: [] refuses everybody) */
    abstract protected function subAccountSeatAreas(int $scopeRoot): array;

    /** the AJAX search the form's app-user select reads (a URL of the panel's API) */
    abstract protected function subAccountUserSearchUrl(): string;

    /** the validation rule that decides whether an app user may be linked to this portal (the portal's own feature answers it) */
    abstract protected function subAccountSeatRule(array $areas, ?int $current, string $messageKey): \Illuminate\Contracts\Validation\Rule;

    public function store()
    {
        $result = parent::store();

        if ($result instanceof RedirectResponse) {
            return $result;
        }

        admin_toastr(__('Save succeeded !'), 'success');

        return redirect()->back();
    }

    public function update($id)
    {
        if (! AdminFacade::user()->can('*')) {
            Permission::check('edit-' . $this->permission_name);
        }

        // Critical fix: this used to run before any permission or scope check - an unscoped
        // Admin::query()->findOrFail($id) and a session wipe that ran unconditionally let any portal actor force-logout, and one
        // holding only edit-auth-users rewrite the password of, ANY admin_users row (id=1 included). Permission::check() runs
        // first (it exits the process when denied, through Pjax), and then the row must be one of THIS portal's sub accounts
        //  and not the platform account or an admin.
        $user = Admin::query()
            ->where('parent_id', $this->requireScopeRootId())
            ->where('type', $this->subAdminType())
            ->whereDoesntHave('roles', fn ($q) => $q->whereIn('slug', \App\Http\Middleware\AuthenticateWeb::ownerRoleSlugs()))
            ->find($id);

        abort_if($user === null, 404, __('User not found'));

        if ($user->isPlatformAdmin()) {
            abort(403, __('admin cant be edited'));
        }

        if (Password::changes(request('password'), $user->password) || mb_strtolower(trim((string) request('email'))) !== (string) $user->email) {
            DB::table('admin_users')->where('id', $user->id)->update(['remember_token' => null]);
            DB::table('sessions')->where('user_id', $user->id)->delete();
        }

        $result = parent::update($id);

        // the real read path (HasPermissions::cachedPermissions()) keys off a versioned entry: the canonical helper clears it
        Admin::forgetCachedPermissionsFor($id);

        if ($result instanceof RedirectResponse) {
            return $result;
        }

        return redirect()->back();
    }

    public function destroy($id)
    {
        // The vendor gets the canonical batch, never the raw string.
        $id = BatchIds::normalize($id);

        // abort(403), not Permission::check(): that one exits the process inside Pjax, which no test (and no JSON caller) can survive
        $actor = AdminFacade::user();
        abort_unless($actor && ($actor->can('*') || $actor->can('delete-' . $this->permission_name)), 403, trans('admin.deny'));

        // An internal database failure must not reach the admin (it names tables); the abort()s of the batch are HttpExceptions and pass through
        try {
            return $this->destroyBatch($id);
        } catch (\Illuminate\Database\QueryException $e) {
            \Log::error('Error in AdminUserController destroy method', \App\Support\FailureForLog::of($e));

            return response()->json(['status' => false, 'success' => false, 'message' => __('api_responses.something_went_wrong')], 500);
        }
    }

    private function destroyBatch(string $id)
    {
        $batch = BatchIds::split($id);
        abort_if($batch === [], 404, __('User not found'));

        // every id is judged before any is written: a batch is deleted whole or not at all
        $ids = [];
        foreach ($batch as $one) {
            // find() + abort(), not findOrFail(): the model-not-found message names the model and the id
            $user = Admin::query()
                ->where('parent_id', $this->requireScopeRootId())
                ->where('type', $this->subAdminType())
                ->whereDoesntHave('roles', fn ($q) => $q->whereIn('slug', \App\Http\Middleware\AuthenticateWeb::ownerRoleSlugs()))
                ->find($one);

            abort_if($user === null, 404, __('User not found'));

            if ($user->isPlatformAdmin()) {
                \Log::warning('Attempted to delete admin/developer user', ['user_id' => $one]);

                return response()->json(['status' => false, 'success' => false, 'message' => __('admin cant be deleted')]);
            }

            $ids[] = (int) $user->id;
        }

        // The delete is SOFT, and it goes through the Admin model (sub-accounts are never hard-deleted): its `deleting` hook is the
        // owner-account protection and the audit of the entities the account managed, and the row stays for whoever has to look at it.
        // Never the vendor parent::destroy() - that deletes through Encore's own model, hard, and skips the hook. product decision:
        // an Entity is a permanent entity, never deleted - only left ownerless; nothing here touches the entities this sub
        // account owns (owner_id is simply left pointing at a deleted admin_users row). The users that were linked to these accounts stop
        // being sub managers, in the same transaction as the deletes: a failure rolls the whole batch back.
        $this->deleteSubAccounts($ids);

        return response()->json(['status' => true, 'success' => true, 'message' => __('Deleted successfully')]);
    }

    /**
     * The rows are read AGAIN under a lock inside the transaction: two concurrent deletes of the same id must not both succeed (the second
     * finds the row already deleted - the soft-delete scope hides it - and skips it, so the audit row of the model's deleting hook is
     * written once).
     *
     * @param  int[]  $ids  ids already judged to be this portal's own sub accounts
     */
    protected function deleteSubAccounts(array $ids): void
    {
        DB::transaction(function () use ($ids) {
            $flag = $this->subAccountSeatFlag();

            foreach (Admin::query()->whereIn('id', $ids)->lockForUpdate()->get() as $user) {
                $this->releaseSeatOf($user, $flag);

                $user->delete();
            }
        });
    }

    /**
     * The app user linked to a deleted sub account stops being a sub manager - when the link is real: app_id is a string column, and
     * MySQL reads '0971101' / '971101.0' / '+971101' as the number 971101, so only a canonical id (what the unique index and the form
     * guarantee) names a holder, and a holder another live account still names keeps its flag.
     */
    private function releaseSeatOf(Admin $user, string $flag): void
    {
        $holderId = Ids::one($user->app_id);

        if ($holderId === null || (string) $holderId !== (string) $user->app_id) {
            return;
        }

        if (Admin::query()->where('app_id', (string) $holderId)->whereKeyNot($user->id)->exists()) {
            return;
        }

        $holder = User::find($holderId);

        if ($holder) {
            $holder->{$flag} = 0;
            $holder->save();
        }
    }

    public function form()
    {
        $form = parent::form();

        // computed here: Encore binds a field's rule closure to the FIELD, where this screen's methods are not
        $seatAreas = $this->subAccountSeatAreas($this->requireScopeRootId()) ?: [-1];
        // a bound copy of the method: Encore rebinds the rules closure below to the field, and this one must keep answering for the portal
        $seatRule = \Closure::fromCallable([$this, 'subAccountSeatRule']);

        $form->select('app_id', __('validation.select_user'))->options(function ($value) {
            $ops2 = [];
            foreach (User::where('id', $value)->get() as $user) {
                $ops2[$user->id] = $user->uid . '_' . $user->name;
            }

            return $ops2;
        })->ajax($this->subAccountUserSearchUrl(), 'id', 'name')->rules(function ($form) use ($seatAreas, $seatRule) {
            // app_id is a string column with a UNIQUE index that does not see '0971101' and '971101' as the same user, while every
            // later read of it does: the form accepts a canonical id of a user that exists and that this portal may link, or nothing
            $current = $form->isCreating() ? null : Ids::one($form->model()?->app_id);

            return [
                'required', 'bail',
                $seatRule($seatAreas, $current, 'This user cannot be linked to this account'),
                'exists:users,id',
            ];
        });

        $form->saved(function (Form $form) {
            if ($form->model()->id) {
                Admin::forgetCachedPermissionsFor($form->model()->id);
            }
        });

        return $form;
    }

    public function showSubAccount($id)
    {
        $scopeRoot = $this->requireScopeRootId();
        $subAccount = $this->subAccountModel()::with('appUser')->where('parent_id', $scopeRoot)->find($id);

        if (! $subAccount) {
            return response()->json([
                'status' => 404,
                'message' => __('Not found'),
            ]);
        }

        // the payload carries the linked app user's display name
        $item = $subAccount->makeHidden(['password', 'remember_token'])->toArray();
        $item['app_user_name'] = null;
        if ($subAccount->appUser) {
            $appUser = $subAccount->appUser;
            $item['app_user_name'] = trim(($appUser->name ?? '') . ' - ' . ($appUser->uid ?? ''));
        }

        return response()->json([
            'status' => 200,
            'item' => $item,
        ]);
    }

    public function updateSubAccount(Request $request)
    {
        $this->authorizeSubAccountWrite($request->id);

        $scopeRoot = $this->requireScopeRootId();
        $subAccount = $this->subAccountModel()::where('parent_id', $scopeRoot)->find($request->id);

        abort_if($subAccount === null, 404, __('User not found'));

        // The linked app user takes the flag: it must exist, hold no such flag yet and live in one of this portal's areas (the
        // user already linked stays valid).
        $request->validate([
            'email' => \App\Admin\Fields\AccountEmail::rules($subAccount->id),
            'password' => ['nullable', 'string', 'min:8'],
            'user_id' => ['nullable', 'bail', $this->subAccountSeatRule($this->subAccountSeatAreas($scopeRoot) ?: [-1], $subAccount->app_id ? (int) $subAccount->app_id : null, 'This user cannot be linked to this account'), 'exists:users,id'],
        ]);

        $subAccount->name = $request->name;
        $email = mb_strtolower(trim((string) $request->email));
        $emailChanged = $email !== (string) $subAccount->email;
        $subAccount->email = $email;
        if ($request->has('image')) {
            $subAccount->avatar = Common::upload('images', $request->image);
        }
        $passwordChanged = Password::changes($request->password, $subAccount->password);
        if ($passwordChanged) {
            $subAccount->password = Hash::make($request->password);
        }

        if ($request->has('user_id') && $request->user_id != $subAccount->app_id) {
            $flag = $this->subAccountSeatFlag();

            $oldUser = LinkedAppUser::of($subAccount->app_id);   // a legacy alias row names nobody
            if ($oldUser) {
                $oldUser->{$flag} = 0;
                $oldUser->save();
            }
            $subAccount->app_id = $request->user_id ?: null;
            $appUser = LinkedAppUser::of($request->user_id);
            if ($appUser) {
                $appUser->{$flag} = 1;
                $appUser->save();
            }
        }

        $subAccount->save();
        if ($passwordChanged || $emailChanged) {
            $this->revokeSessionsOf((int) $subAccount->id);
        }

        return Redirect::back();
    }
}
