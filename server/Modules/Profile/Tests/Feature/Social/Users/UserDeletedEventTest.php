<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Feature\Social\Users;

use App\Events\Users\UserDeleted;
use App\Events\Users\UserDeleting;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * UD-1 base.user_deleted: the base tells the features that a user is going (UserDeleting, before anything is removed,
 * inside the delete) and is gone (UserDeleted, after the commit), so a feature cleans or recounts its own rows (follow counters, the account-switch links, the auth identities...) without the base naming it.
 */
final class UserDeletedEventTest extends TestCase
{
    use DatabaseTransactions;

    private function user(): User
    {
        return User::factory()->create(['uid' => (string) random_int(10000000, 99999999)]);
    }

    public function test_a_soft_delete_tells_before_and_after(): void
    {
        $user = $this->user();
        $seen = [];
        Event::listen(UserDeleting::class, function (UserDeleting $e) use (&$seen) {
            $seen[] = ['deleting', $e->userId, $e->hard];
        });
        Event::listen(UserDeleted::class, function (UserDeleted $e) use (&$seen) {
            $seen[] = ['deleted', $e->userId, $e->hard];
        });

        DB::transaction(function () use ($user, &$seen) {
            $user->delete();
            $this->assertSame([['deleting', $user->id, false]], $seen, 'nothing says "deleted" before the commit');
        });

        $this->assertSame([['deleting', $user->id, false], ['deleted', $user->id, false]], $seen);
    }

    public function test_a_hard_delete_tells_before_the_base_removes_the_rows_a_feature_still_needs(): void
    {
        $user = $this->user();
        $fan = $this->user();
        DB::table('follows')->insert(['user_id' => $fan->id, 'followed_user_id' => $user->id, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);

        $followsWhenTold = null;
        $kinds = [];
        Event::listen(UserDeleting::class, function (UserDeleting $e) use (&$followsWhenTold, &$kinds) {
            $kinds[] = ['deleting', $e->hard];
            $followsWhenTold = DB::table('follows')->where('followed_user_id', $e->userId)->count();
        });
        Event::listen(UserDeleted::class, function (UserDeleted $e) use (&$kinds) {
            $kinds[] = ['deleted', $e->hard];
        });

        $user->forceDelete();

        $this->assertSame(1, $followsWhenTold, 'the feature saw its rows before the base cleanup removed them');
        $this->assertSame([['deleting', true], ['deleted', true]], $kinds, 'told once each, as a hard delete');
        $this->assertSame(0, DB::table('follows')->where('followed_user_id', $user->id)->count());
    }

    public function test_a_delete_that_rolls_back_never_says_deleted(): void
    {
        $user = $this->user();
        $deleted = 0;
        Event::listen(UserDeleted::class, function () use (&$deleted) {
            $deleted++;
        });

        try {
            DB::transaction(function () use ($user) {
                $user->delete();
                throw new \RuntimeException('rolled back');
            });
        } catch (\RuntimeException) {
        }

        $this->assertSame(0, $deleted);
        $this->assertNull(User::query()->find($user->id)?->deleted_at);
    }
}
