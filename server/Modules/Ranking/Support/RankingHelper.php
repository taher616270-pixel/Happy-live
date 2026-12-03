<?php

namespace Modules\Ranking\Support;

use Modules\Ranking\Ports\RankingSources;
use Illuminate\Http\JsonResponse;

class RankingHelper
{
    public static function validateParams(int $class, int $type): ?JsonResponse
    {
        $validClasses = [1, 2, 3, 4, 5, 6];
        $validTypes   = [0, 1, 2, 3, 4];

        if (!in_array($class, $validClasses) || !in_array($type, $validTypes)) {
            return response()->json([
                'success' => false,
                'message' => 'Parameter error',
                'data'    => null,
            ], 422);
        }

        return null;
    }

    public static function getLimit(bool $isHome): int
    {
        return $isHome ? 3 : 10;
    }

    public static function transformData(int $class, $data)
    {
        if ($class === 5) {
            return app(RankingSources::class)->present('agency', $data);
        }
        return $data;
    }
}
