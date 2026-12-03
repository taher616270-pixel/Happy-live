<?php

namespace Modules\Mall\Tests\Support;

use App\Helpers\Common;
use Modules\Gifts\Entities\GiftLog;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Vip\Entities\OVip;
use App\Models\User;
use Modules\Vip\Entities\UserVip;
use Modules\Levels\Entities\LevelTier;
use Modules\Mall\Models\Ware;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use stdClass;

final class LegacyCalcs
{
    private static function cachedWares($cacheKey, $vip, $type)
    {
        return \Illuminate\Support\Facades\Cache::remember($cacheKey, 60, fn () => \App\Support\UserPayload::value(null, 'membership_ware', $vip->level, null, ['type' => $type]));
    }




    public static function getTotalGiftPrice($user_id)
    {
        return GiftLog::where(function ($query) use ($user_id) {
            $query->where('receiver_id', $user_id)
                ->orWhere('sender_id', $user_id);
        })->get(['receiver_id', 'sender_id', 'giftPrice']);
    }

    public static function getLevel($user_id = null, $type = null, $is_image = false, $giftLogs = null)
    {

        if (gettype($user_id) == 'integer') {
            $user = User::query()->find($user_id);
            if (!$user) {
                return new stdClass();
            }
        } else {
            $user = $user_id;
        }

        if (!$giftLogs) {
            $giftLogs = self::getTotalGiftPrice($user_id);
        } else {
            $giftLogs = $giftLogs->where(function ($log) use ($user_id) {
                return $log->receiver_id == $user_id || $log->sender_id == $user_id;
            });
        }

        $star_num = $giftLogs->where('receiver_id', $user_id)->sum('giftPrice');
        $gold_num = $giftLogs->where('sender_id', $user_id)->sum('giftPrice');
        $vip_num  = $gold_num;


        $value = match ($type) {
            1 => $star_num,
            2 => $gold_num,
            3 => $vip_num,
            default => 0,
        };


        $total = $value;
        $exp   = $value * 1;
        $level = LevelTier::collectionBuilder()
            ->where('type', $type)
            ->where('exp', '<=', $exp)
            ->orderByDesc('exp')
            ->limit(1)
            ->value('level');


        if ($type == 1) {
            $level += @$user->sub_receiver_level;
        } elseif ($type == 2) {
            $level += @$user->sub_sender_level;
        }


        if ($is_image) {
            $img = '';
            if ($level >= 0) {
                $img = LevelTier::collectionBuilder()
                    ->where(['level' => $level, 'type' => $type])
                    ->value('img') ?? '';
            }
            return $img;
        } else {
            return $level ?: 0;
        }
    }

    public static function room_hot($hot = null)
    {
        $hot = (int)$hot;
        if (! $hot) return 0;
        if ($hot <= 9999) {
            return $hot;
        } elseif ($hot > 9999 && $hot <= 99999999) {
            $hot = round($hot / 10000, 1);
            return $hot . 'w';
        } elseif ($hot > 99999999) {
            $hot = round($hot / 100000000, 2);
            return $hot . 'm';
        }
    }


    //دخلي

    public static function vipByLevelAndType($level, $type)
    {
        return LevelTier::where('level', $level)->where('type', $type)->first();
    }

    //مركز الصف

    public static function getNextLevelDataFromCache($type, $currentLevel, $vipsData)
    {
        // تحقق من وجود البيانات في المصفوفة
        if (!isset($vipsData[$type])) return ['next_exp' => 0, 'next_level' => 0];

        $data = $vipsData[$type];
        $nextData = ['next_exp' => 0, 'next_level' => 0];

        // البحث عن المستوى التالي
        foreach ($data as $row) {
            if ($row->level > $currentLevel) {
                $nextData['next_exp'] = $row->exp;
                $nextData['next_level'] = $row->level;
                break;
            }
        }

        // تعيين القيم القصوى في حالة عدم وجود مستوى أعلى
        if ($nextData['next_exp'] == 0) {
            $nextData['next_exp'] = $data->last()->exp ?? 0;
        }

        if ($nextData['next_level'] == 0) {
            $nextData['next_level'] = $data->last()->level ?? 0;
        }

        return $nextData;
    }

    public static function getCurrentLevelFromCache($type = null, $level = 0, $field = null, $vipsData = [])
    {
        if (!$type || !$field || !isset($vipsData[$type])) return 0;

        // الحصول على بيانات المستوى من المصفوفة المجمعة
        $levelData = $vipsData[$type]->where('level', '=', $level)->first();

        return $levelData ? $levelData->$field : 0;
    }

    public static function level_center($user_id)
    {
        if (gettype($user_id) == 'integer') {
            $user = User::query()->find($user_id);
            if (!$user) return new stdClass();
        } else {
            $user = $user_id;
        }
        $expPercentages  = Config::get('exp_percentages') ?? [0, 0];
        // $user            = User::find($user_id);
        $diamondReceived = @$user->total_received_diamonds;
        $receivedNum        =  floor($diamondReceived  * $expPercentages['exp_received_percentage']);
        $diamondSend             = @$user->total_sender_diamonds;

        $senderNum        = floor($diamondSend  * $expPercentages['exp_sender_percentage']);

        $star_level      = @$user->total_received_level;

        $firstVip_type1          = $user->receiverLevel;
        // self::vipByLevelAndType($star_level, 1);

        $star_level_img = !is_null($firstVip_type1) ? $firstVip_type1->img : '';
        $vipsData = self::getVipsDataCached();

        $current_star_num = self::getCurrentLevelFromCache(1, $star_level, 'exp', $vipsData);

        $gold_level             = @$user->total_sender_level;

        $firstVip_type2          = $user->senderLevel;
        //self::vipByLevelAndType($gold_level, 2);
        $gold_level_img = !is_null($firstVip_type2) ? $firstVip_type2->img : '';

        // $current_gold_num   = self::getCurrentLevel(2, $gold_level, 'exp');
        // $next_gold_num   = self::getNextLevel(2, $gold_level, 'exp');
        // $next_gold_level = self::getNextLevel(2, $gold_level, 'level');
        $current_gold_num = self::getCurrentLevelFromCache(2, $gold_level, 'exp', $vipsData);

        // استخدام الدالة للحصول على المستوى التالي من المصفوفة
        $nextStarData = self::getNextLevelDataFromCache(1, $star_level, $vipsData);
        $nextGoldData = self::getNextLevelDataFromCache(2, $gold_level, $vipsData);

        $next_star_num = $nextStarData['next_exp'];
        $next_star_level = $nextStarData['next_level'];
        $next_gold_num = $nextGoldData['next_exp'];
        $next_gold_level = $nextGoldData['next_level'];

        $data['receiver_num']        = (int)$receivedNum;
        $data['receiver_img']        = $star_level_img;
        $data['sender_num']          = (int)$senderNum;
        $data['sender_rem']          = (($next_gold_num - $senderNum) < 0 ? 0 : floor((int)($next_gold_num - $senderNum)));
        $data['receiver_rem']        = (($next_star_num - $receivedNum) < 0 ? 0 : floor((int)($next_star_num - $receivedNum)));
        $data['sender_img']          = $gold_level_img;

        $data['receiver_level']      = (int)$star_level;
        $data['next_receiver_num']   = (int)$next_star_num ?: 0;
        $data['next_receiver_level'] = (int)$next_star_level ?: 0;

        $data['sender_level']      = (int)$gold_level;
        $data['next_sender_num']   = (int)($next_gold_num);
        $data['next_sender_level'] = (int)$next_gold_level ?: 0;

        $data['prev_receiver_num'] = (int)$current_star_num ?: 0;
        $data['prev_sender_num'] = (int)($current_gold_num);
        $data['current_receiver_num'] = $current_star_num;
        $data['current_sender_num'] = $current_gold_num;
        $data['exp_sender'] = $expPercentages['exp_sender_percentage'] ?? 1;
        $data['exp_receiver'] = $expPercentages['exp_received_percentage'] ?? 1;

        $rt = (int)$next_star_num - (int)$current_star_num;
        $st = (int)$next_gold_num - (int)($current_gold_num);
        $rc = (int)$receivedNum - ((int)$current_star_num);
        $sc = (int)$senderNum - (int)($current_gold_num);

        $data['rt'] = $rt < 0 ? 0 : $rt;
        $data['st'] = $st < 0 ? 0 : $st;
        $data['rc'] = $rc < 0 ? 0 : $rc;
        $data['sc'] = $sc < 0 ? 0 : $sc;

        if ($rt > 0 && ($rc / $rt) < 1 && ($rc / $rt) > 0) {
            $data['receiver_per'] = (float)($rc / $rt);
        } else {
            $data['receiver_per'] = (float)0.00;
        }
        if ($data['receiver_level'] == $data['next_receiver_level']) {
            $data['receiver_per'] = (float)1.00;
        }

        if ($st > 0 && ($sc / $st) < 1 && ($sc / $st) > 0) {
            $data['sender_per'] = (float)($sc / $st);
        } else {
            $data['sender_per'] = (float)0.00;
        }
        if ($data['sender_level'] == $data['next_sender_level']) {
            $data['sender_per'] = (float)1.00;
        }

        return $data;
    }

    /**
     * level_tiers lookup table grouped by type, cached. The table is tiny and almost
     * static, so a short cache removes the per-row DB::table('level_tiers')->get()
     * that level_center performs for every user in a list response.
     */
    public static function getVipsDataCached()
    {
        return Cache::remember('level_tiers_grouped_by_type', now()->addMinutes(10), function () {
            return DB::table('level_tiers')->orderBy('level')->get()->groupBy('type');
        });
    }

    /**
     * Same output contract as level_center(), but built for list responses:
     * it receives a pre-built (cached) vips collection and relies on the
     * eager-loaded receiverLevel/senderLevel relations instead of issuing a
     * vips query and two lazy relation queries per row.
     *
     * @param  \App\Models\User  $user  a fully loaded model (relations eager-loaded)
     * @param  \Illuminate\Support\Collection  $vipsData  vips grouped by type
     */
    public static function level_center_cached($user, $vipsData)
    {
        if (! $user instanceof User) {
            return new stdClass();
        }

        $expPercentages  = Config::get('exp_percentages') ?? [0, 0];
        $diamondReceived = @$user->total_received_diamonds;
        $receivedNum     = floor($diamondReceived * $expPercentages['exp_received_percentage']);
        $diamondSend     = @$user->total_sender_diamonds;
        $senderNum       = floor($diamondSend * $expPercentages['exp_sender_percentage']);

        $star_level      = @$user->total_received_level;
        $firstVip_type1  = $user->receiverLevel;
        $star_level_img  = !is_null($firstVip_type1) ? $firstVip_type1->img : '';

        $current_star_num = self::getCurrentLevelFromCache(1, $star_level, 'exp', $vipsData);

        $gold_level      = @$user->total_sender_level;
        $firstVip_type2  = $user->senderLevel;
        $gold_level_img  = !is_null($firstVip_type2) ? $firstVip_type2->img : '';

        $current_gold_num = self::getCurrentLevelFromCache(2, $gold_level, 'exp', $vipsData);

        $nextStarData = self::getNextLevelDataFromCache(1, $star_level, $vipsData);
        $nextGoldData = self::getNextLevelDataFromCache(2, $gold_level, $vipsData);

        $next_star_num   = $nextStarData['next_exp'];
        $next_star_level = $nextStarData['next_level'];
        $next_gold_num   = $nextGoldData['next_exp'];
        $next_gold_level = $nextGoldData['next_level'];

        $data['receiver_num']        = (int)$receivedNum;
        $data['receiver_img']        = $star_level_img;
        $data['sender_num']          = (int)$senderNum;
        $data['sender_rem']          = (($next_gold_num - $senderNum) < 0 ? 0 : floor((int)($next_gold_num - $senderNum)));
        $data['receiver_rem']        = (($next_star_num - $receivedNum) < 0 ? 0 : floor((int)($next_star_num - $receivedNum)));
        $data['sender_img']          = $gold_level_img;

        $data['receiver_level']      = (int)$star_level;
        $data['next_receiver_num']   = (int)$next_star_num ?: 0;
        $data['next_receiver_level'] = (int)$next_star_level ?: 0;

        $data['sender_level']      = (int)$gold_level;
        $data['next_sender_num']   = (int)($next_gold_num);
        $data['next_sender_level'] = (int)$next_gold_level ?: 0;

        $data['prev_receiver_num'] = (int)$current_star_num ?: 0;
        $data['prev_sender_num'] = (int)($current_gold_num);
        $data['current_receiver_num'] = $current_star_num;
        $data['current_sender_num'] = $current_gold_num;
        $data['exp_sender'] = $expPercentages['exp_sender_percentage'] ?? 1;
        $data['exp_receiver'] = $expPercentages['exp_received_percentage'] ?? 1;

        $rt = (int)$next_star_num - (int)$current_star_num;
        $st = (int)$next_gold_num - (int)($current_gold_num);
        $rc = (int)$receivedNum - ((int)$current_star_num);
        $sc = (int)$senderNum - (int)($current_gold_num);

        $data['rt'] = $rt < 0 ? 0 : $rt;
        $data['st'] = $st < 0 ? 0 : $st;
        $data['rc'] = $rc < 0 ? 0 : $rc;
        $data['sc'] = $sc < 0 ? 0 : $sc;

        if ($rt > 0 && ($rc / $rt) < 1 && ($rc / $rt) > 0) {
            $data['receiver_per'] = (float)($rc / $rt);
        } else {
            $data['receiver_per'] = (float)0.00;
        }
        if ($data['receiver_level'] == $data['next_receiver_level']) {
            $data['receiver_per'] = (float)1.00;
        }

        if ($st > 0 && ($sc / $st) < 1 && ($sc / $st) > 0) {
            $data['sender_per'] = (float)($sc / $st);
        } else {
            $data['sender_per'] = (float)0.00;
        }
        if ($data['sender_level'] == $data['next_sender_level']) {
            $data['sender_per'] = (float)1.00;
        }

        return $data;
    }

    public static function level_center_v2($user_id)
    {
        if (gettype($user_id) == 'integer') {
            $user = User::query()->find($user_id);
            if (!$user) return new stdClass();
        } else {
            $user = $user_id;
        }
        $expPercentages  = Config::get('exp_percentages') ?? [0, 0];
        // $user            = User::find($user_id);
        $diamondReceived = $user->total_received_diamonds;
        $receivedNum        =  floor($diamondReceived  * $expPercentages['exp_received_percentage']);
        $diamondSend             = $user->total_sender_diamonds;

        $senderNum        = floor($diamondSend  * $expPercentages['exp_sender_percentage']);
        //$senderNum        = floor(2000000000000000000000  * $expPercentages[0]);

        $star_level      = $user->total_received_level;


        // $current_star_num       = self::getCurrentLevel(1, $star_level, 'exp');
        //        $vipsData = DB::table('level_tiers')->get();
        $vipsData = LevelTier::collectionBuilder()->orderBy('level')->get();

        $firstVip_type1 = self::searchVipByLevelAndType($vipsData, $star_level, 1);
        //        $firstVip_type1          = self::vipByLevelAndType($star_level, 1);

        $star_level_img = !is_null($firstVip_type1) ? $firstVip_type1->img : '';


        $gold_level             = $user->total_sender_level;

        $firstVip_type2 = self::searchVipByLevelAndType($vipsData, $gold_level, 2);
        //        $firstVip_type2          = self::vipByLevelAndType($gold_level, 2);


        $vipsData = $vipsData->groupBy('type');
        //        LevelTier::where('level', $level)->where('type', $type)->first();

        // تعريف المتغيرات المطلوبة من المصفوفة المجمعة
        $current_star_num = self::getCurrentLevelFromCache(1, $star_level, 'exp', $vipsData);


        $gold_level_img = !is_null($firstVip_type2) ? $firstVip_type2->img : '';

        // $current_gold_num   = self::getCurrentLevel(2, $gold_level, 'exp');
        // $next_gold_num   = self::getNextLevel(2, $gold_level, 'exp');
        // $next_gold_level = self::getNextLevel(2, $gold_level, 'level');
        $current_gold_num = self::getCurrentLevelFromCache(2, $gold_level, 'exp', $vipsData);

        // استخدام الدالة للحصول على المستوى التالي من المصفوفة
        $nextStarData = self::getNextLevelDataFromCache(1, $star_level, $vipsData);
        $nextGoldData = self::getNextLevelDataFromCache(2, $gold_level, $vipsData);

        $next_star_num = $nextStarData['next_exp'];
        $next_star_level = $nextStarData['next_level'];
        $next_gold_num = $nextGoldData['next_exp'];
        $next_gold_level = $nextGoldData['next_level'];

        $data['receiver_num']        = (int)$receivedNum;
        $data['receiver_img']        = $star_level_img;
        $data['sender_num']          = (int)$senderNum;
        $data['sender_rem']          = (($next_gold_num - $senderNum) < 0 ? 0 : floor((int)($next_gold_num - $senderNum)));
        $data['receiver_rem']        = (($next_star_num - $receivedNum) < 0 ? 0 : floor((int)($next_star_num - $receivedNum)));
        $data['sender_img']          = $gold_level_img;

        $data['receiver_level']      = (int)$star_level;
        $data['next_receiver_num']   = (int)$next_star_num ?: 0;
        $data['next_receiver_level'] = (int)$next_star_level ?: 0;

        $data['sender_level']      = (int)$gold_level;
        $data['next_sender_num']   = (int)($next_gold_num);
        $data['next_sender_level'] = (int)$next_gold_level ?: 0;

        $data['prev_receiver_num'] = (int)$current_star_num ?: 0;
        $data['prev_sender_num'] = (int)($current_gold_num);
        $data['current_receiver_num'] = $current_star_num;
        $data['current_sender_num'] = $current_gold_num;
        $data['exp_sender'] = $expPercentages['exp_sender_percentage'] ?? 1;
        $data['exp_receiver'] = $expPercentages['exp_received_percentage'] ?? 1;

        $rt = (int)$next_star_num - (int)$current_star_num;
        $st = (int)$next_gold_num - (int)($current_gold_num);
        $rc = (int)$receivedNum - ((int)$current_star_num);
        $sc = (int)$senderNum - (int)($current_gold_num);

        $data['rt'] = $rt < 0 ? 0 : $rt;
        $data['st'] = $st < 0 ? 0 : $st;
        $data['rc'] = $rc < 0 ? 0 : $rc;
        $data['sc'] = $sc < 0 ? 0 : $sc;


        if ($rt > 0 && ($rc / $rt) < 1 && ($rc / $rt) > 0) {
            $data['receiver_per'] = (float)(($rc / $rt) * 100);
        } else {
            $data['receiver_per'] = (float)0.00;
        }

        if ($st > 0 && ($sc / $st) < 1 && ($sc / $st) > 0) {
            $data['sender_per'] = (float)(($sc / $st) * 100);
        } else {
            $data['sender_per'] = (float)0.00;
        }

        return $data;
    }

    public static function userLevelPer($user)
    {
        $gold_level             = $user->total_sender_level;
        $vipsData = Cache::remember('level_tiers_by_type', 3600, function () {
            return DB::table('level_tiers')->get()->groupBy('type');
        });

        $expPercentages  = Config::get('exp_percentages') ?? [0, 0];

        $nextGoldData = self::getNextLevelDataFromCache(2, $gold_level, $vipsData);

        $diamondSend             = $user->total_sender_diamonds;

        $senderNum        = floor($diamondSend  * $expPercentages['exp_sender_percentage']);

        $current_gold_num = self::getCurrentLevelFromCache(2, $gold_level, 'exp', $vipsData);

        // If there's no next level or user is at max level, return 100%
        if (!isset($nextGoldData['next_exp']) || $nextGoldData['next_exp'] == 0) {
            return 1.0;
        }

        // Calculate the exp range for current level
        $sender_div = $nextGoldData['next_exp'] - $current_gold_num;

        // If next level exp equals current level exp (data issue), return 0 to avoid division by zero
        if ($sender_div <= 0) {
            return 0.0;
        }

        $data = min(1, max(0, ($senderNum - $current_gold_num) / $sender_div));
        return  $data;
    }


    public static function searchVipByLevelAndType($vips, $level, $type)
    {
        foreach ($vips as $vip) {
            if ($vip->level == $level && $vip->type == $type) {
                return $vip;
            }
        }
    }


    public static function level_centerSerch($user_id)
    {
        $user = User::query()->find($user_id);
        $giftLogs = self::getTotalGiftPrice($user_id);
        $star_num = $giftLogs->where('receiver_id', $user_id)->sum('giftPrice');
        $gold_num = $giftLogs->where('sender_id', $user_id)->sum('giftPrice');

        //--------------------------------------
        $star_num += $user->sub_receiver_num ?: 0;
        $gold_num += $user->sub_sender_num ?: 0;
        //--------------------------------------

        $star_level      = self::getLevel($user_id, 1);


        $star_level_img      = self::getLevel($user_id, 1, true);
        $current_star_num = self::getCurrentLevel(1, $star_level, 'exp');
        $next_star_num   = self::getNextLevel(1, $star_level, 'exp');
        $next_star_level = self::getNextLevel(1, $star_level, 'level');

        $gold_level      = self::getLevel($user_id, 2);


        $gold_level_img      = self::getLevel($user_id, 2, true);
        $current_gold_num = self::getCurrentLevel(2, $gold_level, 'exp');
        $next_gold_num   = self::getNextLevel(2, $gold_level, 'exp');
        $next_gold_level = self::getNextLevel(2, $gold_level, 'level');

        // $data['receiver_num']        = (integer)$star_num;
        $data['receiver_img']        = $star_level_img;
        // $data['sender_num']          = (integer)$gold_num;
        // $data['sender_rem']          = (integer)(($next_gold_num - $current_gold_num) -($gold_num - $current_gold_num));
        // $data['receiver_rem']        = (integer)(($next_star_num - $current_star_num) - ($star_num - $current_star_num));
        $data['sender_img']          = $gold_level_img;

        $data['sender_level'] = @$user->total_sender_level;
        $data['receiver_level'] = @$user->total_received_level;

        return $data;
    }

    public static function level_center_search($user_id)
    {
        if (gettype($user_id) == 'integer') {
            $user = User::query()->find($user_id);
            if (!$user) return new stdClass();
        } else {
            $user = $user_id;
        }

        $star_level = $user->total_received_level;

        $vipsData = LevelTier::collectionBuilder()->get();

        $firstVip_type1 = self::searchVipByLevelAndType($vipsData, $star_level, 1);

        $star_level_img = !is_null($firstVip_type1) ? $firstVip_type1->img : '';

        $gold_level             = $user->total_sender_level;

        $firstVip_type2 = self::searchVipByLevelAndType($vipsData, $gold_level, 2);

        $gold_level_img = !is_null($firstVip_type2) ? $firstVip_type2->img : '';

        $data['receiver_img']        = $star_level_img;
        $data['sender_img']          = $gold_level_img;

        return $data;
    }
    //مركز الأعضاء

    public static function ovip_center($user_id)
    {
        if (gettype($user_id) == 'integer') {
            $user = User::query()->find($user_id);
            if (!$user) return new stdClass();
        } else {
            $user = $user_id;
        }
        $uvip = $user->UserVip;
        if (!$uvip) return new stdClass();
        $vip = OVip::query()->find($uvip->vip_id);
        if (!$vip) return new stdClass();
        $vipIcon = Ware::where('level', $vip->level)->where('type', 10)->where('get_type', 1)->first();
        $hasColor = \App\Support\FeatureCalls::call('mall.has_in_pack', false, $user->id, 18, true);
        $color    = \Modules\Mall\Services\Packs\PackAccessService::hasColorInPack($user->id, 21, true);
        $vip_gifts = $vip->privilegs->contains(function ($priv) {
            return $priv->type == 14;
        });
        $vip_upload_gif = $vip->privilegs->contains(function ($priv) {
            return $priv->type == 22;
        });

        return [
            'id'        => 1,
            'level'     => $vip->level ?? 0,
            'name'      => $vip->name ?? '',
            'price'     => $vip->price ?? 0,
            'img_old'     => $vip->img ?? '',
            'img'     => $vipIcon->show_img ?? '',
            'image'     => $vip->image ?? '',
            'image_from_wares'     => $vipIcon->show_img ?? '',
            'expire'    => $vip->expire ?? 0,
            'ware_id' => $vipIcon?->id ?? 0,
            'color' =>  $color ?? '',
            'vip_gifts' => $vip_gifts ?? 0,
            'vip_upload_gif' => $vip_upload_gif ?? 0,
            'colored_name' => (fn($c) => is_string($c) ? $c : '')($hasColor ? \App\Support\FeatureCalls::call('vip.card', '', 'ware', $user->id, ['type' => 18, 'item' => 'color', 'isLatest' => false]) : null),
        ];
    }

    public static function ovip_center_v2($user_id)
    {
        if (gettype($user_id) == 'integer') {
            $user = User::query()->find($user_id);
            if (!$user) return new stdClass();
        } else {
            $user = $user_id;
        }

        $vip = $user->UserVip?->OVip;
        if (!$vip) return new stdClass();

        $cacheKey = "ware_{$vip->level}_{10}";
        $vipIcon = self::cachedWares($cacheKey, $vip, 10);
        //        $vipIcon = Ware::where('level', $vip->level)->where('type', 10)->where('get_type', 1)->first();
        $hasColor = \Modules\Mall\Services\Packs\PackAccessService::hasInPackV2($user->packs, 18, true);
        return [
            'id'        => 1,
            'level'     => $vip->level ?? 0,
            'name'      => $vip->name ?? '',
            'price'     => $vip->price ?? 0,
            'img_old'     => $vip->img ?? '',
            'img'     => $vipIcon->show_img ?? '',
            'image'     => $vip->image ?? '',
            'image_from_wares'     => $vipIcon->show_img ?? '',
            'expire'    => $vip->expire ?? 0,
            'ware_id' => $vipIcon?->id ?? 0,
            'color' => '',
            'colored_name' => (fn($c) => is_string($c) ? $c : '')($hasColor ? \App\Support\FeatureCalls::call('vip.card', null, 'wareV2', $user, ['type' => 18, 'item' => 'color', 'isLatest' => false]) : null),
        ];
    }

    public static function ovip_center_rank($user_id)
    {
        if (gettype($user_id) == 'integer') {
            $user = User::query()->find($user_id);
            if (!$user) return new stdClass();
        } else {
            $user = $user_id;
        }
        if (!isset($user->UserVip)) return 0;
        $uvip = $user?->UserVip;
        if (!$uvip) return new stdClass();

        $vip = OVip::query()->find($uvip->vip_id);

        if (!$vip) return new stdClass();
        $vipIcon = Ware::where('level', $vip->level)->where('type', 12)->where('get_type', 1)->first();

        return $vip->level;
        // [
        // 'id'        => 1,
        // 'level'     => $vip->level?? 0,
        // 'name'      => $vip->name?? '',
        // 'price'     => $vip->price ??0,
        // 'image'     => $vip->image??'',
        // 'image_from_wares'     => $vipIcon->show_img??'',
        // 'expire'    => $vip->expire??0
        // ];

    }


    public static function ovip_center_rank_img($user_id)
    {
        if (is_object($user_id)) {
            if (isset($user_id->userId)) {
                $user_id = $user_id->userId;
            } else {
                return '';
            }
        }
        if (gettype($user_id) == 'integer') {
            $user = User::query()->find($user_id);
            if (!$user) return '';
        } else {
            $user = $user_id;
        }
        if (!isset($user->UserVip)) return new stdClass();
        $uvip = $user?->UserVip;
        if (!$uvip) return '';

        $vip = OVip::query()->find($uvip->vip_id);

        if (!$vip) return '';
        $vipIcon = Ware::where('level', $vip->level)->where('type', 10)->where('get_type', 1)->first();

        // return $vip->level;
        // [
        return @$vipIcon->show_img ?? '';
        // [
        // 'id'        => 1,
        // 'level'     => $vip->level?? 0,
        // 'name'      => $vip->name?? '',
        // 'price'     => $vip->price ??0,
        // 'image'     => $vip->image??'',
        // 'image_from_wares'     => $vipIcon->show_img??'',
        // 'expire'    => $vip->expire??0
        // ];

    }

    public static function ovip_center_rank_img_v2($user_id)
    {
        if (is_object($user_id)) {
            if (isset($user_id->userId)) {
                $user = User::query()->find($user_id->userId);
            } elseif ($user_id instanceof User) {
                $user = $user_id;
            } elseif ($user_id instanceof JsonResource) {
                $user = $user_id->resource;
            } else {
                return '';
            }
        } elseif (is_numeric($user_id)) {
            $user = User::query()->find((int)$user_id);
        } else {
            return '';
        }

        if (!$user) return '';

        if (!isset($user->UserVip)) return new stdClass();
        $uvip = $user?->UserVip;
        if (!$uvip) return '';

        $vip = $uvip->OVip;

        if (!$vip) return '';

        $type = 10;

        $cacheKey = "ware_{$vip->level}_{$type}";

        $ware = self::cachedWares($cacheKey, $vip, $type);

        if (!$ware) return '';

        $value = optional($ware)->show_img;

        return ($value === 'NULL' || $value === null) ? '' : $value;
    }



    public static function wareUserVip($user_id, $type, $item, $isLatest = false)
    {
        if (gettype($user_id) == 'integer') {
            $user = User::query()->find($user_id);
            if (!$user) return '';
        } else {
            $user = $user_id;
        }
        if (!isset($user->UserVip)) return new stdClass();
        $uvip = $user?->UserVip;
        if (!$uvip) return '';

        $vip = OVip::query()->find($uvip->vip_id);

        if (!$vip) return  '';
        $ware = Ware::where('level', $vip->level)->where('type', $type)->where('get_type', 1)->first();
        $value = optional($ware)->{$item};
        return ($value === 'NULL' || $value === null) ? '' : $value;
    }


    public static function wareUserVipV2($user_id, $type, $item, $isLatest = false)
    {
        if (gettype($user_id) == 'integer') {
            $user = User::query()->find($user_id);
            if (!$user) return null;
        } else {
            $user = $user_id;
        }
        $uvip = $user?->UserVip;
        if (!$uvip) return null;

        $vip = $uvip->OVip;

        if (!$vip) return null;
        $cacheKey = "ware_{$vip->level}_{$type}";

        $ware = self::cachedWares($cacheKey, $vip, $type);

        $value = optional($ware)->{$item};
        return ($value === 'NULL' || $value === null || $value === '') ? null : $value;
    }

    public static function wareUserVipColorV2($user_id, $type)
    {
        if (gettype($user_id) == 'integer') {
            $user = User::query()->find($user_id);
            if (!$user) return '';
        } else {
            $user = $user_id;
        }
        if (!isset($user->UserVip)) return  '';
        $uvip = $user?->UserVip;
        if (!$uvip) return '';

        $vip = $uvip->OVip;

        if (!$vip) return '';
        $cacheKey = "ware_{$vip->level}_{$type}";

        $ware = self::cachedWares($cacheKey, $vip, $type);

        if (!$ware) return '';

        $value = optional($ware)->color;

        return ($value === 'NULL' || $value === null) ? '' : $value;
    }

    //حقيبتي
    public static function my_store($user_id)
    {
        $user     = User::query()->find($user_id);
        $cou_list = Db::table('user_coupons')->where(['user_id' => $user_id, 'status' => 1])->get();
        foreach ($cou_list as $k => $va) {
            if ($va['expire'] <= time()) {
                Db::table('user_coupons')->where(['id' => $va['id']])->update(['status' => 3]);
            }
        }
        return [
            'id' => $user->id,
            'coins' => $user->coin_balance,
            'diamonds' => $user->diamond_balance,
            'usd' => (float)$user->earning_usd,
        ];
    }



    //my backpack  type

    //1 gem
    //2 gifts - not used
    //3 coupons
    //4 avatar frames
    //5 bubble boxes
    //6 entry effects
    //7 mic on the aperture
    //8 badges



    //المستوى الأقصى ونقاط الخبرة
    public static function getNextLevel($type = null, $level = 0, $field = null)
    {
        if (!$type || !$field) return 0;

        $max  = DB::table('level_tiers')->where(['type' => $type])->orderByDesc('exp')->limit(1)->value($field);
        $next = DB::table('level_tiers')->where('type', $type)->where('level', '>', $level)->orderBy('level')->limit(1)->value($field) ?: 0;
        return ($next ?: $max);
    }


    public static function getCurrentLevel($type = null, $level = 0, $field = null)
    {
        if (!$type || !$field) return 0;
        $le = DB::table('level_tiers')->where('type', $type)->where('level', '=', $level)->limit(1)->value($field) ?: 0;
        return ($le);
    }
    //Get start and end time
    //1 today, 2 this week, 3 this month, 4 last month, 5 yesterday
    public static function star_end_time($type = 1, $class = 1)
    {
        $today = date('Y-m-d', time());
        if ($type == 1) {
            $star = date('Y-m-d H:i:s', mktime(0, 0, 0, date('m'), date('d'), date('Y')));
            $end  = date('Y-m-d H:i:s', mktime(23, 59, 59, date('m'), date('d'), date('Y')));
        } elseif ($type == 2) {
            $w    = date('w', strtotime($today));
            $star = date('Y-m-d H:i:s', mktime(0, 0, 0, date('m'), date('d') - $w + 1, date('Y')));
            $end  = date('Y-m-d H:i:s', mktime(23, 59, 59, date('m'), date('d') + (7 - $w), date('Y')));
        } elseif ($type == 3) {
            $star            = date('Y-m-d H:i:s', mktime(0, 0, 0, date('m'), str_pad(1, 2, 0, STR_PAD_LEFT), date('Y')));
            $last_month_days = date('t', strtotime(date('Y') . '-' . (date('m')) . '-' . str_pad(1, 2, 0, STR_PAD_LEFT)));
            $end             = date('Y-m-d H:i:s', mktime(23, 59, 59, date('m'), $last_month_days, date('Y')));
        } elseif ($type == 4) {
            $star            = date('Y-m-d H:i:s', mktime(0, 0, 0, date('m') - 1, str_pad(1, 2, 0, STR_PAD_LEFT), date('Y')));
            $last_month_days = date('t', strtotime(date('Y') . '-' . (date('m') - 1) . '-' . str_pad(1, 2, 0, STR_PAD_LEFT)));
            $end             = date('Y-m-d H:i:s', mktime(23, 59, 59, date('m') - 1, $last_month_days, date('Y')));
        } elseif ($type == 5) {
            $star = date('Y-m-d H:i:s', mktime(0, 0, 0, date('m'), date('d') - 1, date('Y')));
            $end  = date('Y-m-d H:i:s', mktime(23, 59, 59, date('m'), date('d') - 1, date('Y')));
        } else {
            return false;
        }
        if ($class == 1) {
            $arr[] = $star;
            $arr[] = $end;
        } elseif ($class == 2) {
            $arr[] = strtotime($star);
            $arr[] = strtotime($end);
        }
        return $arr;
    }


}
