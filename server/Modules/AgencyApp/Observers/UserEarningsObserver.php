<?php

namespace Modules\AgencyApp\Observers;

use Modules\AgencyApp\Entities\Agency;
use Modules\AgencyApp\Entities\UserTargetEarning;
use Modules\AgencyApp\Entities\AgencyTargetEarning;
use Modules\AgencyApp\Jobs\SendTargetAchievedMessage;
use Modules\Wallet\Jobs\UpdateUserWalletBalances;
use Illuminate\Support\Str;

class UserEarningsObserver
{
    public function updated(UserTargetEarning $userSalary)
    {
        
        $this->updateOrCreateAgencySalary($userSalary);
    }

    public function saved(UserTargetEarning $userSalary)
    {   
        $this->updateOrCreateAgencySalary($userSalary);
    }

    public function creating(UserTargetEarning $userSalary)
    {
        $originalDbValue = $userSalary->getOriginal('bd_commission_usd');


        if (!$userSalary->extras) $userSalary->extras = '';
        $this->updateOrCreateAgencySalary($userSalary);
        $this->updateBdHostSalary($userSalary,$originalDbValue);

        $newData = [
            'user_target_earning' => $userSalary->earning_usd,
            'agency_target_earning' => $userSalary->agency_earning_usd,
            'bd_commission' => $userSalary->bd_commission_usd,
        ];
        
        $oldData = [
            'user_target_earning' => $userSalary->getOriginal('earning_usd') ?? 0,
            'agency_target_earning' => $userSalary->getOriginal('agency_earning_usd') ?? 0,
            'bd_commission' => $originalDbValue ?? 0,
        ];
        
        UpdateUserWalletBalances::dispatch(
            $userSalary->user_id,
            $newData,
            $oldData,
            $userSalary->user_agency_id,
            'sallary_update',
            $userSalary->target_id,
            (string) Str::uuid(),
        )->onQueue('wallet');
    }

    public function updating(UserTargetEarning $userSalary)
    {
        $originalDbValue = $userSalary->getOriginal('bd_commission_usd');

        if (!$userSalary->extras) $userSalary->extras = '';

        if ($userSalary->isDirty('earning_usd') && $userSalary->earning_usd > 0) {
            dispatch(new SendTargetAchievedMessage($userSalary->user_id))->onQueue('notification');
        }
        
        $this->updateBdHostSalary($userSalary, $originalDbValue);


        $newData = [
            'user_target_earning' => $userSalary->earning_usd,
            'agency_target_earning' => $userSalary->agency_earning_usd,
            'bd_commission' => $userSalary->bd_commission_usd,
        ];
        
        $oldData = [
            'user_target_earning' => $userSalary->getOriginal('earning_usd') ?? 0,
            'agency_target_earning' => $userSalary->getOriginal('agency_earning_usd') ?? 0,
            'bd_commission' => $originalDbValue ?? 0,
        ];
        UpdateUserWalletBalances::dispatch(
            $userSalary->user_id,
            $newData,
            $oldData,
            $userSalary->user_agency_id,
            'sallary_update',
            $userSalary->target_id,
            (string) Str::uuid(),
        )->onQueue('wallet');


    }

    public function updateOrCreateAgencySalary(UserTargetEarning $userSalary): void
    {

        $app_feature = \Cache::get('host_agency');
        if ($app_feature) {
            // A FROZEN AGENCY (status != 1) STILL EARNS ITS SHARE (owner,
            // 2026-11-11): freezing stops withdrawal, not entitlement. The
            // aggregate used to skip it, so a frozen agency's month showed
            // nothing while its hosts' rows carried the dollars.
            $agency = Agency::find($userSalary->user_agency_id);
            if ($userSalary->user_agency_id != 0 && $agency) {
                $agency_id    = $userSalary->user_agency_id;
                $month        = $userSalary->month;
                $year         = $userSalary->year;
                $agencySalary = AgencyTargetEarning::query()
                    ->where('month', $month)
                    ->where('year', $year)
                    ->where('agency_id', $agency_id)
                    ->first();

                $salary = UserTargetEarning::query()
                    ->where('user_agency_id', $agency_id)
                    ->where('month', $month )
                    ->where('year', $year)
                    ->sum('agency_earning_usd');

                if ($agencySalary) {
                    $agencySalary->update(['earning_usd' => $salary]);
                } else {
                    AgencyTargetEarning::query()->create([
                        'earning_usd' => $salary,
                        'agency_id' => $agency_id,
                        'month' => $month,
                        'year'    => $year
                    ]);
                }
            }
        }
    }



    private function updateBdHostSalary(UserTargetEarning $userSalary ,$originalDbValue = null): void
    {
        $agency = Agency::find($userSalary->user_agency_id);

        // The BD's line is written whatever the agency's status: same rule as above.
        if ($agency && $agency->bd_id) {

            app(\Modules\AgencyApp\Support\AgencyBdAnswers::class)->recordHostEarning([
                'bd_id'     => $agency->bd_id,
                'user_id'   => $userSalary->user_id,
                'agency_id' => $agency->id,
                'amount'    => $userSalary->bd_commission_usd ?? 0,
                'oldDbValue'   => $originalDbValue,
                'month'     => $userSalary->month,
                'year'      => $userSalary->year,
                // Null for every tiered write, which keeps the amount-based
                // deduplication it has always had. Set by UnitTargetLedger,
                // where two credits of an identical figure in one month are the
                // normal case and that heuristic would eat one of them (#154).
                'event_key' => $userSalary->bdEventKey,
            ]);
        }
    }
}
