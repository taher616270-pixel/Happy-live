<?php

namespace Modules\AgencyApp\Transformers\Api\V1;

use Modules\Gifts\Support\GiftLedger\GiftLedger;
use Carbon\Carbon;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Auth;
use Modules\AgencyApp\Entities\AgencyTargetEarning;

class HistoryAgencyResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array|\Illuminate\Contracts\Support\Arrayable|\JsonSerializable
     */
    /** the month the controller checked (TargetMonth), never request() */
    private ?int $year = null;
    private ?int $month = null;

    public function forMonth(int $year, int $month): self
    {
        $this->year = $year;
        $this->month = $month;

        return $this;
    }

    public function toArray($request)
    {
        $year = $this->year ?? Carbon::now()->year;
        $month = $this->month ?? Carbon::now()->month;

        $giftLog = \Modules\AgencyApp\Services\Agencies\HostGiftReads::monthStars((int) $this->id, $year, $month);
        $heroGiftLog = \Modules\AgencyApp\Services\Agencies\HostGiftReads::monthHeroes((int) $this->id, $year, $month);

        $isOwner = Auth::user()->id == $this->app_owner_id;
        $salary = $isOwner ? $this->getSalary($year, $month) : 0;
        $target = $isOwner ? $this->sumUnfinishedSenderExp($heroGiftLog) : 0;

        return [
            'star'   => app(\Modules\Gifts\Support\Gifts\GiftPresenter::class)->receiversKicked($giftLog),
            'heroes' => app(\Modules\Gifts\Support\Gifts\GiftPresenter::class)->senders($heroGiftLog),
            'salary' => $isOwner ? (string) $salary : '0', // alias of target_earning: published APKs read `salary` (phase 4)
            'target_earning' => $isOwner ? (string) $salary : '0',
            'target' => $target,
        ];
    }

    private function getSalary($year, $month)
    {
        return AgencyTargetEarning::where('agency_id', $this->id)
            ->where('year', $year)
            ->where('month', $month)
            ->sum('earning_usd');
    }

    // Named calculateTarget() until 2026-09-20: an in-memory sum of exp over
    // $heroGiftLog, unrelated to HostEarningsService::calculateTarget() (the
    // wallet-crediting salary engine) despite the identical name — a false
    // positive waiting for any future `grep calculateTarget` money audit.
    private function sumUnfinishedSenderExp($heroGiftLog)
    {
        return $heroGiftLog->where('is_finished', 0)->sum('exp');
    }
}
