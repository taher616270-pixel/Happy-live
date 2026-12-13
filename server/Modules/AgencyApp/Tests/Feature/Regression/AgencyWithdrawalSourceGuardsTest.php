<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

use Modules\AgencyApp\Services\Agencies\AgencyWithdrawalSource;
use Modules\AgencyApp\Services\AgencyWalletHelper;
use Illuminate\Support\Facades\DB;
use Modules\Wallet\Helpers\WalletHelper;

/**
 * The guards of AgencyWithdrawalSource::requesterSourceId (only the owner or a requestManger OF THAT agency opens its wallet)
 * and the ledger link (every agency_wallet_logs row of a withdrawal, the hold and the settlement, names the withdrawal).
 */
class AgencyWithdrawalSourceGuardsTest extends AgencyRegressionTestCase
{
    use \Tests\Concerns\LogsInPanelAdministrator;

    private function job(int $agencyId, int $userId, string $type): void
    {
        DB::table('agency_user_jobs')->insert(['agency_id' => $agencyId, 'user_id' => $userId, 'type' => $type, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_member_with_a_non_manager_job_is_not_a_requester(): void
    {
        $agencyId = $this->insertAgency(['type' => 1, 'app_owner_id' => $this->makeUser()->id]);
        $member = $this->makeUser(['agency_id' => $agencyId]);
        $this->job($agencyId, $member->id, 'admin');

        $this->assertNull((new AgencyWithdrawalSource())->requesterSourceId($member->fresh()), 'a job that is not requestManger must not open the agency wallet');
    }

    public function test_a_manager_job_of_another_agency_does_not_open_this_agency_wallet(): void
    {
        $mine = $this->insertAgency(['type' => 1, 'app_owner_id' => $this->makeUser()->id]);
        $other = $this->insertAgency(['type' => 1, 'app_owner_id' => $this->makeUser()->id]);
        $member = $this->makeUser(['agency_id' => $mine]);
        $this->job($other, $member->id, 'requestManger');

        $this->assertNull((new AgencyWithdrawalSource())->requesterSourceId($member->fresh()), 'a requestManger job of ANOTHER agency must not open this one');
    }

    public function test_a_request_manager_of_his_own_agency_and_the_owner_are_requesters(): void
    {
        $owner = $this->makeUser();
        $agencyId = $this->insertAgency(['type' => 1, 'app_owner_id' => $owner->id]);
        $manager = $this->makeUser(['agency_id' => $agencyId]);
        $this->job($agencyId, $manager->id, 'requestManger');
        $source = new AgencyWithdrawalSource();

        $this->assertSame($agencyId, $source->requesterSourceId($manager->fresh()));
        $this->assertSame($agencyId, $source->requesterSourceId($owner->fresh()));
    }

    public function test_the_ledger_rows_of_a_withdrawal_point_back_at_it(): void
    {
        $owner = $this->makeUser();
        $agencyId = $this->insertAgency(['type' => 1, 'app_owner_id' => $owner->id]);
        AgencyWalletHelper::addBalance($agencyId, '500.00', 'agency_commission');
        $w = WalletHelper::createWithdrawal($owner->id, 100, DB::table('payment_withdraw_types')->insertGetId([
            'name' => 'P', 'name_en' => 'P', 'min_value' => 1, 'exchange_rate' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]), [], $agencyId);

        $this->assertSame((int) $w->id, (int) DB::table('agency_wallet_logs')->where('agency_id', $agencyId)->where('type', 'agency_withdrawal')->orderByDesc('id')->value('related_id'), 'the hold row names its withdrawal');

        $this->logInPanelAdministrator();
        $this->post(route('admin.withdrawals.approve', $w->id))->assertOk();
        $rows = DB::table('agency_wallet_logs')->where('agency_id', $agencyId)->where('type', 'agency_withdrawal')->pluck('related_id')->map(fn ($v) => (int) $v)->all();
        $this->assertCount(2, $rows, 'the hold and the settlement');
        $this->assertSame([(int) $w->id], array_values(array_unique($rows)), 'every ledger row of the withdrawal names it');
    }
}
