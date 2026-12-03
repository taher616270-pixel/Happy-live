<?php

declare(strict_types=1);

namespace Tests\Feature\Portal;

use App\Contracts\AdminRecordScope;
use App\Models\Admin;
use App\Services\Admin\DefaultAdminRecordScope;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * P4: the base's default AdminRecordScope. The rule it pins (security): [] ("no restriction" to every caller) is answered ONLY
 * for an unrestricted account type or for nobody signed in; every other admin, an unknown or deleted id, a blank id and an
 * out-of-scope filter are [0] - never [].
 */
final class DefaultAdminAreaScopeTest extends TestCase
{
    use DatabaseTransactions;

    private function account(string $type, bool $deleted = false): Admin
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'das_' . uniqid(), 'password' => bcrypt('x'), 'name' => "das {$type}", 'type' => $type,
            'created_at' => now(), 'updated_at' => now(),
            'deleted_at' => $deleted ? now() : null,
        ]);

        return Admin::withTrashed()->findOrFail($id);
    }

    private function as(?Admin $admin): DefaultAdminRecordScope
    {
        config(['auth.defaults.guard' => 'admin']);
        session()->forget(['filter_country_id', 'area_manager_id', 'area_manager_country_id']);
        if ($admin) {
            $this->actingAs($admin, 'admin');
        }

        return new DefaultAdminRecordScope();
    }

    public function test_an_unrestricted_account_reaches_everything_and_nobody_signed_in_is_not_restricted(): void
    {
        $scope = $this->as($this->account('employee'));
        $this->assertSame([], $scope->scopedIds());
        $this->assertSame([], $scope->filteredScopedIds());
        $this->assertTrue($scope->isIdInScope(5));
        $this->assertTrue($scope->isIdInScope(0));
        $this->assertSame([], $scope->scopedIdsFor($this->account('employee')->id));

        $this->assertSame([], $this->as(null)->scopedIds(), 'a queued job has no admin');
    }

    public function test_every_other_account_type_reaches_nothing_never_an_empty_list(): void
    {
        foreach (['type_a', 'type_b', 'staff', 'made_up'] as $type) {
            $scope = $this->as($this->account($type));
            $this->assertSame([0], $scope->scopedIds(), $type);
            $this->assertSame([0], $scope->filteredScopedIds(), $type);
            $this->assertFalse($scope->isIdInScope(5), $type);
            $this->assertFalse($scope->isIdInScope(0), $type);
            $this->assertFalse($scope->canPreviewScope(), $type);
            $this->assertSame([0], $scope->scopedIdsFor(1), "$type passing someone else's id is judged by itself");
        }
    }

}
