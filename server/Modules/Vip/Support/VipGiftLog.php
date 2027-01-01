<?php

declare(strict_types=1);

namespace Modules\Vip\Support;

use Illuminate\Support\Facades\DB;
use Modules\Vip\Entities\UserVip;

/** The VIP gift history: written with the gift (same transaction), read for the center. Ids are users.id (the small id). */
final class VipGiftLog
{
    public const SEND = 'send';

    public const BUY = 'buy';

    /** the row the gift moved to (or made for) the recipient */
    public static function record(UserVip $row, int $senderId, int $recipientId, string $kind): void
    {
        DB::table('vip_gift_logs')->insert([
            'sender_id' => $senderId, 'recipient_id' => $recipientId, 'user_vip_id' => $row->id, 'vip_id' => $row->vip_id,
            'level' => $row->level, 'days' => (int) $row->days, 'qty' => max(1, (int) $row->qty), 'kind' => $kind, 'created_at' => now(),
        ]);
    }

    /**
     * @param 'sent'|'received'|'all' $direction
     * @return list<array<string,mixed>> newest first, at most $limit
     */
    public static function history(int $userId, string $direction = 'all', int $limit = 50): array
    {
        $q = DB::table('vip_gift_logs as g')
            ->leftJoin('users as s', 's.id', '=', 'g.sender_id')
            ->leftJoin('users as r', 'r.id', '=', 'g.recipient_id');
        match ($direction) {
            'sent' => $q->where('g.sender_id', $userId),
            'received' => $q->where('g.recipient_id', $userId),
            default => $q->where(fn ($w) => $w->where('g.sender_id', $userId)->orWhere('g.recipient_id', $userId)),
        };

        return $q->orderByDesc('g.id')->limit(max(1, min(200, $limit)))
            ->get(['g.id', 'g.sender_id', 'g.recipient_id', 'g.level', 'g.days', 'g.qty', 'g.created_at', 's.name as sender_name', 'r.name as recipient_name'])
            ->map(fn ($g) => [
                'id' => (int) $g->id,
                'direction' => (int) $g->sender_id === $userId ? 'sent' : 'received',
                'level' => $g->level === null ? null : (int) $g->level,
                'days' => (int) $g->days * max(1, (int) $g->qty),
                'user_id' => (int) $g->sender_id === $userId ? (int) $g->recipient_id : (int) $g->sender_id,
                'user_name' => (string) ((int) $g->sender_id === $userId ? $g->recipient_name : $g->sender_name),
                'created_at' => $g->created_at ? \Carbon\Carbon::parse($g->created_at)->toIso8601String() : null,
            ])->all();
    }
}
