<?php

namespace Modules\Chat\Support;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class ChatStatistics
{
    public const PERIODS = ['day' => 1, 'week' => 7, 'month' => 30];

    public const TTL = 300;

    public static function figures(string $period, bool $previous = false): array
    {
        [$from, $to] = self::window($period, $previous);

        return Cache::remember("chat_stats:figures:{$period}:" . ($previous ? 'prev' : 'now') . ':' . $from->format('YmdH'), self::TTL, function () use ($from, $to) {
            [$a, $b] = [self::firstIdAtOrAfter($from), self::firstIdAtOrAfter($to)];
            $row = DB::table('chat_messages')->where('id', '>=', $a)->where('id', '<', $b)->where('kind', 'user')
                ->selectRaw('COUNT(*) AS messages, COUNT(DISTINCT chat_room_id) AS rooms, COUNT(DISTINCT user_id) AS senders')->first();

            return [
                'messages' => (int) ($row->messages ?? 0),
                'rooms' => (int) ($row->rooms ?? 0),
                'senders' => (int) ($row->senders ?? 0),
                'reports' => (int) DB::table('chat_reports')->where('created_at', '>=', $from)->where('created_at', '<', $to)->count(),
            ];
        });
    }

    public static function change(int $now, int $before): ?string
    {
        if ($before === 0) {
            return null;
        }
        $percent = (int) round(($now - $before) / $before * 100);

        return ($percent >= 0 ? '+' : '') . $percent . '%';
    }

    public static function perDay(int $days): array
    {
        return Cache::remember("chat_stats:per_day:{$days}:" . self::today()->format('Ymd'), self::TTL, function () use ($days) {
            $labels = [];
            $values = [];
            for ($i = $days - 1; $i >= 0; $i--) {
                $day = self::today()->subDays($i);
                $a = self::firstIdAtOrAfter($day);
                $b = self::firstIdAtOrAfter($day->addDay());
                $labels[] = $day->format('m-d');
                $values[] = (int) DB::table('chat_messages')->where('id', '>=', $a)->where('id', '<', $b)->where('kind', 'user')->count();
            }

            return ['labels' => $labels, 'values' => $values];
        });
    }

    public static function topSenders(string $period, int $limit = 10): array
    {
        [$from, $to] = self::window($period, false);
        $rows = Cache::remember("chat_stats:top:{$period}:{$limit}:" . $from->format('YmdH'), self::TTL, function () use ($from, $to, $limit) {
            [$a, $b] = [self::firstIdAtOrAfter($from), self::firstIdAtOrAfter($to)];

            return DB::table('chat_messages')->where('id', '>=', $a)->where('id', '<', $b)->where('kind', 'user')->whereNotNull('user_id')
                ->selectRaw('user_id, COUNT(*) AS total')->groupBy('user_id')->orderByDesc('total')->orderBy('user_id')->limit($limit)->get()
                ->map(fn ($r) => ['id' => (int) $r->user_id, 'count' => (int) $r->total])->all();
        });
        $users = User::query()->whereIn('id', array_column($rows, 'id'))->get()->keyBy('id');

        return array_values(array_filter(array_map(fn ($r) => isset($users[$r['id']]) ? ['user' => $users[$r['id']], 'count' => $r['count']] : null, $rows)));
    }

    public static function window(string $period, bool $previous): array
    {
        $days = self::PERIODS[$period] ?? 1;
        $to = self::today()->addDay();
        $from = $to->subDays($days);
        if ($previous) {
            return [$from->subDays($days), $from];
        }

        return [$from, $to];
    }

    private static function today(): CarbonImmutable
    {
        return CarbonImmutable::today();
    }

    public static function firstIdAtOrAfter(CarbonImmutable $at): int
    {
        $isPastDay = $at->lessThanOrEqualTo(self::today());
        $key = 'chat_stats:first_id:' . $at->format('YmdHis');
        if ($isPastDay && ($kept = Cache::get($key)) !== null) {
            return (int) $kept;
        }

        $low = (int) (DB::table('chat_messages')->min('id') ?? 0);
        $high = (int) (DB::table('chat_messages')->max('id') ?? 0) + 1;
        $when = $at->format('Y-m-d H:i:s');
        while ($low < $high) {
            $mid = intdiv($low + $high, 2);
            $created = DB::table('chat_messages')->where('id', '>=', $mid)->orderBy('id')->limit(1)->value('created_at');
            if ($created === null || (string) $created >= $when) {
                $high = $mid;
            } else {
                $low = $mid + 1;
            }
        }

        if ($isPastDay) {
            Cache::forever($key, $low);
        }

        return $low;
    }
}
