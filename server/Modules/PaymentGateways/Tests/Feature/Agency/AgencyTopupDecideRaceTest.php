<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Feature\Agency;

use Illuminate\Support\Facades\DB;
use Modules\PaymentGateways\Services\ShippingAgencyCoinsEngine;
use Tests\Support\TwoProcessRace;
use Tests\TestCase;

/**
 * Two admins approve two DIFFERENT top-up requests of the SAME agency at the same instant, in two real PHP processes (committed rows, no shared connection). The
 * agency has room for one of them under the balance ceiling (9e15): the agencies row is locked before its balance is read, so exactly one is credited and the
 * other is refused with balance_full; without that lock both read the old balance, both pass, and the agency ends over the ceiling (Adam's L1 of the top-up
 * review). The request rows are locked one each, so only the agency row serializes the two.
 */
final class AgencyTopupDecideRaceTest extends TestCase
{
    private const WORKER = 'Modules/PaymentGateways/Tests/Support/agency_topup_decide_race_worker.php';

    private int $userId = 0;
    private int $agencyId = 0;
    /** @var list<int> */
    private array $requestIds = [];
    private int $start = 0;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->fail('this guard needs MySQL row locks; point DB_DATABASE at a migrated MySQL/MariaDB database.');
        }
        $this->userId = (int) \App\Models\User::factory()->create(['coin_balance' => 0])->id;
        $this->start = ShippingAgencyCoinsEngine::OWNER_TOP_UP_MAX_COINS - 10;
        $this->agencyId = (int) DB::table('agencies')->insertGetId([
            'name' => 'QA-RACE-' . uniqid(), 'app_owner_id' => $this->userId, 'type' => 2, 'status' => 1, 'is_frozen' => 0,
            'coins' => $this->start, 'pending_coins' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ([1, 2] as $n) {
            $this->requestIds[] = (int) DB::table('f_payment_gateways__agency_topup_requests')->insertGetId([
                'agency_id' => $this->agencyId, 'requester_id' => $this->userId, 'gateway_id' => 1, 'coin_id' => 1, 'coins' => 8, 'usd' => '1.0000', 'usd_due' => '1.0000',
                'receipt_path' => 'agency-topup/race-' . uniqid() . "-{$n}.png", 'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    protected function tearDown(): void
    {
        DB::table('charges')->where('agency_id', $this->agencyId)->delete();
        DB::table('f_payment_gateways__agency_topup_requests')->where('agency_id', $this->agencyId)->delete();
        DB::table('agencies')->where('id', $this->agencyId)->delete();
        DB::table('users')->where('id', $this->userId)->delete();
        parent::tearDown();
    }

    private function assertOneCredited(string $hold, string $follow, string $why): void
    {
        $this->assertSame('DONE', $hold, $why);
        $this->assertSame('EXC AgencyRequestRefused balance_full', $follow, $why);
        $this->assertSame($this->start + 8, (int) DB::table('agencies')->where('id', $this->agencyId)->value('coins'), $why . ': one request credited');
        $this->assertLessThanOrEqual(ShippingAgencyCoinsEngine::OWNER_TOP_UP_MAX_COINS, (int) DB::table('agencies')->where('id', $this->agencyId)->value('coins'), $why . ': never past the ceiling');
        $this->assertSame(1, DB::table('charges')->where('agency_id', $this->agencyId)->count(), $why . ': one ledger row');
        $this->assertSame(1, DB::table('f_payment_gateways__agency_topup_requests')->where('agency_id', $this->agencyId)->where('status', 'approved')->count(), $why);
        $this->assertSame(1, DB::table('f_payment_gateways__agency_topup_requests')->where('agency_id', $this->agencyId)->where('status', 'pending')->count(), $why . ': the refused one stays pending');
    }

    /** the holder reads the balance and stops; the follower then approves the other request: it must wait for the holder's commit and be refused */
    public function test_two_approvals_of_two_requests_hold_the_agency_row_and_only_one_fits_under_the_ceiling(): void
    {
        for ($round = 0; $round < 3; $round++) {
            DB::table('agencies')->where('id', $this->agencyId)->update(['coins' => $this->start]);
            DB::table('charges')->where('agency_id', $this->agencyId)->delete();
            DB::table('f_payment_gateways__agency_topup_requests')->where('agency_id', $this->agencyId)->update(['status' => 'pending', 'decided_by' => null, 'ledger_charge_id' => null]);

            $r = TwoProcessRace::run(
                base_path(self::WORKER),
                [$this->requestIds[0], 77, 'hold'],
                [$this->requestIds[1], 78, 'follow'],
                rounds: 1,
                options: ['ready' => true, 'timeout' => 240],
            )[0];

            foreach (['a', 'b'] as $side) {
                $this->assertFalse($r[$side]['timed_out'], "round {$round}: worker {$side} never finished. " . $r[$side]['stderr']);
            }
            $this->assertOneCredited((string) $r['a']['out'], (string) $r['b']['out'], "round {$round}: " . json_encode([$r['a']['out'], $r['b']['out'], $r['a']['stderr'], $r['b']['stderr']]));
        }
    }

    /** the free race (no stop between the read and the write): never both credited, whichever order they land in */
    public function test_two_approvals_at_once_never_pass_the_ceiling(): void
    {
        $r = TwoProcessRace::run(base_path(self::WORKER), [$this->requestIds[0], 77], [$this->requestIds[1], 78], rounds: 1, options: ['ready' => true, 'timeout' => 240])[0];

        $outs = [(string) $r['a']['out'], (string) $r['b']['out']];
        sort($outs);
        $this->assertSame(['DONE', 'EXC AgencyRequestRefused balance_full'], $outs, json_encode($outs));
        $this->assertSame($this->start + 8, (int) DB::table('agencies')->where('id', $this->agencyId)->value('coins'));
    }
}
