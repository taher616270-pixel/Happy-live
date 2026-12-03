<?php

declare(strict_types=1);

namespace Modules\AdvancedLogin\Services;

use App\Models\User;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Gives one platform identity (an Apple or Huawei id) to the account that links it. The id columns of those two are plain indexes,
 * not unique keys, so the database does not stop two accounts holding one id: the check and the save happen under one lock per
 * identity (a second link of the same identity waits, then finds the first one's save and is refused), and the check counts deleted
 * accounts too, because the sign-in finds them with withTrashed and would take the person back into the deleted one.
 *
 * The sign-in that creates the account of a new identity takes the same lock ([locked]), or a link and a first sign-in racing for one
 * identity would both pass their checks and leave two accounts holding it.
 */
final class IdentityOwner
{
    private const LOCK_SECONDS = 15;

    /** how long a link waits for another link of the same identity before it is refused; a test shortens it */
    public static int $waitSeconds = 5;

    /**
     * @param  string  $column  the users column that holds the identity (a fixed name of the calling add-on, never request input)
     * @param  string  $refusal  the fixed message when another account holds the identity
     *
     * @throws \Exception the refusal, or a fixed "try again" when another link of the same identity is still running after the wait
     */
    public static function give(User $user, string $column, string $identity, string $refusal): void
    {
        self::locked($column, $identity, function () use ($user, $column, $identity, $refusal): void {
            if (User::withTrashed()->where($column, $identity)->where('id', '!=', $user->id)->exists()) {
                throw new \Exception($refusal);
            }
            $user->{$column} = $identity;
            $user->save();
        });
    }

    /**
     * Runs $inside while it alone holds the identity: whatever it checks about the holders of the identity and writes about them cannot be
     * interleaved with another link or first sign-in of the same identity.
     *
     * @template T
     *
     * @param  callable(): T  $inside
     * @return T
     *
     * @throws \Exception a fixed "try again" when another one of the same identity is still running after the wait, or what $inside throws
     */
    public static function locked(string $column, string $identity, callable $inside): mixed
    {
        $lock = Cache::lock('link-identity:' . $column . ':' . hash('sha256', $identity), self::LOCK_SECONDS);
        try {
            $lock->block(self::$waitSeconds);
        } catch (LockTimeoutException) {
            throw new \Exception(__('api_responses.something_went_wrong'));
        }

        $heldPastThisCall = false;
        try {
            $result = $inside();
            // The sign-in runs inside the login's transaction: the account it created cannot be seen by the next one that asks until that
            // transaction commits, so the lock is let go when the outermost transaction ends, however it ends, not when this call returns.
            if (DB::transactionLevel() > 0) {
                $release = static fn () => $lock->release();
                DB::afterCommit($release);
                DB::afterRollBack($release);
                $heldPastThisCall = true;
            }

            return $result;
        } finally {
            if (! $heldPastThisCall) {
                $lock->release();
            }
        }
    }
}
