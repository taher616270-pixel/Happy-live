<?php

namespace Modules\Gifts\Http\Controllers\Api;

use App\Helpers\Common;
use App\Http\Controllers\Controller;
use App\Support\Avatar;
use App\Support\FeatureCalls;
use App\Support\UserPayload;
use Modules\Gifts\Repositories\GiftLogRepository;

/**
 * A user's top supporters (the senders of the most gift value to them), for the profile's supporters card and the supporters screen.
 *
 * The medals a supporter wears, the frame and the coloured name belong to other features: they arrive through the user payload and
 * FeatureCalls as plain values, and a feature that is not installed leaves its part empty (the card still answers).
 */
class SupportersController extends Controller
{
    public function __construct(private readonly GiftLogRepository $logs)
    {
    }

    public function supporters()
    {
        $previousTotal = null;

        $data = $this->logs->getByUserId(request('user_id'))->map(function ($result) use (&$previousTotal) {
            $sender = $result->sender;
            if (! $sender) {
                return null;
            }

            $dressId = $sender->dress_1;
            $currentTotal = $result->total;
            $totalDiff = isset($previousTotal) ? $previousTotal - $currentTotal : 0;
            $previousTotal = $currentTotal;

            $frame = FeatureCalls::call('mall.user_dress', '', $sender->id, $dressId, 4, 'img2', true)
                ?: FeatureCalls::call('mall.user_dress', '', $sender->id, $dressId, 4, 'img1', true);

            return [
                'id' => $sender->id,
                'uid' => $sender->uid,
                'name' => $sender->name,
                'image' => Avatar::of($sender) ?? '',
                'gender' => $sender->gender,
                'country' => [
                    'id' => $sender->country->id ?? 0,
                    'name' => $sender->country->name ?? '',
                    'flag' => $sender->country->flag ?? '',
                ],
                // the medals the supporter wears (the medals feature answers; without it the list is empty)
                'achievements' => UserPayload::value($sender, 'user_achievement_levels', $sender, []),
                'total' => numToString($currentTotal),
                'total_diff' => $totalDiff,
                'frame' => $frame,
                'frame_id' => $frame ? $dressId : 0,
                'colored_name' => UserPayload::value($sender, 'worn_pack', $sender, [])['colored_name'] ?? '',
            ];
        })->filter()->values()->all();

        $count = count($data);

        return Common::apiResponse(1, '', [
            'top' => $count < 4 ? $data : array_slice($data, 0, 3),
            'other' => $count < 4 ? [] : array_slice($data, 3),
            'count' => $count,
        ]);
    }
}
