<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests\Feature;

use App\Models\Admin;
use App\Models\NotificationTemplate;
use App\Models\OfficialMessage;
use App\Models\User;
use App\Services\Notifications\NotificationTemplates;
use App\Services\Notifications\NotificationTypes;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Wallet\Support\WithdrawalSource;
use Modules\Wallet\Support\WithdrawalSources;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * The four places of UserWithdrawalController that tell the user of a decision (the personal approve and reject, and the agency
 * approve and reject): through the real admin route, a settled request writes ONE inbox row for the owner of the withdrawal, and the
 * same request sent again ("already completed") writes none. WalletNotificationsThroughNotifierTest calls the notifier directly, so it
 * cannot tell that a controller stopped calling it.
 */
final class WithdrawalDecisionNoticeRouteTest extends RegressionTestCase
{
    private ?WithdrawalSource $agencyBefore = null;

    private ?string $agencyOwnerBefore = null;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        NotificationTypes::flush();
        NotificationTemplate::query()->whereIn('key', ['wallet.withdrawal_approved', 'wallet.withdrawal_rejected'])->get()->each->delete();
        $manifest = json_decode((string) file_get_contents(base_path('Modules/Wallet/feature.json')), true);
        [$defs, $problems] = NotificationTemplates::parseSlot($manifest['slots']['notification_types'] ?? [], 'wallet');
        $this->assertSame([], $problems);
        NotificationTemplates::plant($defs, 'wallet');

        $this->agencyBefore = WithdrawalSources::get('agency');
        $this->agencyOwnerBefore = WithdrawalSources::registered()['agency'] ?? null;
        WithdrawalSources::register(new class implements WithdrawalSource {
            public function key(): string
            {
                return 'agency';
            }

            public function requesterSourceId(User $user): ?int
            {
                return null;
            }

            public function reserve(int $sourceId, int|float|string $amount, int $withdrawalId): void
            {
            }

            public function settle(int $sourceId, int|float|string $amount, bool $approved, int $withdrawalId): void
            {
            }
        }, $this->agencyOwnerBefore ?? 'wallet-test');

        $adminId = (int) DB::table('admin_users')->insertGetId([
            'email' => 'wdn-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'WDN', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs(Admin::find($adminId), 'admin');
        Auth::shouldUse('admin');
    }

    protected function tearDown(): void
    {
        WithdrawalSources::flush();
        if ($this->agencyBefore !== null) {
            WithdrawalSources::register($this->agencyBefore, (string) $this->agencyOwnerBefore);
        }
        parent::tearDown();
    }

    private function pending(bool $agency): array
    {
        $user = $this->makeUser(['lan' => 'en']);
        $row = ['user_id' => $user->id, 'amount' => 10, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()];
        if ($agency) {
            $row['agency_id'] = 1;
            DB::statement('SET FOREIGN_KEY_CHECKS=0');
        } else {
            DB::table('users_wallets')->updateOrInsert(['user_id' => $user->id], ['balance' => 10, 'pending_amount' => 10, 'created_at' => now(), 'updated_at' => now()]);
        }

        $id = (int) DB::table('user_withdrawals')->insertGetId($row);
        DB::statement('SET FOREIGN_KEY_CHECKS=1');

        return [$user, $id];
    }

    private function settle(int $id, string $verb)
    {
        return $this->postJson('/admin/wallet/withdrawals/' . $id . '/' . $verb, ['_token' => csrf_token()]);
    }

    private function inbox(User $user): int
    {
        return OfficialMessage::query()->where('user_id', $user->id)->count();
    }

    public static function sites(): array
    {
        return [
            'personal approve' => [false, 'approve', 'approved', 'has been approved'],
            'personal reject' => [false, 'reject', 'rejected', 'has been rejected'],
            'agency approve' => [true, 'approve', 'approved', 'has been approved'],
            'agency reject' => [true, 'reject', 'rejected', 'has been rejected'],
        ];
    }

    /** @dataProvider sites */
    public function test_a_settled_request_tells_its_owner_once_and_a_repeat_tells_nothing(bool $agency, string $verb, string $status, string $words): void
    {
        [$owner, $id] = $this->pending($agency);
        $other = $this->makeUser(['lan' => 'en']);

        $this->settle($id, $verb)->assertOk();

        $this->assertSame($status, (string) DB::table('user_withdrawals')->where('id', $id)->value('status'));
        $this->assertSame(1, $this->inbox($owner), 'one inbox row for the owner of the withdrawal');
        $this->assertStringContainsString($words, (string) OfficialMessage::query()->where('user_id', $owner->id)->value('content'));
        $this->assertSame(0, $this->inbox($other));

        $this->settle($id, $verb)->assertStatus(400)->assertJsonPath('message', __('This operation has already been completed'));

        $this->assertSame(1, $this->inbox($owner), 'the repeat wrote no second row');
    }
}
