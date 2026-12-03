<?php

namespace Modules\Chat\Entities;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChatRoomMember extends Model
{
    protected $fillable = [
        'chat_room_id',
        'user_id',
        'role',
        'status',
        'muted_until',
        'last_read_seq',
        'cleared_seq',
        'pinned_at',
        'hidden_at',
        'joined_at',
        'left_at',
    ];

    protected $casts = [
        'chat_room_id' => 'integer',
        'user_id' => 'integer',
        'last_read_seq' => 'integer',
        'cleared_seq' => 'integer',
        'pinned_at' => 'datetime',
        'hidden_at' => 'datetime',
        'muted_until' => 'datetime',
        'joined_at' => 'datetime',
        'left_at' => 'datetime',
    ];

    public static function advanceReadCursor(int $roomId, int $userId, int $serverSeq): void
    {
        static::firstOrCreate(
            ['chat_room_id' => $roomId, 'user_id' => $userId],
            ['status' => 'active', 'last_read_seq' => 0]
        );

        \Illuminate\Support\Facades\DB::update(
            'UPDATE chat_room_members
                SET last_read_seq = GREATEST(CAST(last_read_seq AS SIGNED), ?),
                    updated_at = ?
              WHERE chat_room_id = ? AND user_id = ?',
            [$serverSeq, now(), $roomId, $userId]
        );
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(ChatRoom::class, 'chat_room_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
