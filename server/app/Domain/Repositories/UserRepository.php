<?php

namespace App\Domain\Repositories;

use App\Models\User;
use App\Helpers\Common;
use Illuminate\Support\Facades\Cache;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use GuzzleHttp\Client;
use Exception;
use Illuminate\Support\Facades\Log;
use Illuminate\Database\Eloquent\Model;

/** @property User $model*/
class UserRepository extends AbstractRepository
{

    protected $userSearchRepository;

    /**
     * Optional and container-backed on purpose:
     * every `new UserRepository()` call site -- test files that predate the
     * stage-12 split, and any future one -- must keep working without knowing
     * this dependency exists, the same way it worked before the split. Only
     * code resolving this class through the container (the normal, and only
     * intended, way) needs to know about UserSearchRepository at all.
     */
    public function __construct(?UserSearchRepository $userSearchRepository = null)
    {
        parent::__construct(new User());
        $this->userSearchRepository = $userSearchRepository ?? app(UserSearchRepository::class);
    }

    public function create(array $data): mixed
    {
        // UserObserver::creating draws a random uid that is checked for
        // uniqueness, but two concurrent signups can still draw the same
        // number between check and insert. The users.uid unique index
        // rejects the loser (1062); one retry redraws a fresh uid.
        try {
            return $this->model->create($data);
        } catch (\Illuminate\Database\QueryException $e) {
            if (($e->errorInfo[1] ?? null) === 1062 && str_contains($e->getMessage(), 'users_uid_unique')) {
                return $this->model->create($data);
            }
            throw $e;
        }
    }

    /** For searching only (by what a person typed, which may be a shown number): an action that changes something runs on the small ID (findById). */
    public function searchUser($userUid)
    {
        return $this->model->searchByUid($userUid)->first();
    }
    public function filterUserNew($userUid)
    {
        $prefix = \App\Support\IdSearch::startsWith($userUid);

        // Full columns: the User model appends accessors (derived totals,
        // derived levels) computed from raw columns, so a
        // narrow column list would (a) error on accessor names that are not real
        // columns and (b) starve the accessors of their source columns.
        $users = $this->model
            ->select('*')
            ->with(\App\Support\UserInfoSections::relationsFor('users_search', []));
        // what the worn look reads (the packs) and the picture are the features' to name, asked by key
        \App\Support\UserPayload::preload($users, 'avatar', 'worn_look');

        return $users
            ->where(function ($query) use ($prefix, $userUid) {
                // the DisplayId port finds only the numbers worn right now: an ended one must NOT make its former holder findable
                $query->where(\App\Support\Identity\UserNumber::column(), 'like', $prefix)
                    ->orWhereIn('id', app(\App\Contracts\DisplayId::class)->userIdsMatching((string) $userUid, 'starts'));
            })
            ->orderBy(\App\Support\Identity\UserNumber::column())
            ->limit(30)
            ->get();
    }

    public function searchUserById($userUid)
    {
        return $this->model->find($userUid);
    }

    

    public function findById($id)
    {
        return $this->model->newQuery()->tap(fn ($q) => \App\Support\UserPayload::preload($q, 'avatar'))->find($id);
    }

    public function updateUser($user)
    {
        $user->save();
    }

    public function getUsers($ids)
    {
        return $this->model->query()
            ->with(\App\Support\UserInfoSections::relationsFor('users_card', []))
            ->tap(fn ($q) => \App\Support\UserPayload::preload($q, 'avatar'))
            ->whereIn('id', $ids)->get();
    }

    public function getUsersWithPaginate($ids, $paginate)
    {
        // the membership rows of each one, asked by name (nothing registered = the plain list)
        $users = \App\Support\UserExtensions::applyScope(
            $this->model->query()->tap(fn ($q) => \App\Support\UserPayload::preload($q, 'avatar')),
            'withMembership'
        );

        return $users->whereIn('id', $ids)->orderBy($this->model->getQualifiedKeyName())->paginate($paginate);
    }

        /**
     * Write the device token, but only when it actually changed.
     *
     * There were two of these until this change: this class had an
     * unconditional assign-and-save, and App\Repositories\User\UserRepository
     * overrode it with the guard below. Which one a caller got depended purely
     * on which of the two same-named classes it imported --
     * AuthService::rule() (login, once per session) got the unconditional one,
     * UserService::applyPresenceUpdates() (the presence heartbeat, every ping)
     * got the guarded one.
     *
     * The guarded version is the one kept: it is the shape the hot path needs,
     * and it leaves users.device_token in exactly the same state at login. What
     * it no longer does is re-save an unchanged row, so users.updated_at is not
     * bumped by a login that changed nothing. Presence is tracked by
     * users.online_time (updateOnlineTime, called on the same path), not by
     * updated_at.
     */
    public function updateDeviceToken($user, $deviceToken = null)
    {
        if (is_null($user->device_token) || $user->device_token != $deviceToken) {
            $user->device_token = $deviceToken;
            $user->save();
        }
    }

    public function updateIsLogout($user, $isLogout, $is_new = false)
    {
        if (!$user)
            return;

        $user->lan = app()->getLocale() ?? 'en';
        $user->is_logout = (bool) $isLogout;
        // the flag stays up until the person has given everything the details screen asks (profile/update clears it when nothing is missing):
        // a sign-in that follows the sign-up straight away must not clear it for an account that still lacks something
        $user->is_first_login = $is_new || ($user->is_first_login && \App\Support\Identity\FirstInfo::stillMissing($user));

        $notification_id = request()->input('notification_id');
        if ($notification_id) {
            $user->notification_id = $notification_id;
            \App\Support\PushToken::releaseFromOthers((string) $notification_id, (int) $user->id);
        }

        try {
            $this->updateUser($user);
        } catch (\Exception $e) {
            logger()->error('Failed to update user in updateIsLogout', [
                'user_id' => $user->id ?? null,
                'error' => $e->getMessage()
            ]);
        }
    }

    /**
     * Recall/restore lookup. Every identifier passed in must already be
     * verified by the caller (a provider id_token check) - this only narrows
     * which soft-deleted row it belongs to. Scoped to onlyTrashed() so a live
     * account can never be matched here, regardless of which identifier hits.
     *
     * No email parameter, deliberately. An email match here does not prove
     * anything: a caller can put any address in the request body with no
     * provider proof behind it. The Huawei branch of recall used to pass
     * $request['email'] straight through to an email-OR clause and matched
     * a trashed account by it alone - identity has to come from a verified
     * provider id or not at all.
     */
    public function findTrashedAccountForRecall(array $identity)
    {
        // $identity is column => verified value, from the sign-in method that proved it (never from the body); a column name that is
        // not the shape of an identity column is never put in the query
        $identity = array_filter($identity, fn ($value, $column) => is_string($column) && preg_match('/^[a-z][a-z0-9_]*_id$/D', $column) && is_string($value) && $value !== '', ARRAY_FILTER_USE_BOTH);
        if ($identity === []) {
            return null;
        }

        return $this->model->onlyTrashed()
            ->where(function ($q) use ($identity) {
                foreach ($identity as $column => $value) {
                    $q->orWhere($column, $value);
                }
            })
            ->first();
    }


    public function logout($user)
    {
        $user->is_logout = 1;
        $this->updateUser($user);
        \App\Support\OnlineNow::clear((int) $user->id);
        $user->currentAccessToken()->delete();
        return true;
    }

    public function online()
    {
        $authUserId = auth()->id();

        // the conversations each one has with the signed-in user (and the unread count of each), asked by name: nothing registered = the plain list
        $onlineUsers = \App\Support\UserExtensions::applyScope(
            \App\Support\OnlineNow::apply($this->model->newQuery(), 'users')
                ->inRandomOrder(),
            'onlineConversations',
            $authUserId
        )
            // order: random on purpose (the online strip shows a different mix each time)
            ->paginate(request('per_page', 10));

        return $onlineUsers;
    }

    public function exists(int $id): bool
    {
        return \Cache::remember(
            "user_exists_{$id}",
            now()->addMinutes(10),
            fn() => $this->model->where('id', $id)->exists()
        );
    }
    public function search($key, $perPage, $currentPage)
    {
        return $this->userSearchRepository->search($key, $perPage, $currentPage);
    }

    public function searchWithPage($key, $page, $perPage)
    {
        return $this->userSearchRepository->searchWithPage($key, $page, $perPage);
    }




    public function searchWithPageNew($key, $page, $perPage)
    {
        return $this->userSearchRepository->searchWithPageNew($key, $page, $perPage);
    }

public function updateOnlineTime(User $user, $currentTime)
    {
        if (\App\Support\UserColumns::has('online_time')) {
            $user->online_time = $currentTime;
        }
        $user->lan = app()->getLocale();
        $user->save();
    }

public function getUserWithDetails($userId)
    {
        return User::query()->tap(fn ($q) => \App\Support\UserPayload::preload($q, 'avatar'))->with(\App\Support\UserInfoSections::relationsFor('my_data', [
            'userSetting',
        ]))
            ->tap(fn ($q) => \App\Support\UserPayload::preload($q, 'user_items'))
            ->find($userId);
    }

public function getUsersWithDetails($usersIds)
    {

        $users = User::with(\App\Support\UserInfoSections::relationsFor('users_details', []))->tap(fn ($q) => \App\Support\UserPayload::preload($q, 'user_items'))->whereIn('id', $usersIds)->get();
        // the cards read what each user's privileges allow: a feature that has them answers the whole page in one read, not one per user
        \App\Support\UserPayload::value(null, 'privileges_preload', $users->pluck('id')->all(), null);

        return $users;
    }


public function findUserForProfile($id)
    {
        return User::query()->tap(fn ($q) => \App\Support\UserPayload::preload($q, 'avatar'))->with(\App\Support\UserInfoSections::relationsFor('profile_data', [
            'manager',
        ]))->tap(fn ($q) => \App\Support\UserPayload::preload($q, 'user_items'))->find($id);
    }


public function restoreAccount($id)
    {
        $user = User::query()->onlyTrashed()->find($id);
        $user->restore();
        return true;
    }

}
