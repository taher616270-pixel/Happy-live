<?php

namespace Modules\Chat\Http\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;

class NextServerSeqService
{
    public function next(int $roomId): int
    {
        $range = $this->reserve($roomId, 1);

        return $range['from'];
    }

    public function reserve(int $roomId, int $count): array
    {
        $count = max(1, $count);

        return $this->driver() === 'redis'
            ? $this->reserveViaRedis($roomId, $count)
            : $this->reserveViaDatabase($roomId, $count);
    }

    private function reserveViaDatabase(int $roomId, int $count): array
    {
        return DB::transaction(function () use ($roomId, $count) {
            DB::update(
                'UPDATE chat_rooms SET last_seq = last_seq + ?, updated_at = updated_at WHERE id = ?',
                [$count, $roomId]
            );

            $to = (int) DB::table('chat_rooms')->where('id', $roomId)->value('last_seq');

            return ['from' => $to - $count + 1, 'to' => $to];
        });
    }

    private function reserveViaRedis(int $roomId, int $count): array
    {
        $to = (int) Redis::connection($this->redisConnection())
            ->incrby($this->redisKey($roomId), $count);

        DB::update(
            'UPDATE chat_rooms SET last_seq = GREATEST(last_seq, ?), updated_at = updated_at WHERE id = ?',
            [$to, $roomId]
        );

        return ['from' => $to - $count + 1, 'to' => $to];
    }

    private function driver(): string
    {
        return config('chat.seq.driver', 'db');
    }

    private function redisConnection(): string
    {
        return config('chat.seq.redis_connection', 'default');
    }

    private function redisKey(int $roomId): string
    {
        return config('chat.seq.redis_key_prefix', 'chat:room:') . $roomId . ':seq';
    }
}
