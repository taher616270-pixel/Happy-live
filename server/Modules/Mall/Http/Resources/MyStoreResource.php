<?php

namespace Modules\Mall\Http\Resources;

use App\Helpers\Common;
use App\Support\FeatureCalls;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Mall\Support\StorePayment;

class MyStoreResource extends JsonResource
{

    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array|\Illuminate\Contracts\Support\Arrayable|\JsonSerializable
     */
    public function toArray($request)
    {
          
        $agency_owner = $this->agency;
        $salary       =round( $this->salary,2);
        $walletUsd    = $salary;
        $userSalary   = $walletUsd;

        if (($this->type_user == 2 || $this->type_user == 4)) {
            $userSalary = $salary; //
            $hostSalary = number_format((float) ($agencySallary ?? $agency_owner?->salary ?? 0), 3, '.', '');
            $walletUsd = $hostSalary;
        }

        // the salary rows belong to the feature that pays salaries: without it there is no such relation and the two sums are 0
        $earnings = $this->isRelation('totalUserSalary') ? $this->totalUserSalary : collect();
        $pendingEarning = $earnings->sum("pending_earning_usd");
        $paid = $earnings->sum("cut_amount");

        $diamonds = (in_array($this->type_user, [0,3])) ? $this->exchange_diamonds : $this->monthly_diamond_received;

        $coins = [];
        if (FeatureCalls::has(StorePayment::BALANCE)) {
            $balance = StorePayment::balance($this->resource);
            $coins = ['coins_new' => $balance, 'coins' => (string) $balance];
        }

        // whether the user ever topped up with real money, when the wallet says it (an old app ignores the extra key)
        $charged = FeatureCalls::has('wallet.has_charged') ? ['has_charged' => (bool) FeatureCalls::call('wallet.has_charged', false, $this->resource)] : [];

        $data = [

            'my_store' => [
                'id' => $this->id,
                ...$coins,
                'diamonds' =>  (string)$diamonds,
                'usd' => (double)$walletUsd,
                'user_usd' => (string) truncateAndTrim($userSalary) ?? '',
                'user_usd_new' => (string) (isset($userSalary) ? round($userSalary, 0) : ''),
                'host_usd' => (string) @$hostSalary ?? '',
                'pending_dollar' => (string) $pendingEarning ?? '', // legacy-alias: published APKs read this name (phase 4)
                'pending_earning_usd' => (string) $pendingEarning ?? '',
                'paid' =>  $paid ?? 0,
                'wallet_balance' =>  $this->salary ?? 0,
                'wallet_user_balance' => $this->user_wallet_balance ?? 0,
                ...$charged,
            ], 

        ];

        return $data;
    }
}
