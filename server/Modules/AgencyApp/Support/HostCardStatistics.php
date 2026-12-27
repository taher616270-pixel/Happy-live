<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Support;

use App\Support\Boundaries;
use App\Support\FeatureCalls;
use Carbon\Carbon;

/**
 * The host card's activity figures (upload / likes / comments the host made on moments and on reels, per period): moved out of the
 * base's UserCommon, which put the moments' and the reels' names into a base helper only the agencies' host card read. Each
 * feature answers for its own part through its feature call; one that is not installed counts zeros, as a user with none.
 */
final class HostCardStatistics
{
    public static function forUser($userId, $type, bool $reals = false, ?\DateTime $startDate = null, ?\DateTime $endDate = null): array
    {
        if ($startDate == null || $endDate == null) {
            $startDate = Boundaries::range(Boundaries::MONTH)[0];
            $endDate = Boundaries::window(Boundaries::MONTH)[1];
        }
        $key = ($reals) ? 'reals' : 'reel';
        $key2 = ($reals) ? 'moments' : 'moment';
        $key3 = ($reals) ? 'like' : 'likes';
        $key4 = ($reals) ? 'comment' : 'comments';

        $zero = ['upload' => 0, 'likes' => 0, 'comments' => 0];
        $moments = FeatureCalls::call('moments.user_statistic', $zero, (int) $userId, (int) $type, $startDate, $endDate);
        $reels = FeatureCalls::call('reels.user_statistic', $zero, (int) $userId, (int) $type, $startDate, $endDate);

        return [
            $key2 => [
                'upload' => $moments['upload'],
                $key3 => $moments['likes'],
                $key4 => $moments['comments'],
            ],
            $key => [
                'upload' => $reels['upload'],
                $key3 => $reels['likes'],
                $key4 => $reels['comments'],
            ],
        ];
    }
}
