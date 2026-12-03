<?php

namespace Modules\Moment\Http\Repositories;

use Illuminate\Support\Facades\DB;
use Modules\Moment\Entities\Moment;
use Modules\Moment\Entities\MomentLikes;
use Modules\Moment\Entities\ReportMoment;

class MomentRepository
{

    public function findReportMomentById($id)
    {
        return ReportMoment::find($id);
    }

    public function deleteReportMoment(ReportMoment $reportMoment)
    {
        return $reportMoment->delete();
    }

    public function findMomentById($id)
    {
        return Moment::find($id);
    }

    public function deleteMoment(Moment $moment)
    {
        return $moment->delete();
    }

    public function createMoment(array $data)
    {
        return Moment::create($data);
    }

    public function getUserMoments($userId, $page, $viewerId = null)
    {
        return Moment::where('user_id', $userId)
            ->whereHas('user')->with(Moment::authorWith())
            ->likeExists($viewerId ?? $userId)
            ->withCount(['likes', 'comments'])
            ->withGiftsN()
            ->orderBy('created_at', 'desc')
            ->paginate(10);
    }

    public function getLikedMoments($userId, $page)
    {
        return MomentLikes::with([
            'moment' => function ($query) use ($userId) {
                $query->likeExists($userId)->with('images')
                    ->withCount(['likes', 'comments'])
                    ->withGiftsN();
            }
        ])
            ->where('user_id', $userId)
            ->orderByRaw('YEAR(created_at) DESC')
            ->orderByRaw('MONTH(created_at) DESC')
            ->when($page == 1, function ($query) {
                $seed = rand(1000, 2000);
                $query->orderBy(DB::raw('RAND(' . $seed . ')'));
            })
            ->paginate(10);
    }

    public function emptyPage()
    {
        return Moment::query()->whereRaw('1 = 0')->paginate(10);
    }
}
