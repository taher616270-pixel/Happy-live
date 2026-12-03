<?php

namespace Modules\Levels\Support;

use App\Models\User;
use Modules\Levels\Entities\LevelTier;
use stdClass;

/** The level card of a user (the figures between his levels and the next ones): the body the old CalcsTrait::level_center* gave, answered to the base as FeatureCalls "levels.card" . */
final class LevelCenter
{
    private static function legacyLevel($userId, $type, bool $isImage = false)
    {
        return app(\Modules\Levels\Contracts\UserLevelReader::class)->legacyLevel($userId, $type, $isImage);
    }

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

    public static function center($user_id)
    {
        if (gettype($user_id) == 'integer') {
            $user = User::query()->find($user_id);
            if (!$user) return new stdClass();
        } else {
            $user = $user_id;
        }
        $diamondReceived = @$user->total_received_diamonds;
        $receivedNum        =  floor($diamondReceived);
        $diamondSend             = @$user->total_sender_diamonds;

        $senderNum        = floor($diamondSend);

        $star_level      = @$user->total_received_level;

        $firstVip_type1          = $user->receiverLevel;

        $star_level_img = !is_null($firstVip_type1) ? $firstVip_type1->img : '';
        $vipsData = LevelTier::groupedByTypeCached();

        $current_star_num = self::getCurrentLevelFromCache(1, $star_level, 'exp', $vipsData);

        $gold_level             = @$user->total_sender_level;

        $firstVip_type2          = $user->senderLevel;
        $gold_level_img = !is_null($firstVip_type2) ? $firstVip_type2->img : '';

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
     * Same output contract as level_center(), but built for list responses:
     * it receives a pre-built (cached) vips collection and relies on the
     * eager-loaded receiverLevel/senderLevel relations instead of issuing a
     * vips query and two lazy relation queries per row.
     *
     * @param  \App\Models\User  $user  a fully loaded model (relations eager-loaded)
     * @param  \Illuminate\Support\Collection  $vipsData  vips grouped by type
     */
    public static function cached($user)
    {
        $vipsData = LevelTier::groupedByTypeCached();

        if (! $user instanceof User) {
            return new stdClass();
        }

        $diamondReceived = @$user->total_received_diamonds;
        $receivedNum     = floor($diamondReceived);
        $diamondSend     = @$user->total_sender_diamonds;
        $senderNum       = floor($diamondSend);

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

    public static function v2($user_id)
    {
        if (gettype($user_id) == 'integer') {
            $user = User::query()->find($user_id);
            if (!$user) return new stdClass();
        } else {
            $user = $user_id;
        }
        $diamondReceived = $user->total_received_diamonds;
        $receivedNum        =  floor($diamondReceived);
        $diamondSend             = $user->total_sender_diamonds;

        $senderNum        = floor($diamondSend);

        $star_level      = $user->total_received_level;


        $vipsData = self::levelLadders();

        $firstVip_type1 = self::searchVipByLevelAndType($vipsData, $star_level, 1);

        $star_level_img = !is_null($firstVip_type1) ? $firstVip_type1->img : '';


        $gold_level             = $user->total_sender_level;

        $firstVip_type2 = self::searchVipByLevelAndType($vipsData, $gold_level, 2);


        $vipsData = $vipsData->groupBy('type');

        // تعريف المتغيرات المطلوبة من المصفوفة المجمعة
        $current_star_num = self::getCurrentLevelFromCache(1, $star_level, 'exp', $vipsData);


        $gold_level_img = !is_null($firstVip_type2) ? $firstVip_type2->img : '';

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

    public static function per($user)
    {
        $gold_level             = $user->total_sender_level;
        $vipsData = self::laddersByType();


        $nextGoldData = self::getNextLevelDataFromCache(2, $gold_level, $vipsData);

        $diamondSend             = $user->total_sender_diamonds;

        $senderNum        = floor($diamondSend);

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

    /** every ladder the install has, by type, through the catalogue port (no ladder without the levels feature) */
    public static function laddersByType(): \Illuminate\Support\Collection
    {
        $catalog = app(\Modules\Levels\Contracts\LevelTierCatalog::class);

        return collect([1, 2, 3, 4, 5])->mapWithKeys(fn ($type) => [$type => collect($catalog->byType($type))])->filter(fn ($ladder) => $ladder->isNotEmpty());
    }

    /** the level a total exp reaches on a ladder: null when the install has no such ladder (what the base asks to leave a stored level alone) */
    public static function levelForExp(int $type, int|float $exp): ?int
    {
        $catalog = app(\Modules\Levels\Contracts\LevelTierCatalog::class);
        if ($catalog->byType($type) === []) {
            return null;
        }

        return $catalog->levelForExp($type, $exp)?->level ?? 0;
    }

    /** the receiver (1) and sender (2) ladders as one collection of rows with level / type / exp / img, read through the catalogue port */
    private static function levelLadders(): \Illuminate\Support\Collection
    {
        $catalog = app(\Modules\Levels\Contracts\LevelTierCatalog::class);

        return collect([1, 2])->flatMap(fn ($type) => $catalog->byType($type))->values();
    }

    public static function searchVipByLevelAndType($vips, $level, $type)
    {
        foreach ($vips as $vip) {
            if ($vip->level == $level && $vip->type == $type) {
                return $vip;
            }
        }
    }


    public static function byId($user_id)
    {
        $user = User::query()->find($user_id);
        $star_level      = self::legacyLevel($user_id, 1);


        $star_level_img      = self::legacyLevel($user_id, 1, true);
        $current_star_num = self::getCurrentLevel(1, $star_level, 'exp');
        $next_star_num   = self::getNextLevel(1, $star_level, 'exp');
        $next_star_level = self::getNextLevel(1, $star_level, 'level');

        $gold_level      = self::legacyLevel($user_id, 2);


        $gold_level_img      = self::legacyLevel($user_id, 2, true);
        $current_gold_num = self::getCurrentLevel(2, $gold_level, 'exp');
        $next_gold_num   = self::getNextLevel(2, $gold_level, 'exp');
        $next_gold_level = self::getNextLevel(2, $gold_level, 'level');

        $data['receiver_img']        = $star_level_img;
        $data['sender_img']          = $gold_level_img;

        $data['sender_level'] = @$user->total_sender_level;
        $data['receiver_level'] = @$user->total_received_level;

        return $data;
    }

    public static function search($user_id)
    {
        if (gettype($user_id) == 'integer') {
            $user = User::query()->find($user_id);
            if (!$user) return new stdClass();
        } else {
            $user = $user_id;
        }

        $star_level = $user->total_received_level;

        $vipsData = self::levelLadders();

        $firstVip_type1 = self::searchVipByLevelAndType($vipsData, $star_level, 1);

        $star_level_img = !is_null($firstVip_type1) ? $firstVip_type1->img : '';

        $gold_level             = $user->total_sender_level;

        $firstVip_type2 = self::searchVipByLevelAndType($vipsData, $gold_level, 2);

        $gold_level_img = !is_null($firstVip_type2) ? $firstVip_type2->img : '';

        $data['receiver_img']        = $star_level_img;
        $data['sender_img']          = $gold_level_img;

        return $data;
    }

    //المستوى الأقصى ونقاط الخبرة
    public static function getNextLevel($type = null, $level = 0, $field = null)
    {
        if (!$type || !$field) return 0;

        $ladder = app(\Modules\Levels\Contracts\LevelTierCatalog::class)->byType((int) $type);
        $max  = $ladder === [] ? null : collect($ladder)->sortByDesc('exp')->first()->$field;
        $next = app(\Modules\Levels\Contracts\LevelTierCatalog::class)->nextAfter((int) $type, (int) $level)?->$field ?: 0;
        return ($next ?: $max);
    }


    public static function getCurrentLevel($type = null, $level = 0, $field = null)
    {
        if (!$type || !$field) return 0;
        $le = app(\Modules\Levels\Contracts\LevelTierCatalog::class)->find((int) $type, (int) $level)?->$field ?: 0;
        return ($le);
    }
    /** the two images only, by id (an unknown id: an empty object) */
    public static function mini($user_id)
    {
        $user = User::query()->find($user_id);
        if (!$user) {
            return new stdClass();
        }

        return self::miniImages($user);
    }

    /** the two images only, of an id or of a model (a falsy user: empty images) */
    public static function miniV2($user_id)
    {
        if (gettype($user_id) == 'integer') {
            $user = User::query()->find($user_id);
            if (!$user) return new stdClass();
        } else {
            $user = $user_id;
        }

        if (!$user) {
            return [
                'receiver_img' => '',
                'sender_img' => ''
            ];
        }

        return self::miniImages($user);
    }

    private static function miniImages($user): array
    {
        $catalog = app(\Modules\Levels\Contracts\LevelTierCatalog::class);
        $star_level = $user->received_level + $user->sub_receiver_level;
        $firstVip = $catalog->find(1, (int) $star_level);
        $data['receiver_img'] = !is_null($firstVip) ? $firstVip->img : '';

        $gold_level = $user->sender_level + $user->sub_sender_level;
        $firstVip_type2 = $catalog->find(2, (int) $gold_level);
        $data['sender_img'] = !is_null($firstVip_type2) ? $firstVip_type2->img : '';

        return $data;
    }
}
