<?php

namespace Modules\Ranking\Services;

use App\Models\User;
use App\Helpers\Common;
use App\Helpers\LogHelper;
use Modules\Ranking\Support\RankingHelper;
use Modules\Ranking\Support\UserRelations;

use Illuminate\Log\LogManager;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

use Illuminate\Pagination\Paginator;
use Modules\Ranking\Repositories\RankingRepository;

use Illuminate\Pagination\LengthAwarePaginator;

class RankingService
{
    protected $rankingRepo;


    public function __construct(
        RankingRepository $rankingRepo
    ) {
        $this->rankingRepo = $rankingRepo;
    }

    /**
     * Backward-compat mapping for /api/ranking.
     *   class → unified ranking section: 2=wealth 1=charm 6=games 5=agency 4=lucky
     *   type  → period: 0=hourly 1=daily 2=weekly 3=monthly
     */
    public const CLASS_TO_SECTION = [
        1 => 'charm',
        2 => 'wealth',
        4 => 'lucky',
        5 => 'agency',
        6 => 'games',
    ];

    public const TYPE_TO_PERIOD = [
        0 => 'hourly',
        1 => 'daily',
        2 => 'weekly',
        3 => 'monthly',
    ];

    /**
     * class → [relation used by transformData/prepareResponse to read the ranker].
     * For user-backed sections the member id is a user id. Agency (5) hydrates an Agency under the `ranker` relation and
     * is handled by its own branch in handleRedisRanking — kept here for completeness.
     */
    private const CLASS_TO_RELATION = [
        1 => 'receiver',
        2 => 'sender',
        4 => 'user',
        5 => 'ranker',
        6 => 'user',
    ];

    /**
     * Single ranking entry point for /api/ranking. The unified Redis sorted sets
     * (RankingScoreService) are the ONLY source — every class (1,2,3,4,5,6) reads
     * Redis. No feature flag, no legacy cron/cache fallback.
     */
    public function getRanking22(int $class, int $type, $user, int $limit)
    {
        return $this->handleRedisRanking($class, $type, $limit, $user);
    }

    /**
     * The ordered [member, score] pairs of a board: the Redis sorted set, or (only when that bucket is empty) the same DB
     * source the backfill uses. The one read both the API and the panel's board page make, so they cannot disagree.
     *
     * @return array{0: array<int, array{member:string, score:float}>, 1: bool} the pairs, and whether they came from the fallback
     */
    private function boardTopN(string $section, string $period, int $limit): array
    {
        $topN = app(\Modules\Ranking\Services\RankingScoreService::class)->topN($section, $period, $limit);

        // On-read DB fallback, gated strictly to the empty-bucket case. The hourly
        // bucket rolls every hour and is empty until the first write/backfill, which
        // would blank the board for up to 15 min each hour; the fallback fills it
        // from the same DB source the backfill uses (cached). The hot path (bucket
        // populated) stays pure-Redis — zero extra cost.
        if (empty($topN)) {
            $topN = $this->rankingRepo->fallbackTopN($section, $period, $limit);

            return [$topN, ! empty($topN)];
        }

        return [$topN, false];
    }

    /**
     * A board for the admin panel (Ranking > Ranking board): the rows of the API's board for the same class, type and limit, read through
     * the same topN, hydration and row building (transformData), with every total visible. No own card. Agency rows (class 5) come from
     * the source the agencies feature registered, as the API's do.
     *
     * @return list<array<string, mixed>> rank, name, avatar, public_id, levels, vip, medals, score, score_text, gap_to_above
     */
    public function panelBoard(int $class, int $type, int $limit): array
    {
        $section = self::CLASS_TO_SECTION[$class] ?? 'charm';
        $period = self::TYPE_TO_PERIOD[$type] ?? 'daily';

        [$topN] = $this->boardTopN($section, $period, $limit);

        if ($class === 5) {
            $rows = [];
            foreach ($this->rankingRepo->hydrateAgencyRanking($topN)->items() as $item) {
                $agency = $item->ranker ?? null;
                $score = (int) ceil((float) $item->total_gifts);
                $rows[] = [
                    'rank' => (int) $item->rank,
                    'name' => (string) ($agency->name ?? ''),
                    'avatar' => (string) ($agency->img ?? ''),
                    'public_id' => (string) ($agency->id ?? ''),
                    'score' => $score,
                    'score_text' => numToString($score),
                    'gap_to_above' => $item->gap_to_above,
                    'gap_to_above_text' => $item->gap_to_above === null ? null : numToString($item->gap_to_above),
                ];
            }

            return $rows;
        }

        $relation = self::CLASS_TO_RELATION[$class] ?? 'user';
        $data = $this->rankingRepo->hydrateRanking($topN, $relation, $class);
        $this->transformData($data, $class, 'user_id', $relation, RankingVisibility::seesEverything());

        $ids = $data->pluck('user_id')->all();
        $users = $ids === [] ? collect() : User::query()->whereIn('id', $ids)->get()->keyBy('id');

        return $data->map(function ($row) use ($users) {
            $r = $row->toArray();
            $r['public_id'] = (string) ($users[$row->user_id]->public_id ?? '');

            return $r;
        })->values()->all();
    }

    /**
     * Unified Redis read path. Same response contract as before
     * ({user, top, other, others_pagination}) so the app never breaks:
     *   topN (ZREVRANGE) → hydrate (WHERE id IN ≤10, limited eager-load, Redis order)
     *   → transformData → prepareResponse, then the requesting user's own card is
     *   forced from scoreAndRank (ZSCORE + ZREVRANK) so it shows even outside top 10.
     *
     * Agency (class 5) is fully on Redis too: the agencies feature (the RankingSources
     * registry) hydrates the agency rows and its own resource presents them
     * (RankingHelper::transformData); without that feature the board is empty.
     */
    protected function handleRedisRanking(int $class, int $type, int $limit, $user)
    {
        $section  = self::CLASS_TO_SECTION[$class] ?? 'charm';
        $period   = self::TYPE_TO_PERIOD[$type] ?? 'daily';
        $relation = self::CLASS_TO_RELATION[$class] ?? 'user';

        $scores = app(\Modules\Ranking\Services\RankingScoreService::class);

        [$topN, $fromFallback] = $this->boardTopN($section, $period, $limit);

        if ($class == 5) {
            // Agency: hydrated by the agencies feature's source, whose resource gates its own
            // score against ScoreVisibility::maySeeAgencyScore().
            return $this->rankingRepo->hydrateAgencyRanking($topN);
        }

        $data = $this->rankingRepo->hydrateRanking($topN, $relation, $class);

        // Authoritative own-card score/rank straight from Redis (always present,
        // even when the user is outside the hydrated top N). The rank is taken from
        // scoreAndRank (ZREVRANK) — NOT from scanning the top-N collection, which
        // only holds the first $limit members and uses the receiver_id key.
        // When the data came from the DB fallback (empty Redis bucket), derive the
        // own card from the fallback rows instead of an empty ZSET.
        if ($fromFallback) {
            [$ownScore, $ownRank] = $this->ownFromFallback($topN, $user->id);
            $ownGap = $this->gapFromFallback($topN, $ownRank, $ownScore);
        } else {
            $own = $scores->scoreAndRank($section, $period, $user->id);
            $ownScore = $own['score'];
            $ownRank = $own['rank'];
            $ownGap = $scores->gapToAbove($section, $period, $ownRank, $ownScore);
        }
        $userExp = (object) ['exp' => $ownScore];

        $visibility = app(RankingVisibility::class);

        $this->transformData($data, $class, 'user_id', $relation, $visibility);

        return $this->prepareResponse($data, $user, $type, 'user_id', $user->id, $class, $limit, $userExp, $ownRank, $ownGap);
    }

    /**
     * The board rows leave here carrying rank, identity and `gap_to_above`: the
     * step from this row to the row directly above it. `score` - the absolute
     * total - is still stamped only on the rows $visibility allows.
     *
     * The gap ships on EVERY row by the owner's explicit instruction: a board is
     * read to find out what it takes to move up, and a column that answers that
     * for one reader and stays blank for the other nine rows answers nothing.
     *
     * The trade this makes is known and was accepted: gaps chain, so a reader who
     * knows one absolute score (everyone knows their own) can add the published
     * differences back up and reconstruct every score on the board. The absolute
     * figures stay gated anyway - that gate is what keeps a stranger's total out
     * of the payload of a viewer who has no score of their own on the board.
     */
    protected function transformData(&$data, $class, $key, $relation, RankingVisibility $visibility)
    {
        $data = $data->reject(function ($q) {
            return $q->exp == 0;
        });

        // Rank and gap in one pass over the ordering already in hand: no query,
        // and the step can never disagree with the position printed next to it.
        //
        // +1 rather than the bare difference - matching the row above is not
        // passing it, and a gap of 0 would read as "you are already there".
        $previousScore = null;

        $data = $data->values()->map(function ($item, $index) use (&$previousScore) {
            $item->rank = $index + 1;

            $score = (float) $item->exp;
            // Rank 1 has nothing above it, so there is no step to print.
            $item->gap_to_above = $previousScore === null
                ? null
                : (int) ceil(max(0.0, $previousScore - $score) + 1);
            $previousScore = $score;

            return $item;
        });


        // the worn VIP icon (picture and shape) of the whole page in one read, never one per row
        $vipIcons = $this->vipIcons($data->map(fn ($v) => $v->$relation?->id)->filter()->all());

        $data = $data->map(function ($v) use ($key, $class, $relation, $visibility, $vipIcons) {
            $achievement_images = [];
            $user = $v->$relation;

            if ($user == null) {
                return null;
            }

            $hasColor = \App\Support\FeatureCalls::call('mall.has_in_pack', false, $user->id, 18, true);

            $color_name = $hasColor ? \App\Support\FeatureCalls::call('vip.card', '', 'ware', $user->id, ['type' => 18, 'item' => 'color', 'isLatest' => false]) : null;
            $color_name = is_string($color_name) ? $color_name : '';
            if ($medals = UserRelations::get($user, 'medals')) {
                foreach ($medals as $medal) {
                    if ($medal->achievementLevel) {
                        $achievementData = [
                            'image' => @$medal->achievementLevel->valid_image,
                            'title' => @$medal->achievementLevel?->achievement?->name ?? '',
                            'created_at' => @$medal->created_at,
                        ];
                        $achievement_images[] = $achievementData;
                    }
                }
            }

            $v->user_id = $user->id;
            $v->color_name = $color_name;

            $score = (int) ceil((float) $v->exp);
            unset($v->exp);

            $v->is_me = $visibility->isSelf($user->id);

            if ($visibility->maySeeScoreOf($user->id, $user->agency_id ?? null)) {
                $v->score = $score;
                $v->score_text = numToString($score);
            }

            // Stamped for every row above, in the ranking pass. Only the
            // display copy is built here, beside the score it reads like.
            $v->gap_to_above_text = $v->gap_to_above === null
                ? null
                : numToString($v->gap_to_above);

            $v->name = $user->name;
            $v->avatar = \App\Support\Avatar::of($user);
            $v->frame = \App\Support\FeatureCalls::call('mall.user_dress', '', $user->id, $user->dress_1, 4, 'img2', true) ?: \App\Support\FeatureCalls::call('mall.user_dress', '', $user->id, $user->dress_1, 4, 'img1', true);
            $v->frame_id = $user->dress_1;
            $v->type_user =  intval(@$user->type_user) ?: 0;

            $v->vip_level = UserRelations::get($user, 'UserVip')?->level ?? 0;
            $v->sender_level = @$user->total_sender_level;
            $v->receiver_level = @$user->total_received_level;

            $total_received_level_img = \Modules\Ranking\Support\LevelImage::forLevel($user->total_received_level);
            $total_sender_level_img = \Modules\Ranking\Support\LevelImage::forLevel($user->total_sender_level);

            // the icon the user wears, the one the identity row draws (`vip/identity`), with the shape of its picture; none worn = '' and null
            $v->vip_level_img = $vipIcons[(int) $user->id]['img'] ?? '';
            $v->vip_aspect = $vipIcons[(int) $user->id]['aspect'] ?? null;
            $v->sender_level_img = @$total_received_level_img->img ?? '';
            $v->receiver_level_img = @$total_sender_level_img->img ?? '';

            $v->country = UserRelations::get($user, 'country');
            $v->age = @$user->profile->age ?? 'P';
            $v->achievement_images = $achievement_images;
            unset($v->$relation);
            return $v;
        })->reject(function ($v) {
            return $v == null;
        });
    }

    /**
     * The worn VIP icon of many users: `[userId => ['img' => string, 'aspect' => ?float]]`, a user with none is absent. The store answers
     * `mall.vip_icons_media` (the same call as `GET vip/identity`) for at most 50 ids in a fixed number of reads, so a page is one call
     * (two for a board of 100) whatever its length; a server without the store answers nothing and the rows carry '' and null.
     *
     * @param  array<int, int|null>  $userIds
     */
    private function vipIcons(array $userIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $userIds))));
        $out = [];
        foreach (array_chunk($ids, 50) as $chunk) {
            foreach ((array) \App\Support\FeatureCalls::call('mall.vip_icons_media', [], $chunk) as $id => $row) {
                $out[(int) $id] = [
                    'img' => (string) ($row['img'] ?? ''),
                    'aspect' => isset($row['aspect']) ? (float) $row['aspect'] : null,
                ];
            }
        }

        return $out;
    }

    protected function prepareResponse($data, $user, $type, $key, $userId, $class, $limit, $userExp = null, $authoritativeRank = null, ?float $ownGap = null)
    {

        $data->each(function ($item) {
            $hasColor = \App\Support\FeatureCalls::call('mall.has_in_pack', false, $item->user_id, 18, true) ?? '';
            $color = $hasColor ? \App\Support\FeatureCalls::call('vip.card', '', 'ware', $item->user_id, ['type' => 18, 'item' => 'color', 'isLatest' => false]) : null;
            $item->color_name = (is_string($color) && $color !== 'NULL') ? $color : '';
        });

        $achievement_images = [];
        if ($medals = UserRelations::get($user, 'medals')) {
            foreach ($medals as $medal) {
                if ($medal->achievementLevel) {
                    $achievementData = [
                        'image' => @$medal->achievementLevel->valid_image,
                        'title' => @$medal->achievementLevel?->achievement?->name ?? '',
                        'created_at' => @$medal->created_at,
                    ];
                    $achievement_images[] = $achievementData;
                }
            }
        }
        $kong['user_id']    = 0;
        $kong['uid']       = '';
        $kong['rank']       = 0;
        $kong['is_me']      = false;
        $kong['name']       = '';
        $kong['avatar']     = '';
        $kong['frame']      = '';
        $kong['frame_id']   = 0;
        $kong['sender_img'] = '';
        $kong['reseverimg'] = '';
        $kong['vip_level']  =  0;
        $kong['sender_level'] = 0;
        $kong['receiver_level'] = 0;

        $kong['vip_level_img'] = '';
        $kong['vip_aspect'] = null;
        $kong['sender_level_img'] = '';
        $kong['receiver_level_img'] = '';
        $kong['age'] = 0;

        $kong['type_user'] = 0;
        $kong['achievement_images'] = [];
        $kong['color_name'] = '';



        $data[0] = isset($data[0]) ? $data[0] : $kong;
        $data[1] = isset($data[1]) ? $data[1] : $kong;
        $data[2] = isset($data[2]) ? $data[2] : $kong;
        //        if ($limit == 3) return $data;


        // Redis path supplies the authoritative ZREVRANK (works even when the user
        // is outside the hydrated top N); without it the top-N collection is scanned by $key.
        $user->sort = $authoritativeRank !== null
            ? (string) $authoritativeRank
            : $this->getUserSortValue($data, $userId, $key);
        $user->user_id = $user->id;

        $arr['user'] = $user->only('user_id', 'uid', 'name', 'avatar', 'frame', 'frame_id', 'age');

        // the level ladders add this method to User when their feature is installed; without it the board still answers, with no image
        $sender_img = isset(\App\Support\UserExtensions::registered()['methods']['getImageReceiverOrSender'])
            ? (@$user->getImageReceiverOrSender('sender_id', 2)?->img ?? '')
            : '';
        $total_received_level_img = \Modules\Ranking\Support\LevelImage::forLevel($user->total_received_level);
        $total_sender_level_img = \Modules\Ranking\Support\LevelImage::forLevel($user->total_sender_level);
        $vip_level  = \App\Support\FeatureCalls::call('vip.card', 0, 'rank', $arr['user']['user_id']);
        $ownIcon = $this->vipIcons([(int) $arr['user']['user_id']])[(int) $arr['user']['user_id']] ?? null;
        $hasColor = \App\Support\FeatureCalls::call('mall.has_in_pack', false, $user->id, 18, true);

        $color_name = $hasColor ? \App\Support\FeatureCalls::call('vip.card', '', 'ware', $user->id, ['type' => 18, 'item' => 'color', 'isLatest' => false]) : null;
        $color_name = is_string($color_name) ? $color_name : '';

        // $levels =Common::getSenderAndReceiverLevels($user->id);
        if (gettype($vip_level) != 'integer') {
            $vip_level = 0;
        }

        $userData = $data->where($key, $user->id)->first();

        // The requester's own score: theirs to see, so it is always present here.
        $ownScore = (int) ceil((float) (($userExp != null) ? (@$userExp->exp ?? 0) : (@$userData->score ?? 0)));

        $arr['user']['rank'] = $authoritativeRank;
        $arr['user']['score'] = $ownScore;
        $arr['user']['score_text'] = numToString($ownScore);
        // null means "nothing to chase": rank 1, or not on the board yet. A user
        // sitting on zero is deliberately given null and not the leader's total,
        // because "you need 100,000" with a known own score of 0 IS the number
        // above them, published verbatim.
        $arr['user']['gap_to_above'] = ($ownScore <= 0 || $ownGap === null) ? null : (int) ceil($ownGap);
        $arr['user']['gap_to_above_text'] = $arr['user']['gap_to_above'] === null
            ? null
            : numToString($arr['user']['gap_to_above']);
        $arr['user']['sender_img'] = $sender_img;
        $arr['user']['vip_level']  = $vip_level ?? 0;
        $arr['user']['sender_level']  = $user->total_sender_level ?? '';
        $arr['user']['receiver_level']  = $user->total_received_level ?? '';
        $arr['user']['vip_level_img']  = $ownIcon['img'] ?? '';
        $arr['user']['vip_aspect']  = $ownIcon['aspect'] ?? null;
        $arr['user']['sender_level_img']  = $total_sender_level_img->img ?? '';
        $arr['user']['receiver_level_img']  = $total_received_level_img->img ?? '';
        $arr['user']['type_user'] =  intval(@$user->type_user) ?: 0;
        $arr['user']['country'] =  UserRelations::get($user, 'country');
        $arr['user']['age'] = @$user->profile?->age ?? '';
        $arr['user']['color_name'] = $color_name ?? '';
        $arr['user']['achievement_images'] = $achievement_images;


        $toArray = $data->toArray();
        $countData = count($data);
        $arr['top'] = $countData < 4 ? $data : array_slice($toArray, 0, 3);
        $arr['other'] = $countData < 4 ? [] : array_slice($toArray, 3);
        return $arr;
    }

    /**
     * Own-card score + 1-based rank from a DB-fallback topN (used only when the
     * Redis bucket was empty). The fallback array is already score-desc and sliced
     * to the limit, so a user outside it returns [0.0, null] — same "outside the
     * board" semantics as a Redis ZSCORE miss; prepareResponse renders it as 99+.
     *
     * @param array<int, array{member:string, score:float}> $topN
     * @return array{0: float, 1: ?int}
     */
    private function ownFromFallback(array $topN, int $userId): array
    {
        foreach ($topN as $i => $row) {
            if ((int) $row['member'] === $userId) {
                return [(float) $row['score'], $i + 1];
            }
        }

        return [0.0, null];
    }

    /**
     * Gap to overtake, derived from a DB-fallback topN (Redis bucket was empty).
     * Same "+1 to pass, not match" semantics as RankingScoreService::gapToAbove().
     *
     * @param array<int, array{member:string, score:float}> $topN
     */
    protected function gapFromFallback(array $topN, ?int $rank, float $score): ?float
    {
        if ($rank === null || $rank <= 1 || !isset($topN[$rank - 2])) {
            return null;
        }

        return max(0.0, (float) $topN[$rank - 2]['score'] - $score) + 1;
    }

    private function getUserSortValue($data, $user_id, $key = 'receiver_id')
    {
        $sort = 0;
        foreach ($data as $i => $v) {
            if (isset($v->$key) && $v->$key == $user_id) {
                $sort = $i + 1;
                break;
            }
        }
        return $sort ? (string) $sort : '99+';
    }

    public function getTodayTopUsers()
    {
        $topGamers = \App\Support\FeatureCalls::call('games.top_gamers', []);
        return [
            'sender'    => $this->getRankUserAvatars('wealth'),
            'receiver'  => $this->getRankUserAvatars('charm'),
            'top_gamer' => $topGamers,
        ];
    }

    /**
     * Home top-avatars from the unified Redis daily sorted sets (single system).
     * sender card = wealth section, receiver card = charm section. Hydrates only
     * the avatar relation, preserving Redis (score-desc) order.
     */
    protected function getRankUserAvatars(string $section, int $limit = 3): array
    {
        $scores = app(\Modules\Ranking\Services\RankingScoreService::class);
        $topN = $scores->topN($section, 'daily', $limit);

        return $this->rankingRepo
            ->topRankingAvatars($topN)
            ->values()
            ->toArray();
    }
}
