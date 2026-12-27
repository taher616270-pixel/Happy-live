<?php

namespace Modules\AgencyApp\Tests\Feature\Agencies;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\AgencyApp\Services\Agencies\AgencyDeletion;
use Modules\Wallet\Services\Ledger\CoinLedger;
use Tests\TestCase;

/**
 * Adam's review of the agency deletion's profit lines (11-14), taken into the module: a second deletion and a second settling write nothing
 * more and no member is charged (A1); late commissions: one line for one credit however often it comes, two operations of the same amount
 * are two lines, and a credit with no operation is told apart by its related id (A2); the same operation on two agencies is two lines (A3);
 * and by its amount, its type and its host too (L3, L5, L6: each one of them alone makes another credit).
 */
final class AgencyForfeitAdamReviewTest extends TestCase
{
    use DatabaseTransactions;

    private User $owner;
    private int $agency;
    private int $target;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->owner = User::factory()->create();
        $this->agency = $this->row($this->owner->id);
        $this->target = $this->row(User::factory()->create()->id);
        DB::table('users')->where('id', $this->owner->id)->update(['agency_id' => $this->agency]);
        (new \Modules\Wallet\Support\CoinRate())->change(10000, '10000', 1);
    }

    private function row(int $owner): int
    {
        Schema::disableForeignKeyConstraints();
        $id = (int) DB::table('agencies')->insertGetId([
            'name' => 'ADAM-' . uniqid(), 'type' => 1, 'country_id' => 0, 'app_owner_id' => $owner, 'coins' => 0,
            'phone' => (string) random_int(10000000, 99999999), 'phone_code' => '+20', 'status' => 1, 'is_frozen' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        Schema::enableForeignKeyConstraints();

        return $id;
    }

    private function lines(string $like)
    {
        return DB::table(CoinLedger::TABLE)->where('idempotency_key', 'like', $like)->where('leg_no', 1)->get();
    }

    public function test_A1_second_delete_and_second_settle_write_nothing_more_and_members_are_not_charged(): void
    {
        $m = User::factory()->create(['agency_id' => $this->agency, 'type_user' => 1, 'is_host' => 1]);
        DB::table('agency_wallets')->insert(['agency_id' => $this->agency, 'balance' => '4.00', 'cut_amount' => '0', 'pending_amount' => '0', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('agencies')->where('id', $this->agency)->update(['coins' => 5000]);

        app(AgencyDeletion::class)->delete($this->agency, $this->target);
        $this->assertCount(2, $this->lines('forfeit:agency:' . $this->agency . ':1:agencies:%'));
        try {
            app(AgencyDeletion::class)->delete($this->agency, $this->target);
        } catch (\Throwable $e) {
            // refused or no-op, both fine
        }
        $this->assertCount(2, $this->lines('forfeit:agency:' . $this->agency . ':1:agencies:%'), 'a second delete writes nothing');
        // settler run again on the emptied agency
        app(\Modules\AgencyApp\Services\Agencies\AgencySettler::class)($this->agency, 'x');
        $this->assertCount(2, $this->lines('forfeit:agency:' . $this->agency . ':1:agencies:%'));
        // nothing on any user's account
        $this->assertSame(0, DB::table(CoinLedger::TABLE)->whereIn('user_id', [$m->id, $this->owner->id])->where('reason', 'like', 'account_deleted_%')->count());
        $sum = (int) DB::table(CoinLedger::TABLE)->where('account_kind', 'agency')->where('account_ref', (string) $this->agency)->where('unit', 'usd')->sum('amount');
        $this->assertSame(-40000, $sum);
        $this->assertSame(0, (int) DB::table('agencies')->where('id', $this->agency)->value('coins'));
    }

    public function test_A2_late_commissions_idempotency_shape(): void
    {
        app(AgencyDeletion::class)->delete($this->agency, null);
        $call = fn ($amt, $op, $rel = null) => \App\Support\FeatureCalls::call('agency.credit_commission', null, $this->agency, $amt, 'agency_owner', $rel, $op, null);
        $like = 'forfeit:agency:' . $this->agency . ':1:agencies:agency_' . $this->agency . '_late_%';

        $call('2.0000', null, 77);
        $call('2.0000', null, 77);
        $this->assertCount(1, $this->lines($like), 'no operation id, same credit twice = one line');

        $call('2.0000', 'op-A');
        $call('2.0000', 'op-B');
        $call('2.0000', 'op-A');
        $this->assertCount(3, $this->lines($like), 'two real operations of the same amount are two lines, a repeat of op-A is not a third');

        $call('2.0000', null, 78);
        $this->assertCount(4, $this->lines($like), 'a different related id is another credit');

        $usd = (int) DB::table(CoinLedger::TABLE)->where('account_kind', 'agency')->where('account_ref', (string) $this->agency)->where('unit', 'usd')->sum('amount');
        $this->assertSame(-80000, $usd);
        $this->assertFalse(DB::table('agency_wallets')->where('agency_id', $this->agency)->where('balance', '>', 0)->exists());
        $this->assertSame(0, DB::table(CoinLedger::TABLE)->where('user_id', $this->owner->id)->where('reason', 'like', 'account_deleted_%')->count());
    }

    public function test_A3_other_agencys_late_credit_is_not_merged_with_this_one(): void
    {
        app(AgencyDeletion::class)->delete($this->agency, null);
        $other = $this->row(User::factory()->create()->id);
        DB::table('agencies')->where('id', $other)->update(['deleted_at' => now()]);
        foreach ([$this->agency, $other] as $a) {
            \App\Support\FeatureCalls::call('agency.credit_commission', null, $a, '1.5000', 'agency_owner', null, 'op-same', null);
        }
        $this->assertCount(1, $this->lines('forfeit:agency:' . $this->agency . ':1:agencies:%'));
        $this->assertCount(1, $this->lines('forfeit:agency:' . $other . ':1:agencies:%'));
    }
    /** a credit with no operation, on the deleted agency (the queue's job that was already waiting) */
    private function lateCredit(string $usd, string $type, int $relatedId, int $sourceUserId): void
    {
        \App\Support\FeatureCalls::call('agency.credit_commission', null, $this->agency, $usd, $type, $relatedId, null, $sourceUserId);
    }

    /** @return int the late lines written for two credits with no operation that differ in that one part of the key */
    private function lateLinesOfTwoCreditsThatDifferIn(array $first, array $second): int
    {
        app(AgencyDeletion::class)->delete($this->agency, null);
        $this->lateCredit(...$first);
        $this->lateCredit(...$second);

        return $this->lines('forfeit:agency:' . $this->agency . ':1:agencies:agency_' . $this->agency . '_late_%')->count();
    }

    /** L3: one target row credited twice with different amounts is two credits, not the first delivered again */
    public function test_L3_the_amount_is_part_of_the_late_key(): void
    {
        $this->assertSame(2, $this->lateLinesOfTwoCreditsThatDifferIn(['3.0000', 'agency_owner', 55, 9], ['2.0000', 'agency_owner', 55, 9]));
    }

    /** L5: the same amount on the same row for another kind of line is another credit */
    public function test_L5_the_type_is_part_of_the_late_key(): void
    {
        $this->assertSame(2, $this->lateLinesOfTwoCreditsThatDifferIn(['2.0000', 'agency_owner', 55, 9], ['2.0000', 'other_type', 55, 9]));
    }

    /** L6: the same amount on the same row from another host is another credit */
    public function test_L6_the_source_host_is_part_of_the_late_key(): void
    {
        $this->assertSame(2, $this->lateLinesOfTwoCreditsThatDifferIn(['2.0000', 'agency_owner', 55, 9], ['2.0000', 'agency_owner', 55, 10]));
    }

    /** and the same four again are one line: the key is what tells them apart, nothing random */
    public function test_the_same_credit_with_no_operation_twice_is_one_late_line(): void
    {
        $this->assertSame(1, $this->lateLinesOfTwoCreditsThatDifferIn(['2.0000', 'agency_owner', 55, 9], ['2.0000', 'agency_owner', 55, 9]));
    }
}
