<?php

namespace Modules\Family\Tests\Feature\Users;

use Modules\Family\Tests\Support\BaseFactoryColumns;
use App\Helpers\CustomNotification;
use Modules\Family\Entities\FamilyUser;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Family\Services\FamilyNotifications;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * The families own what happens to a user's memberships when the user is hard-deleted, and own their six
 * push/official-message senders.
 */
class FamilyLeavesTheBaseDeleteAndNotificationsTest extends RegressionTestCase
{
    use BaseFactoryColumns;
    private function member(int $userId, int $familyId = 9001): void
    {
        DB::table('family_user')->insert([
            'user_id' => $userId, 'family_id' => $familyId, 'user_type' => 0, 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_the_observer_names_no_family_class(): void
    {
        $observer = (string) file_get_contents(base_path('app/Observers/UserObserver.php'));

        $this->assertStringNotContainsString('FamilyUser', $observer);
    }

    public function test_a_real_force_delete_removes_that_users_memberships_through_the_features_listener_alone(): void
    {
        $user = $this->makeUser();
        $other = $this->makeUser();
        $this->member($user->id);
        $this->member($other->id);

        User::withTrashed()->findOrFail($user->id)->forceDelete();

        $this->assertSame(0, FamilyUser::where('user_id', $user->id)->count());
        $this->assertSame(1, FamilyUser::where('user_id', $other->id)->count(), "another user's membership stays");
    }

    public function test_the_memberships_go_before_the_user_row_does(): void
    {
        $user = $this->makeUser();
        $this->member($user->id);
        $statements = [];
        DB::listen(function ($q) use (&$statements) {
            $statements[] = strtolower($q->sql);
        });

        User::withTrashed()->findOrFail($user->id)->forceDelete();

        $memberDeletes = array_keys(array_filter($statements, fn ($s) => str_starts_with($s, 'delete from `family_user`')));
        $userDeletes = array_keys(array_filter($statements, fn ($s) => str_starts_with($s, 'delete from `users`')));
        $this->assertCount(1, $memberDeletes, 'one removal, not one per observer hook');
        $this->assertNotEmpty($userDeletes);
        $this->assertLessThan(min($userDeletes), $memberDeletes[0]);
    }

    public function test_a_soft_delete_keeps_the_memberships(): void
    {
        $user = $this->makeUser();
        $this->member($user->id);

        User::findOrFail($user->id)->delete();

        $this->assertSame(1, FamilyUser::where('user_id', $user->id)->count());
    }

    public function test_the_six_family_senders_live_in_the_feature_not_in_the_base_notifier(): void
    {
        foreach (['removeFamilyUser', 'adminFamily', 'acceptUserFamily', 'requestJoinFamily', 'family', 'familyLevelUpgrade'] as $method) {
            $this->assertFalse(method_exists(CustomNotification::class, $method), "base CustomNotification still has {$method}");
            $this->assertTrue(method_exists(FamilyNotifications::class, $method), "FamilyNotifications lacks {$method}");
        }
        $this->assertStringNotContainsString('Models\Family;', (string) file_get_contents(base_path('app/Helpers/CustomNotification.php')));
    }

    public function test_a_level_upgrade_for_a_missing_family_is_a_quiet_no_op(): void
    {
        $this->assertSame(0, FamilyNotifications::familyLevelUpgrade(987654321));
    }
}
