<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

use Modules\AgencyApp\Transformers\Api\V1\AgencyCurrentMonthResource;
use Modules\Wallet\Jobs\UpdateUserWalletBalances;
use Modules\AgencyApp\Entities\Agency;
use Modules\AgencyApp\Entities\TargetGeneration;
use App\Models\User;
use Modules\AgencyApp\Services\Agencies\AgencyMembershipService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\AgencyApp\Transformers\Api\V1\FilterAgencyResource;
use Modules\Wallet\Helpers\WalletHelper;
use Tests\Support\FillsRows;
use Modules\AgencyApp\Tests\Support\LegacyNames\LegacyAgancyCurantMonthResource;
use Modules\AgencyApp\Tests\Support\LegacyNames\LegacyAgencyMembership;
use Modules\AgencyApp\Tests\Support\LegacyNames\LegacyFilterAgancyResource;

/**
 * voice-room/meow-live-backend#458: the internal money names were corrected (Agancy/Curant in
 * class and method names, $agencySallary in variables, the WalletHelper array keys). None of that
 * is allowed to move a number or a response, so the frozen pre-#458 code (tests/Support/LegacyNames)
 * and the live code run over the same rows and must answer the same, byte for byte.
 */
class InternalMoneyNamesParityTest extends AgencyRegressionTestCase
{
    use FillsRows;

    private int $agencyId;

    private User $owner;

    private User $host;

    private User $outsider;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['agency_user_jobs', 'user_target_earnings', 'targets', 'users_wallets', 'wallet_logs', 'gift_logs'] as $t) {
            if (! Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing in the test DB.");
            }
        }

        $this->owner = $this->makeUser(['name' => 'QA458 owner']);
        $this->host = $this->makeUser(['name' => 'QA458 host']);
        $this->outsider = $this->makeUser(['name' => 'QA458 outsider']);
        $this->agencyId = $this->insertAgency(['type' => 1, 'app_owner_id' => $this->owner->id, 'name' => 'QA458 agency']);
        $this->owner->forceFill(['agency_id' => $this->agencyId, 'uid' => $this->owner->id])->save();
        $this->host->forceFill(['agency_id' => $this->agencyId, 'uid' => $this->host->id])->save();

        // a commission ladder, so the owner's share is a real percentage of the agency's earnings
        TargetGeneration::startNew(array_map(
            fn ($tier) => ['diamonds' => $tier[0] * 100, 'usd' => $tier[0], 'agency_share' => $tier[1], 'db_percentage' => 10, 'app_profit_percentage' => 30, 'hours' => 0, 'days' => 0, 'moment' => '0', 'reel' => '0'],
            [[10, 15], [50, 25], [200, 35]]
        ), now()->subDay());

        foreach ([[(int) date('Y'), (int) date('n')], [2026, 2], [2025, 12]] as [$year, $month]) {
            foreach ([[$this->host, 41.375, 17.5025, 6.25], [$this->owner, 12.125, 9.99, 1.5]] as [$user, $salary, $agencySalary, $bd]) {
                $this->fillRow('user_target_earnings', [
                    'user_id' => $user->id, 'user_agency_id' => $this->agencyId, 'month' => $month, 'year' => $year,
                    'earning_usd' => $salary * ($month % 3 + 1), 'agency_earning_usd' => $agencySalary * ($month % 4 + 1), 'bd_commission_usd' => $bd,
                ]);
            }
        }
    }

    // ------------------------------------------------------------------ the membership history

    public function test_the_usd_history_is_the_number_the_old_method_returned(): void
    {
        $periods = [[null, null], [date('m'), date('Y')], [2, 2026], [12, 2025], [7, 2024]];

        foreach ([$this->owner, $this->host, $this->outsider] as $user) {
            foreach ($periods as [$month, $year]) {
                $this->assertSame(
                    LegacyAgencyMembership::CurantUsdHistoryOwner($user->id, $month, $year),
                    AgencyMembershipService::currentUsdHistoryOwner($user->id, $month, $year),
                    "user {$user->name}, period " . json_encode([$month, $year])
                );
            }
        }
        // the fixture is not vacuous: the owner and the host both have a number to report
        $this->assertGreaterThan(0, AgencyMembershipService::currentUsdHistoryOwner($this->owner->id, 2, 2026));
        $this->assertGreaterThan(0, AgencyMembershipService::currentUsdHistoryOwner($this->host->id, 2, 2026));
        $this->assertSame(
            LegacyAgencyMembership::CurantUsdHistoryOwner(999999999, 2, 2026),
            AgencyMembershipService::currentUsdHistoryOwner(999999999, 2, 2026),
            'a user that does not exist'
        );
    }

    public function test_the_month_resource_answers_what_the_old_resource_answered(): void
    {
        foreach ([$this->owner, $this->host, $this->outsider] as $user) {
            foreach ([[(int) date('n'), (int) date('Y')], [2, 2026], [12, 2025]] as [$month, $year]) {
                $row = User::find($user->id);
                $row->month = $month;
                $row->year = $year;
                $row->monthly_diamond_received = 123456;

                $old = (new LegacyAgancyCurantMonthResource($row))->toArray(request());
                $new = (new AgencyCurrentMonthResource($row))->toArray(request());

                $this->assertNotEmpty($new);
                // special-id-v1 added these keys ON PURPOSE (SpecialIdPresenter::fields); every key the old resource had must still
                // answer the same value, whatever the order the keys come in
                $addedOnPurpose = ['original_uid', 'special_value', 'special_ware_id', 'id_style', 'special_id_image', 'special_color', 'image_color'];
                $kept = array_diff_key($new, array_flip($addedOnPurpose));
                // and one renamed on purpose: the wire keys (04ee9eca71, 10-26) took `special_id` out of the id fields, the ware id it held
                // answers as special_ware_id, from the special id feature while it is on
                $this->assertSame($old['special_id'], $new['special_ware_id'] ?? 0, "{$user->name}: the old special_id is special_ware_id now");
                unset($old['special_id']);
                ksort($kept);
                ksort($old);
                $this->assertSame(json_encode($old), json_encode($kept), "{$user->name} {$year}-{$month}");
                $this->assertSame((string) $user->uid, (string) $new['uid'], 'and the new keys are really there');
            }
        }
    }

    // ------------------------------------------------------------------ the agency filter resource

    public function test_the_filter_resource_answers_what_the_old_resource_answered(): void
    {
        foreach ([$this->host, $this->owner] as $i => $member) {
            $this->fillRow('gift_logs', ['sender_id' => $this->outsider->id, 'receiver_id' => $member->id, 'giftPrice' => 100 + $i * 55, 'agency_id' => $this->agencyId]);
        }

        $viewer = $this->outsider;
        request()->setUserResolver(fn () => $viewer);
        $agency = Agency::with(['giftLogs.receiver', 'members', 'joinRequests', 'owner.profile', 'admins'])->findOrFail($this->agencyId);

        $old = (new LegacyFilterAgancyResource($agency))->resolve(request());
        $newArray = (new FilterAgencyResource($agency))->resolve(request());
        $new = json_encode($newArray);

        $this->assertNotSame('null', $new);
        $this->assertStringContainsString('QA458 agency', $new);
        $this->assertSame(json_encode($old), json_encode($newArray));
        // the stars are the receivers' own rows (id, name, exp), not blanks
        $stars = json_decode($new, true)['star'];
        $this->assertSame([$this->owner->id, $this->host->id], array_column($stars, 'id'));
        $this->assertSame(['155', '100'], array_column($stars, 'exp'));
    }

    // ------------------------------------------------------------------ WalletHelper keys

    private function snapshot(int $userId, int $agencyId): array
    {
        $wallet = DB::table('users_wallets')->where('user_id', $userId)->first();
        $agencyWallet = DB::table('agency_wallets')->where('agency_id', $agencyId)->first();

        return [
            'user' => $wallet ? [(string) $wallet->balance, (string) $wallet->cut_amount] : null,
            'agency' => $agencyWallet ? (string) $agencyWallet->balance : null,
            'logs' => DB::table('wallet_logs')->where('user_id', $userId)->orderBy('id')->get(['amount', 'type'])->map(fn ($l) => [(string) $l->amount, $l->type])->all(),
        ];
    }

    public function test_the_wallet_credit_is_the_same_under_the_old_and_the_new_keys(): void
    {
        $steps = [[41.3750, 17.5025, 6.25, 0, 0, 0], [58.0001, 20.0000, 7.75, 41.3750, 17.5025, 6.25], [10.0000, 0, 0, 58.0001, 20.0000, 7.75]];

        $userA = $this->makeUser();
        $userB = $this->makeUser();
        $agencyA = $this->insertAgency(['type' => 1, 'app_owner_id' => $this->makeUser()->id]);
        $agencyB = $this->insertAgency(['type' => 1, 'app_owner_id' => $this->makeUser()->id]);

        foreach ($steps as $i => [$u, $a, $b, $ou, $oa, $ob]) {
            WalletHelper::addAllBalancesByDiffs($userA->id, ['sallary' => $u, 'agency_sallary' => $a, 'dB' => $b], ['sallary' => $ou, 'agency_sallary' => $oa, 'dB' => $ob], $agencyA, 'qa', 77, "op-a-{$i}"); // legacy-alias
            WalletHelper::addAllBalancesByDiffs($userB->id, ['user_target_earning' => $u, 'agency_target_earning' => $a, 'bd_commission' => $b], ['user_target_earning' => $ou, 'agency_target_earning' => $oa, 'bd_commission' => $ob], $agencyB, 'qa', 77, "op-b-{$i}");
        }

        $old = $this->snapshot($userA->id, $agencyA);
        $new = $this->snapshot($userB->id, $agencyB);

        $this->assertNotNull($old['user'], 'the fixture credited nothing');
        $this->assertNotNull($old['agency']);
        $this->assertSame($old, $new);
    }

    public function test_a_job_queued_with_the_old_keys_still_credits_after_the_deploy(): void
    {
        $user = $this->makeUser();
        $agency = $this->insertAgency(['type' => 1, 'app_owner_id' => $this->makeUser()->id]);

        // what the earnings observer dispatched before this release, as it sits in the queue
        $payload = serialize(new UpdateUserWalletBalances($user->id, ['sallary' => 25.5, 'agency_sallary' => 4.25, 'dB' => 1], ['sallary' => 0, 'agency_sallary' => 0, 'dB' => 0], $agency, 'qa', 9, 'op-queued')); // legacy-alias
        unserialize($payload)->handle();

        $this->assertSame('25.50', (string) DB::table('users_wallets')->where('user_id', $user->id)->value('balance'), 'a queued payload with the old keys credited the wrong amount');
        $this->assertSame('4.25', (string) DB::table('agency_wallets')->where('agency_id', $agency)->value('balance'));
    }

    public function test_the_new_keys_win_when_a_payload_carries_both(): void
    {
        $user = $this->makeUser();

        WalletHelper::addAllBalancesByDiffs($user->id, ['user_target_earning' => 10, 'sallary' => 99], ['user_target_earning' => 0, 'sallary' => 0], null, 'qa', 1, 'op-both'); // legacy-alias

        $this->assertSame('10.00', (string) DB::table('users_wallets')->where('user_id', $user->id)->value('balance'));
    }
}
