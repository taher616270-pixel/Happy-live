<?php

namespace App\Services;

use DB;
use Exception;
use Carbon\Carbon;
use App\Models\Code;
use App\Models\User;
use App\Helpers\Common;
use App\Facades\UserHandling;
use App\Support\FeatureCalls;
use App\Support\UserInfoSections;
use App\Support\UserPayload;
use Illuminate\Support\Facades\Log;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Config;
use App\Domain\Repositories\UserRepository;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class UserService
{

    public function __construct(
        private readonly UserRepository $userRepository,
    ) {}

    public function searchUsers($key)
    {
        $perPage = 10;
        $currentPage = request()->has('page') ? request()->page : 1;

        return $this->userRepository->search($key, $perPage, $currentPage);
    }

    public function searchUsersWithPage($key, $page)
    {
        $perPage = 10;
        return $this->userRepository->searchWithPage($key, $page, $perPage);
    }

    public function bind($user, $request)
    {
        // Each sign-in method binds its own identity (BindsIdentity). It acts only when the request carries its fields, and the first one
        // that binds ends the loop: one request binds one identity, never two at once. The base names no method. An identity in the
        // request that no installed and open method took is refused, not silently dropped.
        // Two NEW identities in one request (one the user does not have yet and another the user does not have yet) are refused before
        // any method is asked, so no code is spent and nothing is half-bound. A request that repeats an identity the user already has is
        // not a second identity: it binds the one that is new.
        $registry = app(\App\Support\Auth\AuthMethodRegistry::class);
        $isBinder = fn ($method) => $method instanceof \App\Contracts\Auth\BindsIdentity;
        $methods = array_filter($registry->available(), $isBinder);
        // the identities the request carries, of every INSTALLED method, and among them the ones the user lacks: one that is switched off is refused below, not dropped
        $carried = array_filter($registry->registered(), fn ($method) => $isBinder($method) && $method->carriesIdentity($request));
        $wanted = array_filter($carried, fn ($method) => ! $method->holdsIdentity($user));
        if (count($wanted) > 1) {
            throw new \Exception((string) __('Bind one sign-in identity at a time.'));
        }
        $bound = false;
        foreach ($methods as $method) {
            if ($method->bindIdentity($user, $request) === true) {
                $bound = true;
                break;
            }
        }
        if (array_filter($wanted, fn ($method) => ! $method->holdsIdentity($user))) {
            throw new \Exception((string) __($bound ? 'Bind one sign-in identity at a time.' : 'This sign-in method is not available.'));
        }
        // An identity the request carries that no method bound is not a success: the user already holds one of that kind and the method left it as it
        // is. "bind successful" would tell the app the account got what it sent. Nothing is written.
        if (! $bound && $carried !== []) {
            throw \App\Errors\AppError::of('auth.login_method_already_linked');
        }
        // A request can name a way of signing in that no open method serves (a misspelt one, an add-on this server does not have) and carry nothing the
        // base can see in it: the base knows no platform and no field of a bind, so it ASKS, last and only when nothing bound. The question is
        // `login.bind_asks_missing_method` (argument: the Request; answer: bool, true = refuse). The feature that knows the platforms answers, and a true
        // is the refusal the login route gives an unknown type. Nobody answering is no refusal: the base alone refuses nothing here.
        if (! $bound && FeatureCalls::call('login.bind_asks_missing_method', false, $request)) {
            throw \App\Errors\AppError::of('auth.invalid_login_method');
        }
        $this->userRepository->updateUser($user);
        return true;
    }

    public function processUserData($user, $deviceToken, \Illuminate\Http\Request $request)
    {
        $this->applyPresenceUpdates($user, $deviceToken, $request);

        return $this->userRepository->getUserWithDetails($user->id);
    }

    public function applyPresenceUpdates($user, $deviceToken, \Illuminate\Http\Request $request): void
    {
        $this->userRepository->updateDeviceToken($user, $deviceToken);

        $this->userRepository->updateOnlineTime($user, time());

        // what a feature keeps from the ping (where the user is...) is its own step
        \App\Support\PresenceUpdates::apply($user, $request);
    }

    public function showUserCheck(int $userId, bool $isVisit)
    {
        if (!$this->userRepository->exists($userId)) {
            throw \App\Errors\AppError::of('common.not_found');
        }

        $authId = \Auth::id();

        if ($authId !== $userId && \App\Support\AccessGates::denies('profile.view', (int) $authId, $userId)) {
            throw \App\Errors\AppError::of('common.not_found');
        }

        if ($authId !== $userId && $isVisit) {
            event(new \App\Events\Users\ProfileOpened((int) $authId, (int) $userId, \App\Events\Users\ProfileOpened::QUEUE));
        }
    }

    public function showUser($userId)
    {
        return  $this->userRepository->getUserWithDetails($userId);
    }

    public function showUsers($usersIds)
    {
        return  $this->userRepository->getUsersWithDetails($usersIds);
    }

    public function vTwoshowUser($userId, $auth, $request, $isVisit)
    {
        $user = $this->userRepository->findOrFail($userId, UserInfoSections::relationsFor('profile_v2', []));
        if (!$user) throw new \Exception('not found');
        // a feature that restricts who may open a profile (a block between the two) registers a gate; the base does not know which
        if ($auth->id != $user->id && \App\Support\AccessGates::denies('profile.view', (int) $auth->id, (int) $user->id)) throw new \Exception(__('api_responses.not_found'));
        $request['user_id'] = $userId;

        if ($auth->id != $user->id && $isVisit == true) {
            // a feature that remembers visits (the visitor's privilege hides one) keeps it; without one nothing is kept
            event(new \App\Events\Users\ProfileOpened((int) $auth->id, (int) $user->id, \App\Events\Users\ProfileOpened::RECORD));
        }
        return $user;
    }

    public function online()
    {
        return $this->userRepository->online();
    }


}
