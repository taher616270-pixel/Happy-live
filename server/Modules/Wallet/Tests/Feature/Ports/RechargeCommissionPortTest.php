<?php

namespace Modules\Wallet\Tests\Feature\Ports;

use App\Helpers\UserCommon;
use App\Models\User;
use Modules\Wallet\Support\Recharge\NullRechargeCommission;
use Modules\Wallet\Support\Recharge\RechargeCommission;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * PORT RechargeCommission: the base hands "a charge to this user was booked" to whoever pays a commission on it,
 * and carries no commission rules of its own (they live in the invitation feature).
 */
class RechargeCommissionPortTest extends TestCase
{
    use \Modules\Wallet\Tests\Support\NeedsOtherFeatures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->needs(['users.show_invite_code']);
    }

    use DatabaseTransactions;

    /** @return object{calls: array} */
    private function commissionSpy(): RechargeCommission
    {
        $spy = new class implements RechargeCommission {
            public array $calls = [];

            public function book(int $userId, int|float|string $amount, int $chargeId = 0, string $source = ''): void
            {
                $this->calls[] = [$userId, $amount, $chargeId];
            }

            public function dispatchForCharge(int $userId, int|float|string $amount, int $chargeId, string $source = ''): void
            {
                $this->book($userId, $amount, $chargeId, $source);
            }
        };
        $this->app->instance(RechargeCommission::class, $spy);

        return $spy;
    }

    public function test_the_base_books_nothing_itself(): void
    {
        $this->commissionSpy();
        $inviter = User::factory()->create(['is_logout' => 1, 'notification_id' => null, 'coin_balance' => 0]);
        DB::table('user_settings')->updateOrInsert(['user_id' => $inviter->id], ['show_invite_code' => 1]);
        $invitee = User::factory()->create(['is_logout' => 1, 'notification_id' => null, 'coin_balance' => 0]);
        DB::table('user_code_invitations')->insert([
            'user_id' => $inviter->id, 'invited_id' => $invitee->id,
            'invited_charge' => 0, 'user_percentage' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('configs')->updateOrInsert(['name' => 'earn_from_invitation'], ['value' => '10']);
        DB::table('configs')->updateOrInsert(['name' => 'invitation_code_date'], ['value' => '0']);
        \Illuminate\Support\Facades\Cache::forget('all_configs');
        DB::table('settings')->updateOrInsert(['key' => 'stop_invite_code'], ['value' => '0', 'updated_at' => now(), 'created_at' => now()]);
        \Illuminate\Support\Facades\Cache::forget(\App\Services\SettingsService::settingCacheKey('stop_invite_code'));

        app(\Modules\Wallet\Support\Recharge\RechargeCommission::class)->book((int) $invitee->id, 500, (int) 9301);

        $this->assertSame(0, DB::table('user_earn_invitations')->where('parent_id', $inviter->id)->count());
        $this->assertEquals(0, DB::table('user_code_invitations')->where('invited_id', $invitee->id)->value('invited_charge'));
    }

    public function test_a_base_without_the_feature_resolves_the_null_commission(): void
    {
        $this->app->offsetUnset(RechargeCommission::class);
        $this->app->bindIf(RechargeCommission::class, NullRechargeCommission::class);

        $this->assertInstanceOf(NullRechargeCommission::class, app(RechargeCommission::class));
        app(\Modules\Wallet\Support\Recharge\RechargeCommission::class)->book((int) 1, 100, (int) 1);
        $this->addToAssertionCount(1);
    }

    public function test_the_invitation_feature_serves_the_port_when_installed(): void
    {
        $this->assertNotInstanceOf(NullRechargeCommission::class, app(RechargeCommission::class),
            'modules_statuses enables Invitation, so its provider binds the real commission');
    }

    public function test_the_base_no_longer_carries_the_invitation_copies(): void
    {
        $this->assertFalse(method_exists(\App\Services\UserService::class, 'claimEarning'));
        $this->assertFalse(method_exists(\App\Services\UserService::class, 'extractInvitationEarnings'));
        $this->assertFalse(method_exists(\App\Domain\Repositories\UserRepository::class, 'getByParentId'));
        $this->assertFalse(method_exists(\App\Http\Controllers\Api\V1\UserController::class, 'AddCodeInvitation'));
        $this->assertFalse(method_exists(UserCommon::class, 'CheckUserNew'));

        $actions = collect(\Illuminate\Support\Facades\Route::getRoutes()->getRoutes())
            ->filter(fn ($r) => in_array(ltrim(preg_replace('#^api/#', '', $r->uri()), '/'), ['add-code-invitation', 'invitations/summary', 'invitations/extract'], true))
            ->map(fn ($r) => $r->getActionName())->unique()->values()->all();
        $this->assertNotEmpty($actions);
        foreach ($actions as $action) {
            $this->assertStringStartsNotWith('App\Http\Controllers\Api\V1\UserController@', $action);
        }
    }
}
