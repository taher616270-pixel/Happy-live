<?php

namespace Modules\Chat\Support;

use Illuminate\Support\Facades\DB;

final class ChatPeers
{
    public static function of(int $userId, int $limit = 100): array
    {
        $rows = DB::table('chat_rooms')
            ->where(fn ($q) => $q->where('user_id', $userId)->orWhere('user_id2', $userId))
            ->whereNotNull('user_id')
            ->whereNotNull('user_id2')
            ->orderByDesc('updated_at')
            ->limit($limit)
            ->get(['user_id', 'user_id2']);

        $ids = [];
        foreach ($rows as $row) {
            $peer = (int) ($row->user_id === $userId ? $row->user_id2 : $row->user_id);
            if ($peer > 0 && $peer !== $userId) {
                $ids[$peer] = $peer;
            }
        }

        return array_values($ids);
    }
}
