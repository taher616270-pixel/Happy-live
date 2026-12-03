<?php

namespace Modules\Mall\Tests\Feature\Store;

use Modules\Mall\Models\Pack;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * wave5 base cut after 83b: the store (Mall) owns what happens to a user's packs when the user is hard-deleted, and the
 * user model asks the store (UserExtensions) instead of naming its helpers. The base files no longer name Pack,
 * UserPackHelper or PackAccessService; a base without the store hides nothing and has no profile frame; and the real
 * forceDelete path (UserObserver -> UserDeleting) still removes exactly that user's packs, through the store's listener alone.
 */
class PackLeavesTheBaseTest extends RegressionTestCase
{
    private function pack(int $userId, int $type = 18): void
    {
        DB::table('packs')->insert([
            'user_id' => $userId, 'type' => $type, 'get_type' => 4, 'target_id' => null, 'num' => 1, 'use_num' => 1,
            'expire' => 0, 'is_used' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_the_user_model_and_its_observer_name_no_store_class(): void
    {
        $observer = (string) file_get_contents(base_path('app/Observers/UserObserver.php'));
        $user = (string) file_get_contents(base_path('app/Models/User.php'));

        $this->assertStringNotContainsString('Pack::', $observer, 'the observer must not delete packs itself: the store does');
        $this->assertStringNotContainsString('Models\\Pack;', $observer);
        $this->assertStringNotContainsString('UserPackHelper', $user, 'User asks the store through UserExtensions');
        $this->assertStringNotContainsString('PackAccessService', $user);
    }

    public function test_a_real_force_delete_removes_that_users_packs_through_the_stores_listener_alone(): void
    {
        $user = $this->makeUser();
        $other = $this->makeUser();
        $this->pack($user->id);
        $this->pack($other->id);

        User::withTrashed()->findOrFail($user->id)->forceDelete();

        $this->assertSame(0, Pack::where('user_id', $user->id)->count(), "the deleted user's packs go");
        $this->assertSame(1, Pack::where('user_id', $other->id)->count(), "another user's packs stay");
    }

    public function test_the_packs_are_removed_exactly_once_and_before_the_user_row_goes(): void
    {
        $user = $this->makeUser();
        $this->pack($user->id);
        DB::flushQueryLog();
        DB::enableQueryLog();

        User::withTrashed()->findOrFail($user->id)->forceDelete();
        $statements = array_map(fn ($q) => strtolower($q['query']), DB::getQueryLog());
        DB::disableQueryLog();

        $packUpdates = array_keys(array_filter($statements, fn ($s) => str_starts_with($s, 'update `packs`') && str_contains($s, 'deleted_at')));
        $userDeletes = array_keys(array_filter($statements, fn ($s) => str_starts_with($s, 'delete from `users`')));
        $this->assertCount(1, $packUpdates, 'one removal of the packs, not one per observer hook');
        $this->assertNotEmpty($userDeletes);
        $this->assertLessThan(min($userDeletes), $packUpdates[0], 'the packs go before the user row does');
    }

    public function test_a_soft_delete_keeps_the_packs(): void
    {
        $user = $this->makeUser();
        $this->pack($user->id);

        User::findOrFail($user->id)->delete();

        $this->assertSame(1, Pack::where('user_id', $user->id)->count());
    }
}
