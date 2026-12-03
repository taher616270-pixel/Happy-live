<?php

namespace App\Helpers;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use App\Models\User;
use Encore\Admin\Show;
use GuzzleHttp\Client;
use Illuminate\Support\Str;
use GuzzleHttp\Psr7\Request;
use Kreait\Firebase\Factory;
use Illuminate\Support\Carbon;
use Encore\Admin\Facades\Admin;
use Illuminate\Support\Facades\DB;

use App\Traits\HelperTraits\AdminTrait;
use Illuminate\Database\Eloquent\Collection;
use App\Services\UserCounterServices;

class UserCommon
{
    public function userMoreStatistics(User $user)
    {

        $user_statistic = ['earned' => [], 'losed' => []];
        // the numbers the installed features add: they count in the totals
        foreach (\App\Admin\Support\UserStatisticParts::rows() as $row) {
            $user_statistic[$row['side']][$row['key']] = ($row['value'])($user);
        }
        // total
        $user_statistic['total']['earned'] = array_sum($user_statistic['earned']);
        $user_statistic['total']['losed'] = array_sum($user_statistic['losed']);
        $user_statistic['total']['minus-between'] = $user_statistic['total']['earned'] - ($user_statistic['total']['losed'] * -1);

        return $user_statistic;
    }

    /** The name the report filters of the modules call (Wallet, PaymentGateways, Games, LuckyGifts, Levels, RankingReward, AgencyApp): the same as convertArabicNumbers. */
    public static function arabicToEnglishNumbers($string)
    {
        return self::convertArabicNumbers($string);
    }

    public static function convertArabicNumbers($string)
    {
        $newNumbers = range(0, 9);
        $arabicNumbers = ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'];
        return str_replace($arabicNumbers, $newNumbers, $string);
    }

}
