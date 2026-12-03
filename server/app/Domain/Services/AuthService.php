<?php

namespace App\Domain\Services;

use App\Exceptions\CValidationException;
use App\Facades\UserHandling;
use App\Helpers\Common;
use App\Models\DevicesTokenHistory;
use App\Models\User;
use App\Support\DeviceIds;
use App\Domain\Repositories\UserRepository;
use DB;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;

use function request;

class AuthService
{
    public function __construct(
        private readonly UserRepository $userRepository,
    ) {}

    /**
     * A new account (or a restored deleted one) for an email whose owner proved the mailbox (or, with the confirmation switched
     * off, simply asked). Same device guard and the SAME session step as every sign-in (openSession: the ban and same-account
     * checks, the token, is_logout), so an account that /login would refuse is refused here too; the caller has already refused
     * an email that belongs to a live account.
     *
     * The password arrives either as plain text (the model hashes it) or, from a pending sign-up, as the hash the user's chosen
     * password was already turned into ($passwordIsHash): the plain text is never kept between the two requests.
     *
     * @return array{0: User, 1: string|null} the token is null when $withSession is false (no session is wanted yet)
     */
    public function registerByEmail(string $email, string $password, ?string $name, bool $emailConfirmed, bool $passwordIsHash = false, bool $withSession = true): array
    {
        $trashed = User::onlyTrashed()->where('email', $email)->first();

        // A deleted account comes back only for someone who proved the mailbox; without that proof an email that belonged to a
        // deleted account would let anyone restore it (with its content) under a password of their own.
        if ($trashed && ! $emailConfirmed) {
            throw new CValidationException('already exists');
        }

        DB::beginTransaction();
        try {
            if ($trashed) {
                $this->restoreOrRefuse($trashed);
                // a blocked account stays blocked whoever asks for it back (rolled back with the restore)
                if ((int) $trashed->status !== 1) {
                    throw new CValidationException('you are blocked');
                }
                if (! $passwordIsHash) {
                    $trashed->password = $password;
                }
                $user = $trashed;
            } else {
                $data = ['email' => $email, 'password' => $passwordIsHash ? bin2hex(random_bytes(16)) : $password, 'status' => 1];
                if ($name !== null && $name !== '') {
                    $data['name'] = $name;
                }
                $deviceToken = $this->guardNewAccountDevice();
                if ($deviceToken !== null) {
                    $data['device_token'] = $deviceToken;
                }
                $user = $this->userRepository->create($data);
            }

            if ($emailConfirmed) {
                $user->email_verified_at = now();
            }
            $user->save();
            if ($passwordIsHash) {
                // the model would hash a hash: write the one the user's password already became
                DB::table('users')->where('id', $user->id)->update(['password' => $password]);
                $user->refresh();
            }

            $token = $withSession ? $this->openSession($user, request()->all(), true) : null;

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }

        return [$user, $token];
    }

    /**
     * $request holds only identifiers the caller already proved ownership of:
     * the controller resolves google_id/huawei_id/apple_id from a verified
     * provider token before this ever runs, never from raw body input. There
     * is no forceDelete/create-fresh path here anymore - the caller's `status`
     * used to pick that branch, which let anyone who merely knew a LIVE
     * account's email or google_id wipe it via findByTrashedEmail's broken
     * OR (it matched active rows too) and get handed a brand-new account
     * under the same identity. Recall now only ever restores a genuinely
     * soft-deleted row matched on a verified identifier.
     */
    public function recallAccount($request)
    {
        // the verified identifiers of the sign-in method that proved them (LoginMethod::recallIdentity): column => value
        $identity = array_filter((array) $request, fn ($value, $column) => is_string($column) && in_array($column, app(\App\Support\Auth\AuthMethodRegistry::class)->recallColumns(), true) && is_string($value) && $value !== '', ARRAY_FILTER_USE_BOTH);

        if ($identity === []) {
            throw new \Exception((string) __('api_responses.something_went_wrong'));
        }

        $user = $this->userRepository->findTrashedAccountForRecall($identity);
        if (!$user) {
            throw new \Exception((string) __('api_responses.something_went_wrong'));
        }

        // one transaction: a refusal after the restore (a ban, a device) puts the account back as deleted
        return DB::transaction(function () use ($user, $request) {
            $this->restoreDeleted($user);

            return [$user, $this->openSession($user, $request)];
        });
    }

    /**
     * A deleted account a verified sign-in asks for back. It returns under its own id, so what is on it follows it; one that is
     * blocked, or carries a ban or a restriction that is still running, stays deleted and the sign-in is refused (the check runs
     * BEFORE the restore). A live account passes through untouched.
     */
    public function restoreDeleted(User $user): User
    {
        if (! $user->trashed()) {
            return $user;
        }

        // the account's and the device's login bans (the ones openSession refuses), then any restriction still running: all BEFORE the restore
        $loginBan = app(\App\Services\BanGuard::class)->activeLoginBan($user, request());
        if ($loginBan) {
            throw new \App\Exceptions\UserBannedException($loginBan, (string) UserHandling::hasReasonOfBan($user, request()));
        }
        $restriction = \App\Models\Ban::query()->ofAccount((int) $user->id, $user->uid)->where('type', '!=', 'ip')->active()->first();
        if ($restriction) {
            throw new \App\Exceptions\UserBannedException(\App\Services\BanGuard::snapshotOf($restriction), (string) UserHandling::hasReasonOfBan($user, request()));
        }
        if ((int) $user->status !== 1) {
            throw new CValidationException('you are blocked');
        }

        $this->restoreOrRefuse($user);

        return $user;
    }

    /**
     * The restore settles what late credits the deleted row got (AccountForfeiters); when that cannot be recorded, or a listener halts the restore,
     * the account stays deleted and the person is told so in one message to carry to the support (never a 500).
     */
    private function restoreOrRefuse(User $user): void
    {
        try {
            $restored = $user->restore();
        } catch (\App\Support\Account\AccountForfeitRefused) {
            $restored = false;
        }
        if ($restored === false) {
            throw new CValidationException(__('We cannot restore your account right now, please contact support.'));
        }
    }

    /**
     * The one place a sign-in turns into a session: the device and ban checks (rule), the api token, the is_logout /
     * language / notification writer. Every login method ends here, so a method added later (email, ...) cannot drift.
     *
     * @param  bool  $isNew  true on the sign-in that follows a brand-new account (keeps is_first_login)
     */
    public function openSession($user, $request, bool $isNew = false): string
    {
        $this->rule($user, '', $request);

        $token = $user->createToken('api_token')->plainTextToken;
        $this->userRepository->updateIsLogout($user, 0, $isNew);

        return $token;
    }

    /**
     * Everything that must be true before an EXISTING account gets a session.
     *
     * THERE IS NO ACCOUNTS-PER-DEVICE CHECK HERE, BY DESIGN. The limit is on
     * CREATING accounts, not on using them. A user allowed three accounts is
     * meant to sign in to all three; someone who already holds four - from
     * before the limit, or from a period when it was higher - keeps reaching
     * all four. Refusing a login would take away something he already owns,
     * which the limit was never meant to do.
     *
     * The device is still read here, and still from the request HEADER rather
     * than any value the caller supplied, because this is where
     * users.device_token is kept current - the column the registration limit
     * counts, and the one the device ban is keyed on.
     */
    public function rule($user, $type, $data)
    {
        app(\App\Support\Accounts\AccountLinks::class)->refuseCurrentAccount((int) $user->id, (array) $data);
        $ban = app(\App\Services\BanGuard::class)->activeLoginBan($user->uid, request());

        if ($ban) {
            throw new \App\Exceptions\UserBannedException($ban, (string) UserHandling::hasReasonOfBan($user, request()));
        }

        $deviceToken = DeviceIds::fromRequest(request());

        if ($deviceToken === null) {
            // Not a refusal - just a device we cannot name, so there is nothing
            // to record. Loud because the steady state is zero: any
            // volume here is a client that stopped sending the header, or the
            // header being dropped in front of us.
            \Log::error('Login recorded no device: request named no usable device', [
                'user_id' => $user->id,
                'header_present' => request()->hasHeader('X-Device-Token'),
                'reason' => 'marker, blank, or over ' . DeviceIds::MAX_LENGTH . ' chars',
            ]);

            return true;
        }

        // Only a real id is stored. Writing a marker here would build the very
        // collision that makes unrelated phones one device for the registration
        // limit AND for the device ban.
        $this->userRepository->updateDeviceToken($user, $deviceToken);
        (new DeviceHistoryService())->saveDeviceUser($user->id, $deviceToken, DeviceIds::modelFromRequest(request()), DeviceIds::osVersionFromRequest(request()));

        return true;
    }

    /**
     * The guard on CREATING an account, which is the act that actually spends
     * a slot on the device.
     *
     * Refusing here costs a user nothing he already owns - he is asked to
     * retry, and DioFactory::ensureDeviceId retries the platform read on the
     * next call, so the usual outcome is that the second attempt succeeds.
     * That is why the strict half lives on this path and not on login.
     *
     * Switchable from the panel without a deploy; ON when the key is absent.
     */
    public function guardNewAccountDevice(): ?string
    {
        $deviceToken = DeviceIds::fromRequest(request());

        if ($deviceToken === null) {
            \Log::error('Registration blocked: request named no usable device', [
                'header_present' => request()->hasHeader('X-Device-Token'),
                'guard_enabled' => DeviceIds::registrationRequiresRealDeviceId(),
            ]);

            if (DeviceIds::registrationRequiresRealDeviceId()) {
                // NOT the accounts-per-device message: nothing here is about a
                // full device, and telling him he has too many accounts would
                // send him hunting for accounts that do not exist.
                throw new CValidationException(__('api_responses.device_id_unavailable'));
            }

            // Guard off: let him in, but still never STORE a marker.
            return null;
        }

        // A phone under a device ban cannot open a new account either.
        if ($ban = app(\App\Services\BanGuard::class)->activeDeviceBan($deviceToken)) {
            throw new \App\Exceptions\UserBannedException($ban, (string) __('api.ban_account_permanent'));
        }

        $this->devicesTokenHistory($deviceToken);

        return $deviceToken;
    }


    /**
     * The accounts-per-device limit. It applies to CREATING an account and
     * nowhere else - see rule() for why login is deliberately exempt.
     *
     * EVERY account on the device counts, signed in or signed out. is_logout
     * is a session flag, not a statement about whether the account exists:
     * counting only signed-in accounts made signing out free a slot, so three
     * accounts plus a sign-out produced a fourth, then a fifth, with nothing
     * more exotic than the button in the UI. The comment above this query used
     * to say all accounts were counted while the query excluded them.
     *
     * Soft-deleted accounts are excluded by the model's SoftDeletes scope: a
     * deleted account is not one of the accounts the user holds.
     */
    private function devicesTokenHistory($deviceToken)
    {
        $limit = DeviceIds::accountsPerDeviceLimit();

        $accountsOnDevice = User::where('device_token', $deviceToken)->count();

        if ($accountsOnDevice >= $limit) {
            \Log::warning('Device account limit reached - registration refused', [
                'accounts_on_device' => $accountsOnDevice,
                'limit' => $limit,
            ]);

            // Tells him what he has and what to do with it. "You have reached
            // the maximum" left him with no next step; the accounts are his and
            // signing in to one of them is the answer.
            throw new CValidationException(
                __('api_responses.device_account_limit_reached', ['count' => $accountsOnDevice])
            );
        }

        // Tracking only - the count above is the gate. This counter only ever
        // increments, so it drifts from the accounts that actually exist
        // (it can disagree with the accounts that actually exist).
        $record = DevicesTokenHistory::where('device_token', $deviceToken)->first();

        if ($record) {
            $record->increment('count');
        } else {
            DevicesTokenHistory::create(['device_token' => $deviceToken, 'count' => 1]);
        }
    }

}
