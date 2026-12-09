<?php

namespace Modules\AgencyApp\Tests\Feature\Withdrawal;

use App\Models\User;
use App\Services\SettingsService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\AgencyApp\Support\Withdrawal\HostWithdrawerKind;
use Modules\Withdrawal\Entities\WithdrawalMethod;
use Modules\Withdrawal\Services\WithdrawalRefused;
use Modules\Withdrawal\Services\WithdrawalService;
use Modules\Withdrawal\Support\WithdrawerKinds;
use Tests\TestCase;

/**
 * Adam 11-14: the add-on finds the host (seat) before its transaction. He leaves his agency from another connection while the request's
 * transaction runs, after that transaction has already read his row once (its snapshot then holds him in the agency): the hold reads his row
 * again as it is now, under its lock, and refuses. A plain read there would answer from the snapshot and hold dollars for a user who is in
 * no agency.
 *
 * A committing class: the leave comes from a second connection, so the fixtures have to be committed; tearDown takes them back.
 */
final class HostWithdrawalLeaveRaceTest extends TestCase
{
    private ?\Illuminate\Database\Connection $other = null;

    private ?WithdrawalMethod $method = null;

    private int $host = 0;

    /** @var array<string, ?string> the window settings as they were (null: no row) */
    private array $settings = [];

    protected function setUp(): void
    {
        parent::setUp();
        if (! class_exists(WithdrawerKinds::class) || ! Schema::hasTable('f_withdrawal__methods') || ! Schema::hasTable('users_wallets')) {
            $this->markTestSkipped('needs the withdrawal add-on installed (its tables): feature:install withdrawal');
        }
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        foreach ([WithdrawalService::WINDOW_FROM, WithdrawalService::WINDOW_TO] as $key) {
            $this->settings[$key] = DB::table('settings')->where('key', $key)->value('value');
        }
        $this->appFeature = DB::table('app_features')->where('slug', 'withdrawal')->first();
        DB::table('app_features')->updateOrInsert(['slug' => 'withdrawal'], ['name' => 'Withdrawal', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        WithdrawerKinds::flush();
        WithdrawerKinds::register(new HostWithdrawerKind(), 'agencies');
        $user = User::create(['name' => 'wd-race-' . uniqid(), 'uid' => 'WDR' . random_int(1000000, 9999999), 'email' => uniqid('wdr') . '@example.test']);
        $this->host = (int) $user->id;
        DB::table('users')->where('id', $this->host)->update(['agency_id' => 987654, 'is_host' => 1, 'type_user' => 1, 'earnings_transfer_enabled' => 0]);
        DB::table('users_wallets')->updateOrInsert(['user_id' => $this->host], ['balance' => '100.00', 'cut_amount' => 0, 'pending_amount' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $this->method = WithdrawalMethod::create(['name' => 'Bank', 'name_en' => 'Bank transfer', 'fee_percent' => 0, 'min_amount' => 1, 'is_active' => true]);
        $settings = app(SettingsService::class);
        $settings->set(WithdrawalService::WINDOW_FROM, 1);
        $settings->set(WithdrawalService::WINDOW_TO, 31);
        Cache::forget('all_settings');
    }

    private ?object $appFeature = null;

    protected function tearDown(): void
    {
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        if ($this->other !== null) {
            while ($this->other->transactionLevel() > 0) {
                $this->other->rollBack();
            }
            $this->other->disconnect();
        }
        if ($this->host > 0) {
            DB::table('f_withdrawal__requests')->where('requester_id', $this->host)->delete();
            DB::table('users_wallets')->where('user_id', $this->host)->delete();
            DB::table('users')->where('id', $this->host)->delete();
        }
        if ($this->method !== null) {
            DB::table('f_withdrawal__methods')->where('id', $this->method->id)->delete();
        }
        foreach ($this->settings as $key => $value) {
            $value === null ? DB::table('settings')->where('key', $key)->delete() : DB::table('settings')->where('key', $key)->update(['value' => $value]);
        }
        if ($this->appFeature !== null) {
            DB::table('app_features')->where('slug', 'withdrawal')->update(['status' => $this->appFeature->status]);
        } elseif ($this->host > 0) {
            DB::table('app_features')->where('slug', 'withdrawal')->delete();
        }
        WithdrawerKinds::flush();
        Cache::forget('all_settings');
        parent::tearDown();
    }

    /** @return list<string> balance, pending */
    private function wallet(): array
    {
        $w = DB::table('users_wallets')->where('user_id', $this->host)->first();

        return [number_format((float) $w->balance, 2, '.', ''), number_format((float) $w->pending_amount, 2, '.', '')];
    }

    public function test_a_host_who_leaves_from_another_connection_once_the_request_has_read_him_holds_nothing(): void
    {
        $this->assertAChangeFromElsewhereHoldsNothing(['agency_id' => 0, 'is_host' => 0, 'type_user' => 0]);
    }

    /**
     * W7 (Adam 11-14): the same race, and the user is deleted (still in his agency) instead of leaving it. The hold reads him again with
     * whereNull('deleted_at'): a deleted user's dollars are the app's profit (owner 11-13), never held for a withdrawal.
     */
    public function test_a_host_deleted_from_another_connection_once_the_request_has_read_him_holds_nothing(): void
    {
        $this->assertAChangeFromElsewhereHoldsNothing(['deleted_at' => now()]);
    }

    /** @param array<string, mixed> $change what the other connection writes on his row, committed, while the request runs */
    private function assertAChangeFromElsewhereHoldsNothing(array $change): void
    {
        $service = app(WithdrawalService::class);
        $host = User::query()->findOrFail($this->host);
        $quote = $service->quote($host, 'host', $this->method->id, '25')['quote_id'];

        config(['database.connections.qa_other' => config('database.connections.mysql')]);
        $this->other = DB::connection('qa_other');
        $fired = false;
        DB::connection()->beforeExecuting(function (string $sql) use (&$fired, $change) {
            if (! $fired && str_starts_with($sql, 'insert into `f_withdrawal__requests`')) {
                $fired = true;
                // the request's transaction reads him (its snapshot holds him in the agency, alive), then the change commits from elsewhere
                DB::table('users')->where('id', $this->host)->value('agency_id');
                $this->other->table('users')->where('id', $this->host)->update($change);
            }
        });

        try {
            $service->request($host, 'host', $this->method->id, '25', [], $quote);
            $this->fail('dollars were held for a user who is no host in an agency now');
        } catch (WithdrawalRefused $e) {
            $this->assertSame('not_allowed', $e->reason);
        }

        $this->assertTrue($fired, 'the change came while the request ran');
        $this->assertSame(0, DB::table('f_withdrawal__requests')->where('requester_id', $this->host)->count(), 'no request');
        $this->assertSame(['100.00', '0.00'], $this->wallet(), 'nothing held');
    }
}
