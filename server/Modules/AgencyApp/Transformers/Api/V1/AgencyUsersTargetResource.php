<?php

namespace Modules\AgencyApp\Transformers\Api\V1;

use App\Support\Boundaries;
use App\Helpers\Common;
use Modules\AgencyApp\Entities\UsersJoinedAgency;
use Carbon\Carbon;
use Modules\AgencyApp\Entities\UserTargetEarning;
use Illuminate\Http\Resources\Json\JsonResource;

class AgencyUsersTargetResource extends JsonResource
{
    /** the month the controller checked (TargetMonth), never request(): a body value used to reach Carbon::create unchecked (Mariam 11-21) */
    private int $year;
    private int $month;

    public static function forMonth($rows, int $year, int $month): \Illuminate\Http\Resources\Json\AnonymousResourceCollection
    {
        $collection = self::collection($rows);
        $collection->collection->each(fn (self $row) => $row->withMonth($year, $month));

        return $collection;
    }

    public function withMonth(int $year, int $month): self
    {
        $this->year = $year;
        $this->month = $month;

        return $this;
    }

    /**
     * Transform the resource into an array.
     *
     * @param \Illuminate\Http\Request $request
     * @return array|\Illuminate\Contracts\Support\Arrayable|\JsonSerializable
     */
    public function toArray($request)
    {
        $year = $this->year ?? Carbon::now()->year;
        $month = $this->month ?? Carbon::now()->month;

        $joinRecord = UsersJoinedAgency::where('user_id', $this->id)
            ->where('agency_id', $this->agency_id)
            ->latest('join_date')
            ->latest('id') // an old owner's member stay shares the join_date of the owner stay it follows (1.7.90): the open one is the latest
            ->first();
        [$startOfMonth, $endOfMonth] = Carbon::startAndEndOfMonthUTC($year, $month);


        $joinedDate = $joinRecord ? Boundaries::startOfDate($joinRecord->join_date) : $startOfMonth;
        $leaveDate = $joinRecord && $joinRecord->leave_date
            ? Boundaries::window(Boundaries::DAY, Boundaries::startOfDate($joinRecord->leave_date))[1]
            : $endOfMonth;

        $from = $joinedDate->greaterThan($startOfMonth) ? $joinedDate : $startOfMonth;
        $to = $leaveDate->lessThan($endOfMonth) ? $leaveDate : $endOfMonth;


        $agencyTargetEarning = UserTargetEarning::query()
        ->where('user_id', $this->id)
        ->where('user_agency_id', $this->agency_id)
        ->where('is_finished', 0)
        ->where(fn($q) => $q->whereBetween('created_at', [$from, $to])->orWhereBetween('updated_at', [$from, $to ]))
        ->latest()
        ->value('agency_earning_usd');

        $totalSeconds= $this->UserliveTime()
            ->whereBetween('created_at', [$from, $to])
            ->get()
            ->reduce(function ($carry, $session) {
                $start = is_numeric($session->start_time)
                    ? Carbon::createFromTimestamp($session->start_time)
                    : Carbon::parse($session->start_time);

                $end = is_numeric($session->end_time)
                    ? Carbon::createFromTimestamp($session->end_time)
                    : Carbon::parse($session->end_time);

                return $carry + $end->diffInSeconds($start);
            }, 0);

        $hours = floor($totalSeconds / 3600);
        $minutes = floor(($totalSeconds % 3600) / 60);



        $currentDate = Carbon::create($year, $month, 1);

        $monthsWithYears = collect();

        for ($i = 2; $i >= 0; $i--) {
            $date = $currentDate->copy()->subMonths($i);
            $monthsWithYears->push([
                'year' => $date->year,
                'month' => $date->month,
            ]);
        }


        $supporterAvatars = \Modules\AgencyApp\Services\Agencies\HostGiftReads::supporterAvatars((int) $this->agency_id, (int) $this->id, $startOfMonth, $endOfMonth);




        $hasColor = \App\Support\FeatureCalls::call('mall.has_in_pack', false, @$this->id, 18, true);
        
        return [
            'id' => $this->id ?? 0,
            'name' => $this->name ?? '',
            'uid' => $this->uid ?? '',
            'image' => \App\Support\Avatar::of($this) ?? '',
            'is_host' => $this->is_host,
            'is_admin' => $this->is_admin_in_agency,
            ...\App\Support\UserIdFields::fields($this),
            'salary' => (float) $agencyTargetEarning ?? 0, // alias of target_earning: published APKs read `salary` (phase 4)
            'target_earning' => (float) $agencyTargetEarning ?? 0,
            'target' => [
                'id' => @$this->lastSallary?->target_id ?? 0,
                'user_diamonds' => (float) ($this->lastSallary?->achieved_diamond ?? 0),
                'user_hours'    =>  $this->lastSallary?->achieved_hours ?? 0,
                'user_days'     =>  $this->lastSallary?->achieved_days ?? 0,
                'old_targets'  => $this->latestOldTarget(),
            ],
            'top_users' => $supporterAvatars,
            'colored_name' => (fn($c) => is_string($c) ? $c : '')($hasColor ? \App\Support\FeatureCalls::call('vip.card', '', 'ware', @$this->id, ['type' => 18, 'item' => 'color', 'isLatest' => false]) : null),
        ];
    }



    protected function latestOldTarget()
    {
        $currentDate = now();
        $monthsWithYears = collect();

        for ($i = 2; $i >= 0; $i--) {
            $date = Boundaries::range(Boundaries::MONTH, $currentDate->copy()->subMonths($i))[0];
            $monthsWithYears->push($date);
        }

        $joinRecord = $this->latestJoin; // تأكد أن العلاقة موجودة
        if (!$joinRecord) {
            return $monthsWithYears->map(fn($date) => [
                'month_number' => $date->month,
                'diamonds'     => 0,
            ]);
        }

        $joinedDate = Carbon::parse($joinRecord->join_date);
        $leaveDate  = $joinRecord->leave_date
            ? Carbon::parse($joinRecord->leave_date)
            : now();

        $result = [];

        foreach ($monthsWithYears as $monthStart) {
            $monthEnd = Boundaries::window(Boundaries::MONTH, $monthStart)[1];

            if ($monthEnd->lt($joinedDate) || $monthStart->gt($leaveDate)) {
                $result[] = [
                    'month_number' => $monthStart->month,
                    'diamonds'     => 0,
                ];
                continue;
            }

            $latestSallary = $this->sallariesByMonth()
                ->whereBetween('created_at', [$monthStart, $monthEnd])
                ->whereBetween('created_at', [$joinedDate, $leaveDate])
                ->latest('created_at')
                ->first();

            $result[] = [
                'month_number' => $monthStart->month,
                'diamonds'     => $latestSallary?->target_diamonds ?? 0,
            ];
        }

        return $result;
    }
}
