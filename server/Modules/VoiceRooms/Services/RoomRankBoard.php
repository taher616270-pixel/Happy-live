<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Services;

use App\Models\User;
use App\Support\Avatar;
use App\Support\FeatureCalls;
use App\Support\UserPayload;
use Carbon\Carbon;
use Modules\VoiceRooms\Gifts\Services\RoomGiftLedger;
use Modules\VoiceRooms\Gifts\Support\RoomRank;

/**
 * The rank sheet of one room (the sheet the cup beside the room's name opens): who sent most in it, or who was given most, for a day, a week or
 * a month. The monthly tab is Room Rank: the same window ({@see RoomRank::window()}) over the same ledger, so the figure on top of the room is
 * the sum of the monthly tab's whole column, and opening that tab puts the room's counter right.
 *
 * Classes: 1 = diamonds (who was given), 2 = coins (who sent). Periods: 1 = today, 2 = this week, 3 = this month, in the app's time.
 * What each row sent is a person's money: it ships on the reader's own row and in the reader's own card, and every row carries the step to the
 * row above it (`gap_to_above`), as the other boards do.
 */
final class RoomRankBoard
{
    public const CLASSES = [1, 2];

    public const PERIODS = [1, 2, 3];

    /** @return array{0: Carbon, 1: Carbon} */
    public static function window(int $period): array
    {
        if ($period === 3) {
            return RoomRank::window();
        }

        $now = Carbon::now();

        return $period === 2
            ? [$now->copy()->startOfWeek(Carbon::SUNDAY), $now->copy()->endOfWeek(Carbon::SATURDAY)]
            : [$now->copy()->startOfDay(), $now->copy()->endOfDay()];
    }

    /** @return array{user: array<string, mixed>, top: list<array<string, mixed>>, other: list<array<string, mixed>>} */
    public function build(User $reader, int $roomId, int $class, int $period, int $limit = 20): array
    {
        [$from, $to] = self::window($period);
        $side = $class === 1 ? 'receiver' : 'sender';

        $rows = RoomGiftLedger::board($roomId, $side, $from, $to, $limit);

        if ($period === 3) {
            // the monthly tab's sum is Room Rank's own figure: the counter is rewritten from it
            RoomRank::rebuild($roomId, (int) round(RoomGiftLedger::roomTotal($roomId, $from, $to)));
        }

        $users = User::query()->with('profile')->whereIn('id', array_map(fn ($r) => $r->member_id, $rows))->get()->keyBy('id');
        $levels = $this->levelImages();
        $icons = $this->vipIcons([...array_keys($users->all()), (int) $reader->id]);

        $board = [];
        $previous = null;
        $ownRank = null;
        $ownGap = null;
        foreach ($rows as $row) {
            $user = $users->get($row->member_id);
            if (! $user) {
                continue;
            }
            $rank = count($board) + 1;
            $gap = $previous === null ? null : (int) ceil(max(0.0, $previous - $row->exp) + 1);
            $previous = $row->exp;
            $isMe = (int) $user->id === (int) $reader->id;
            if ($isMe) {
                $ownRank = $rank;
                $ownGap = $gap;
            }
            $card = $this->card($user, $levels, $icons) + [
                'rank' => $rank,
                'is_me' => $isMe,
                'gap_to_above' => $gap,
                'gap_to_above_text' => $gap === null ? null : numToString($gap),
            ];
            if ($isMe) {
                $card['score'] = (int) ceil($row->exp);
                $card['score_text'] = numToString((int) ceil($row->exp));
            }
            $board[] = $card;
        }

        // a reader outside the rows still has a total of his own
        $ownScore = $ownRank !== null
            ? (int) ceil($rows[$ownRank - 1]->exp ?? 0)
            : (int) ceil(RoomGiftLedger::memberTotal($roomId, $side, (int) $reader->id, $from, $to));

        $placeholder = $this->card(null, $levels) + ['rank' => 0, 'is_me' => false, 'gap_to_above' => null, 'gap_to_above_text' => null];
        while (count($board) < 3) {
            $board[] = $placeholder;
        }

        $me = array_merge($this->card($reader, $levels, $icons), [
            'sender_img' => (string) (method_exists($reader, 'getImageReceiverOrSender') ? ($reader->getImageReceiverOrSender('sender_id', 2)?->img ?? '') : ''),
        ]) + [
            'rank' => $ownRank,
            'score' => $ownScore,
            'score_text' => numToString($ownScore),
            'gap_to_above' => ($ownScore <= 0 || $ownGap === null) ? null : $ownGap,
            'gap_to_above_text' => ($ownScore <= 0 || $ownGap === null) ? null : numToString($ownGap),
        ];

        return ['user' => $me, 'top' => array_slice($board, 0, 3), 'other' => array_slice($board, 3)];
    }

    /**
     * The worn VIP icon of many users with the shape of its picture, the way the other boards read it (`mall.vip_icons_media`, at most 50 ids a call):
     * `[userId => ['img' => string, 'aspect' => ?float]]`, a user with none is absent. A server without the store answers nothing.
     *
     * @param  array<int, int|string|null>  $userIds
     * @return array<int, array{img: string, aspect: ?float}>
     */
    private function vipIcons(array $userIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $userIds))));
        $out = [];
        foreach (array_chunk($ids, 50) as $chunk) {
            foreach ((array) FeatureCalls::call('mall.vip_icons_media', [], $chunk) as $id => $row) {
                $img = (string) ($row['img'] ?? '');
                if ($img === '') {
                    continue;
                }
                $out[(int) $id] = ['img' => $img, 'aspect' => isset($row['aspect']) ? (float) $row['aspect'] : null];
            }
        }

        return $out;
    }

    /**
     * @param array<int, string> $levels level => image
     * @param array<int, array{img: string, aspect: ?float}> $icons the worn VIP icons of the page, one read for all of it
     */
    private function card(?User $user, array $levels, array $icons = []): array
    {
        if ($user === null) {
            return [
                'user_id' => 0, 'uid' => '', 'name' => '', 'avatar' => '', 'frame' => '', 'frame_id' => 0, 'type_user' => 0,
                'vip_level' => 0, 'sender_level' => 0, 'receiver_level' => 0, 'vip_level_img' => '', 'vip_aspect' => null, 'sender_level_img' => '',
                'receiver_level_img' => '', 'sender_img' => '', 'reseverimg' => '', 'country' => null, 'age' => 0,
                'achievement_images' => [], 'color_name' => '', 'room' => null,
            ];
        }

        $frame = FeatureCalls::call('mall.user_dress', '', $user->id, $user->dress_1, 4, 'img2', true)
            ?: FeatureCalls::call('mall.user_dress', '', $user->id, $user->dress_1, 4, 'img1', true);
        $vip = FeatureCalls::call('vip.card', 0, 'rank', $user->id);
        $vipImg = FeatureCalls::call('vip.card', new \stdClass(), 'rankImage', $user->id);
        // the colour of the name the person wears (the store's part: a colour in the pack, the vip card says which)
        $hasColor = FeatureCalls::call('mall.has_in_pack', false, $user->id, 18, true);
        $color = $hasColor ? FeatureCalls::call('vip.card', '', 'ware', $user->id, ['type' => 18, 'item' => 'color', 'isLatest' => false]) : null;

        return [
            'user_id' => (int) $user->id,
            'uid' => (string) ($user->uid ?? ''),
            'name' => (string) ($user->name ?? ''),
            'avatar' => (string) (Avatar::of($user) ?? ''),
            'frame' => is_string($frame) ? $frame : '',
            'frame_id' => $user->dress_1 ?: 0,
            'type_user' => (int) ($user->type_user ?? 0),
            'vip_level' => is_int($vip) ? $vip : 0,
            'sender_level' => $user->total_sender_level ?? 0,
            'receiver_level' => $user->total_received_level ?? 0,
            // the icon he wears (the one the identity row draws) with the shape of its picture; none worn there = the rank image as before, with no shape
            'vip_level_img' => ($icons[(int) $user->id]['img'] ?? null) ?? (is_string($vipImg) ? $vipImg : ''),
            'vip_aspect' => $icons[(int) $user->id]['aspect'] ?? null,
            'sender_level_img' => $levels[(int) $user->total_sender_level] ?? '',
            'receiver_level_img' => $levels[(int) $user->total_received_level] ?? '',
            'country' => method_exists($user, 'country') ? $user->country : null,
            'age' => $user->profile->age ?? '',
            'sender_img' => '',
            'reseverimg' => '',
            'achievement_images' => $this->medals($user),
            'color_name' => is_string($color) && $color !== 'NULL' ? $color : '',
            'room' => null,
        ];
    }

    /**
     * The medals worn next to a person on a board row (the achievement feature answers `user_achievement_levels`; without it, none).
     *
     * @return list<array{image: string, title: string, created_at: null}>
     */
    private function medals(User $user): array
    {
        $levels = UserPayload::value(null, 'user_achievement_levels', $user, null);
        if ($levels === null) {
            return [];
        }

        $rows = is_object($levels) && method_exists($levels, 'resolve') ? $levels->resolve() : (array) $levels;

        return collect($rows)
            ->map(fn ($row) => (array) $row)
            ->filter(fn (array $row) => ($row['image'] ?? '') !== '')
            ->map(fn (array $row) => ['image' => (string) $row['image'], 'title' => (string) ($row['description'] ?? ''), 'created_at' => null])
            ->values()
            ->all();
    }

    /**
     * level => the image of the highest-starting row at that level on any ladder (the levels feature answers; without it every image is blank).
     *
     * @return array<int, string>
     */
    private function levelImages(): array
    {
        $ladders = FeatureCalls::call('levels.card', null, 'ladders');
        if (! is_iterable($ladders)) {
            return [];
        }

        $best = [];
        foreach ($ladders as $rows) {
            foreach ($rows as $row) {
                $level = (int) $row->level;
                if (! isset($best[$level]) || $row->exp > $best[$level]->exp) {
                    $best[$level] = $row;
                }
            }
        }

        return array_map(fn ($row) => (string) ($row->img ?? ''), $best);
    }
}
