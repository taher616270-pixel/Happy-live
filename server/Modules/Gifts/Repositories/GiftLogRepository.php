<?php

namespace Modules\Gifts\Repositories;

use Carbon\Carbon;
use Modules\Gifts\Entities\GiftLog;
use Illuminate\Support\Facades\DB;
use App\Domain\Repositories\AbstractRepository;

class GiftLogRepository extends AbstractRepository
{
    public function __construct()
    {
        parent::__construct(new GiftLog());
    }

    public function getByAgency($rel, $start, $end, $agencyId, $keywords, $perPage, $page)
    {
        $startUtc = $start instanceof \Carbon\Carbon ? $start->copy()->utc() : $start;
        $endUtc = $end instanceof \Carbon\Carbon ? $end->copy()->utc() : $end;

        return $this->model
            ->where('agency_id', $agencyId)
            ->whereHas($rel)
            ->with($rel)
            ->whereBetween('created_at', [$startUtc, $endUtc])
            ->selectRaw("sum(giftPrice) as exp, $keywords")
            ->groupBy($keywords)
            ->orderByRaw("exp desc")
            ->paginate($perPage, ['*'], 'page', $page);
    }

    public function getSumOfReceiverObtain($userId)
    {
        return $this->model->query()->where('receiver_id', $userId)
            ->whereBetween('created_at', [Carbon::now()->startOfDay(), Carbon::now()->endOfDay()])
            ->sum('receiver_obtain');
    }
    public function getByReceiver($receiverId, $startDate, $endDate)
    {
        $startUtc = $startDate instanceof \Carbon\Carbon ? $startDate->copy()->utc() : $startDate;
        $endUtc = $endDate instanceof \Carbon\Carbon ? $endDate->copy()->utc() : $endDate;

        return $this->model->query()->whereBetween('created_at', [$startUtc, $endUtc])->where("receiver_id", $receiverId);
    }

    public function sumGiftPriceByReceiver($receiverId, $startDate, $endDate, $date)
    {
        $day = Carbon::parse($date);
        return $this->getByReceiver($receiverId, $startDate, $endDate)
            ->whereBetween('created_at', [$day->copy()->startOfDay(), $day->copy()->endOfDay()])
            ->sum("giftPrice");
    }

    public function totalUsersGiftPrice($receiverIds)
    {
        return $this->model->query()->whereBetween('created_at', [now()->startOfMonth(), now()->endOfMonth()])
            ->whereIn("receiver_id", $receiverIds)->sum('giftPrice');
    }

    public function getByDaily($userId, $agencyId, $start, $end, $timezone = null)
    {
        $startUtc = $start instanceof \Carbon\Carbon ? $start->copy()->utc() : $start;
        $endUtc = $end instanceof \Carbon\Carbon ? $end->copy()->utc() : $end;

        $tz = $timezone ?? 'UTC';
        $offset = \Carbon\Carbon::now($tz)->format('P');

        return $this->model->query()
            ->selectRaw("sum(giftPrice) as diamonds, max(CONVERT_TZ(created_at, '+00:00', ?)) as date", [$offset])
            ->whereBetween('created_at', [$startUtc, $endUtc])
            ->where('receiver_id', $userId)
            ->where('agency_id', $agencyId)
            ->groupBy(\DB::raw("DATE(CONVERT_TZ(created_at, '+00:00', '$offset'))"))
            ->orderBy('date', 'asc')
            ->get();
    }

    public function getByDate($userId, $date)
    {
        $day = Carbon::parse($date);
        return $this->model->query()->selectRaw('receiver_id, SUM(giftPrice) AS total')->groupBy("receiver_id")->where('receiver_id', $userId)->whereBetween('created_at', [$day->copy()->startOfDay(), $day->copy()->endOfDay()])->first();
    }

    public function getByUserId($userId)
    {
        return $this->model->query()
            ->has('sender')
            ->with([
                'sender.profile',
                'sender.country',
                'receiver',
            ])
            // ->select('sender_id', 'receiver_id')
            // ->selectRaw('SUM( giftPrice) AS total')
            // ->selectRaw('CAST(SUM(giftPrice) AS DECIMAL(10, 2)) AS total_decimal')
            ->selectRaw('
            sender_id,
            receiver_id,
            SUM(giftPrice) AS total
        ')
            ->where('receiver_id', $userId)
            ->groupBy('sender_id', 'receiver_id')
            ->orderByDesc('total')
            ->take(20)
            ->get();
    }

}
