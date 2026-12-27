<?php

namespace Modules\AgencyApp\Tests\Feature\Agencies;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Modules\AgencyApp\Actions\DeleteAgencyAction;
use Modules\AgencyApp\Entities\Agency;
use Modules\AgencyApp\Services\Agencies\AgencyDeletion;
use Modules\AgencyApp\Services\Agencies\AgencyDeletionRefused;
use Tests\TestCase;

/**
 * Owner 11-13: a host agency may be deleted again. Its members move to the agency the admin picks (refused with their count when none is
 * picked), nothing is deleted while dollars are held or the wallet queue still works, and the dollars its wallet can still pay become the
 * app's profit through wallet.record_forfeit before they are cut. A commission that arrives after the deletion is the app's profit too.
 */
class AgencyDeletionTest extends TestCase
{
    use DatabaseTransactions;

    private User $owner;

    private int $agency;

    private int $target;

    /** @var list<array<int, mixed>> the calls the fake ledger was given */
    private array $forfeits = [];

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->owner = User::factory()->create();
        $this->agency = $this->agencyRow(1, $this->owner->id);
        $this->target = $this->agencyRow(1, User::factory()->create()->id);
        DB::table('users')->where('id', $this->owner->id)->update(['agency_id' => $this->agency]);
    }

    private function agencyRow(int $type, ?int $owner): int
    {
        Schema::disableForeignKeyConstraints();
        $id = (int) DB::table('agencies')->insertGetId([
            'name' => 'QA-DELETE-' . uniqid(), 'type' => $type, 'country_id' => 0, 'app_owner_id' => $owner, 'coins' => 0,
            'phone' => (string) random_int(10000000, 99999999), 'phone_code' => '+20', 'status' => 1, 'is_frozen' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        Schema::enableForeignKeyConstraints();

        return $id;
    }

    private function member(): User
    {
        return User::factory()->create(['agency_id' => $this->agency, 'type_user' => 1, 'is_host' => 1]);
    }

    private function wallet(string $balance, string $cut = '0', string $pending = '0'): void
    {
        DB::table('agency_wallets')->insert(['agency_id' => $this->agency, 'balance' => $balance, 'cut_amount' => $cut, 'pending_amount' => $pending, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function deleted(): bool
    {
        return DB::table('agencies')->where('id', $this->agency)->whereNotNull('deleted_at')->exists();
    }

    /** the feature calls changed for one case and put back whatever happens (the registry is static) */
    private function withLedger(?callable $ledger, callable $run): void
    {
        $calls = new \ReflectionProperty(\App\Support\FeatureCalls::class, 'calls');
        $saved = $calls->getValue();
        try {
            $list = $saved;
            if ($ledger === null) {
                unset($list['wallet.record_forfeit']);
            } else {
                $list['wallet.record_forfeit'] = ['owner' => 'wallet', 'fn' => $ledger];
            }
            $calls->setValue(null, $list);
            $run();
        } finally {
            $calls->setValue(null, $saved);
        }
    }

    private function fakeLedger(): callable
    {
        return function (...$args) {
            $this->assertGreaterThan(0, DB::transactionLevel(), 'the line is written inside the deletion\'s transaction');
            $this->forfeits[] = $args;

            return 'qa-txn';
        };
    }

    private function refusal(callable $delete): string
    {
        try {
            $delete();
        } catch (AgencyDeletionRefused $refused) {
            return $refused->getMessage();
        }
        $this->fail('the deletion was not refused');
    }

    public function test_an_empty_agency_is_deleted_and_its_owner_leaves_it(): void
    {
        $done = app(AgencyDeletion::class)->delete($this->agency, null);

        $this->assertSame(['moved' => 0, 'forfeited_usd' => '0.00'], $done);
        $this->assertTrue($this->deleted());
        $this->assertSame(0, (int) DB::table('users')->where('id', $this->owner->id)->value('agency_id'), 'the observer took the owner out');
    }

    public function test_an_agency_with_members_and_no_target_is_refused_with_their_count_and_nothing_changes(): void
    {
        $a = $this->member();
        $b = $this->member();

        foreach ([null, $this->agency, 999999999, $this->agencyRow(2, null)] as $bad) {
            $message = $this->refusal(fn () => app(AgencyDeletion::class)->delete($this->agency, $bad));
            $this->assertSame(__('agencyapp::dashboard.delete_agency_needs_a_target', ['count' => 2]), $message, 'target ' . var_export($bad, true));
        }
        $deletedTarget = $this->agencyRow(1, null);
        DB::table('agencies')->where('id', $deletedTarget)->update(['deleted_at' => now()]);
        $this->refusal(fn () => app(AgencyDeletion::class)->delete($this->agency, $deletedTarget));

        $this->assertFalse($this->deleted());
        $this->assertSame([$this->agency, $this->agency], [(int) $a->fresh()->agency_id, (int) $b->fresh()->agency_id]);
    }

    public function test_the_members_move_to_the_target_the_owner_does_not(): void
    {
        $a = $this->member();
        $b = $this->member();

        $done = app(AgencyDeletion::class)->delete($this->agency, $this->target);

        $this->assertSame(2, $done['moved']);
        $this->assertSame([$this->target, $this->target], [(int) $a->fresh()->agency_id, (int) $b->fresh()->agency_id]);
        $this->assertSame(0, (int) $this->owner->fresh()->agency_id, 'the owner is no member to move');
        $this->assertSame(2, DB::table('users_joined_agencies')->where('agency_id', $this->target)->whereNull('leave_date')->whereIn('user_id', [$a->id, $b->id])->count());
        $this->assertTrue($this->deleted());
    }

    public function test_a_hold_or_a_busy_wallet_queue_refuses_the_deletion(): void
    {
        $this->wallet('50', '0', '10');
        $this->assertSame(__('agencyapp::dashboard.delete_agency_has_a_hold', ['usd' => '10.00']), $this->refusal(fn () => app(AgencyDeletion::class)->delete($this->agency, null)));
        DB::table('agency_wallets')->where('agency_id', $this->agency)->update(['pending_amount' => 0, 'balance' => 0]);

        Queue::fake();
        Queue::pushOn(AgencyDeletion::QUEUE, 'QA\\WaitingWalletJob');
        $this->assertSame(__('agencyapp::dashboard.delete_agency_wallet_busy'), $this->refusal(fn () => app(AgencyDeletion::class)->delete($this->agency, null)));
        $this->assertFalse($this->deleted());
    }

    public function test_the_dollars_left_are_refused_without_the_ledger_and_need_no_owner(): void
    {
        $this->wallet('40.25', '10.00');
        $this->withLedger(null, function () {
            $this->assertSame(__('agencyapp::dashboard.delete_agency_no_forfeit', ['usd' => '30.25']), $this->refusal(fn () => app(AgencyDeletion::class)->delete($this->agency, null)));
        });
        $this->assertSame([], $this->forfeits);
        $this->assertFalse($this->deleted());
        $this->assertEquals(10, (float) DB::table('agency_wallets')->where('agency_id', $this->agency)->value('cut_amount'), 'nothing cut');

        // an agency whose owner left (no owner, and he is no member either): the line sits on the agency's own account, so no owner is needed
        DB::table('agencies')->where('id', $this->agency)->update(['app_owner_id' => null]);
        DB::table('users')->where('id', $this->owner->id)->update(['agency_id' => 0]);
        $this->withLedger($this->fakeLedger(), fn () => app(AgencyDeletion::class)->delete($this->agency, null));
        $this->assertSame([[null, 'usd', '30.25', 'account_deleted_agency_' . $this->agency, 'forfeit:agency:' . $this->agency . ':1:agencies:agency_' . $this->agency]], $this->forfeits);
        $this->assertTrue($this->deleted());
    }

    /**
     * Adam 11-14: the coins' line names the AGENCY as its account, never its owner (on 1feaed8dff the owner was sent as the user, and only the
     * real wallet refused it). The fake ledger records the call as it is made: the agency's id, the coins, the reason and the key of the agency.
     */
    public function test_the_coins_line_is_given_the_agency_not_its_owner(): void
    {
        $this->assertNotSame($this->agency, $this->owner->id, 'the agency and its owner have different ids, so the argument tells them apart');
        DB::table('agencies')->where('id', $this->agency)->update(['coins' => 5000]);

        $this->withLedger($this->fakeLedger(), fn () => app(AgencyDeletion::class)->delete($this->agency, null));

        $coins = array_values(array_filter($this->forfeits, fn (array $call) => ($call[1] ?? null) === 'coins'));
        $this->assertSame([[null, 'coins', 5000, 'account_deleted_agency_coins_' . $this->agency, 'forfeit:agency:' . $this->agency . ':1:agencies:agency_coins_' . $this->agency]], $coins);
        $this->assertNotContains($this->owner->id, array_column($this->forfeits, 0), 'no line is given the owner');
        $this->assertSame(0, (int) DB::table('agencies')->where('id', $this->agency)->value('coins'));
    }

    public function test_the_dollars_left_become_the_apps_profit_then_leave_the_wallet(): void
    {
        $this->wallet('40.25', '10.00');
        $this->withLedger($this->fakeLedger(), function () {
            $done = app(AgencyDeletion::class)->delete($this->agency, null);
            $this->assertSame('30.25', $done['forfeited_usd']);
        });

        $this->assertSame([[null, 'usd', '30.25', 'account_deleted_agency_' . $this->agency, 'forfeit:agency:' . $this->agency . ':1:agencies:agency_' . $this->agency]], $this->forfeits);
        $row = DB::table('agency_wallets')->where('agency_id', $this->agency)->first();
        $this->assertSame('0.00', bcsub(bcsub((string) $row->balance, (string) $row->cut_amount, 2), (string) $row->pending_amount, 2), 'the wallet can pay nothing more');
        $this->assertTrue(DB::table('agency_wallet_logs')->where('agency_id', $this->agency)->where('type', 'account_deleted')->exists(), 'the cut has its log line');
        $this->assertTrue($this->deleted());
    }

    /** the agency's line in the real ledger under its key (leg 1), null when none */
    private function realLine(string $thing): ?object
    {
        return DB::table(\Modules\Wallet\Services\Ledger\CoinLedger::TABLE)->where('idempotency_key', 'forfeit:agency:' . $this->agency . ':1:agencies:' . $thing)->where('leg_no', 1)->first();
    }

    /** the real wallet answers (this feature requires it): its absence is a failure here, never a skip that hides the path */
    private function realLedger(): void
    {
        $this->assertTrue(\App\Support\FeatureCalls::has('wallet.record_forfeit'), 'the wallet answers wallet.record_forfeit (agencies requires wallet@^1.22.45)');
    }

    public function test_the_real_ledger_writes_the_profit_line(): void
    {
        $this->realLedger();
        $this->wallet('12.50');

        app(AgencyDeletion::class)->delete($this->agency, null);

        $line = DB::table(\Modules\Wallet\Services\Ledger\CoinLedger::TABLE)->where('idempotency_key', 'forfeit:agency:' . $this->agency . ':1:agencies:agency_' . $this->agency)->where('leg_no', 1)->first();
        $this->assertNotNull($line, 'the profit line is in the ledger');
        $this->assertSame(['agency', (string) $this->agency], [$line->account_kind, (string) $line->account_ref], 'on the agency\'s own account, not its owner\'s');
        $this->assertSame('account_deleted_agency_' . $this->agency, $line->reason);
        $this->assertSame(-125000, (int) $line->amount, '12.50 dollars in 1/10000');
    }

    /**
     * Mariam 11-14 (on 1feaed8dff the deletion sent the owner as the user, and the real wallet refused him: "this account is not being deleted
     * now"; the fake ledger hid it). On the real wallet: an agency with members, coins and dollars is deleted, its members move, and both lines
     * sit on the agency's own account, none on its owner's.
     */
    public function test_the_real_ledger_takes_the_coins_and_the_dollars_of_an_agency_whose_members_move(): void
    {
        $this->realLedger();
        (new \Modules\Wallet\Support\CoinRate())->change(10000, '10000', 1);
        $member = $this->member();
        $this->wallet('4.00');
        DB::table('agencies')->where('id', $this->agency)->update(['coins' => 5000]);

        $done = app(AgencyDeletion::class)->delete($this->agency, $this->target);

        $this->assertSame(['moved' => 1, 'forfeited_usd' => '4.00'], $done);
        $this->assertSame($this->target, (int) DB::table('users')->where('id', $member->id)->value('agency_id'));
        $usd = $this->realLine('agency_' . $this->agency);
        $coins = $this->realLine('agency_coins_' . $this->agency);
        $this->assertNotNull($usd, 'the dollars\' line is in the ledger');
        $this->assertNotNull($coins, 'the coins\' line is in the ledger');
        $this->assertSame(['agency', (string) $this->agency, 'usd', -40000], [$usd->account_kind, (string) $usd->account_ref, $usd->unit, (int) $usd->amount]);
        $this->assertSame(['agency', (string) $this->agency, 'coin', -5000, 'account_deleted_agency_coins_' . $this->agency], [$coins->account_kind, (string) $coins->account_ref, $coins->unit, (int) $coins->amount, $coins->reason]);
        $this->assertNull($usd->user_id, 'not on a user\'s account');
        $this->assertNull($coins->user_id, 'not on a user\'s account');
        $this->assertFalse(DB::table(\Modules\Wallet\Services\Ledger\CoinLedger::TABLE)->where('user_id', $this->owner->id)->where('reason', 'like', 'account_deleted_%')->exists(), 'nothing on the owner\'s account');
        $this->assertSame(0, (int) DB::table('agencies')->where('id', $this->agency)->value('coins'));
        $this->assertTrue($this->deleted());
    }

    /** a commission that lands after the deletion, delivered twice with its operation, is ONE profit line on the real wallet, on the agency's account */
    public function test_a_late_commission_on_the_real_ledger_is_one_line_however_often_it_is_delivered(): void
    {
        $this->realLedger();
        app(AgencyDeletion::class)->delete($this->agency, null);

        \App\Support\FeatureCalls::call('agency.credit_commission', null, $this->agency, '3.5000', 'agency_owner', null, 'op-qa-real-1', null);
        \App\Support\FeatureCalls::call('agency.credit_commission', null, $this->agency, '3.5000', 'agency_owner', null, 'op-qa-real-1', null);

        $lines = DB::table(\Modules\Wallet\Services\Ledger\CoinLedger::TABLE)->where('idempotency_key', 'like', 'forfeit:agency:' . $this->agency . ':1:agencies:agency_' . $this->agency . '_late_%')->where('leg_no', 1)->get();
        $this->assertCount(1, $lines, 'one line for one credit delivered twice');
        $this->assertSame(['agency', (string) $this->agency, -35000], [$lines[0]->account_kind, (string) $lines[0]->account_ref, (int) $lines[0]->amount]);
        $this->assertNull($lines[0]->user_id);
        $this->assertFalse(DB::table('agency_wallets')->where('agency_id', $this->agency)->where('balance', '>', 0)->exists(), 'nothing landed in the dead wallet');
    }

    public function test_a_commission_that_arrives_after_the_deletion_is_the_apps_profit(): void
    {
        app(AgencyDeletion::class)->delete($this->agency, null);

        $this->withLedger($this->fakeLedger(), function () {
            \App\Support\FeatureCalls::call('agency.credit_commission', null, $this->agency, '3.5000', 'agency_owner', null, 'op-qa-1', null);
        });

        $this->assertCount(1, $this->forfeits);
        [$user, $unit, $usd, $reason, $key] = $this->forfeits[0];
        $this->assertSame([null, 'usd', '3.5000'], [$user, $unit, $usd]);
        $this->assertMatchesRegularExpression('/^account_deleted_agency_' . $this->agency . '_late_[0-9a-f]{12}$/', $reason);
        $this->assertSame('forfeit:agency:' . $this->agency . ':1:agencies:' . substr($reason, strlen('account_deleted_')), $key);
        $this->assertFalse(DB::table('agency_wallets')->where('agency_id', $this->agency)->where('balance', '>', 0)->exists(), 'nothing landed in the dead wallet');

        // a live agency is credited as before, with no profit line
        $this->forfeits = [];
        $this->withLedger($this->fakeLedger(), function () {
            \App\Support\FeatureCalls::call('agency.credit_commission', null, $this->target, '2.0000', 'agency_owner', null, 'op-qa-2', null);
        });
        $this->assertSame([], $this->forfeits);
        $this->assertEquals(2, (float) DB::table('agency_wallets')->where('agency_id', $this->target)->value('balance'));
    }

    /** item 2 of 6b: the agency's balances are settled through the base's port, by this feature, and it declares so */
    public function test_the_agencies_feature_settles_its_agencies_through_the_base_port(): void
    {
        $this->assertContains('agencies', app(\App\Support\Account\AccountForfeiters::class)->featuresFor('agency'));
        $manifest = json_decode((string) file_get_contents(base_path('Modules/AgencyApp/feature.json')), true);
        $this->assertSame(['agency'], $manifest['account_settlers'] ?? null);
    }

    /** the settler itself refuses an agency that still has members (a run that does not come through the deletion's move), nothing written */
    public function test_the_settler_refuses_an_agency_that_still_has_members(): void
    {
        $this->wallet('8.00');
        $member = User::factory()->create(['agency_id' => $this->agency]);
        $this->withLedger($this->fakeLedger(), function () {
            try {
                app(\App\Support\Account\AccountForfeiters::class)->run('agency', $this->agency);
                $this->fail('an agency with members was settled');
            } catch (\App\Support\Account\AccountForfeitRefused $e) {
                $this->assertSame(__('agencyapp::dashboard.delete_agency_needs_a_target', ['count' => \Modules\AgencyApp\Services\Agencies\AgencyMembersMove::count($this->agency)]), $e->getMessage());
            }
        });
        $this->assertSame([], $this->forfeits);
        $this->assertSame($this->agency, (int) DB::table('users')->where('id', $member->id)->value('agency_id'));
    }

    /** a second settling of a deleted agency finds nothing to give up and writes nothing */
    public function test_a_second_settling_of_a_deleted_agency_writes_nothing(): void
    {
        $this->wallet('6.00');
        $this->withLedger($this->fakeLedger(), function () {
            app(AgencyDeletion::class)->delete($this->agency, null);
            $this->assertSame([], app(\App\Support\Account\AccountForfeiters::class)->run('agency', $this->agency));
        });
        $this->assertCount(1, $this->forfeits);
    }

    public function test_only_the_platform_panel_with_the_permission_deletes(): void
    {
        $model = Agency::query()->findOrFail($this->agency);
        $action = new DeleteAgencyAction($this->agency);
        $admin = fn (string $type, bool $all, bool $perm) => new class ($type, $all, $perm) {
            public function __construct(public string $type, private bool $all, private bool $perm)
            {
            }

            public function can($p): bool
            {
                return $p === '*' ? $this->all : ($p === 'agencies.delete-agency' && $this->perm);
            }

            public function isAdministrator(): bool
            {
                return false;
            }
        };

        $this->assertTrue($action->authorize($admin('employee', true, false), $model), 'the platform admin');
        $this->assertTrue($action->authorize($admin('employee', false, true), $model), 'a staff account with the permission');
        $this->assertFalse($action->authorize($admin('employee', false, false), $model), 'a staff account without it');
        $this->assertFalse($action->authorize($admin('country', true, true), $model), 'a country account');
        $this->assertFalse($action->authorize($admin('region', true, true), $model), 'a region account');
    }
}
