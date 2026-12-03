<?php

namespace Modules\Chat\Entities;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChatRoom extends Model
{
    public const MEDIA_DIR = 'Chat';

    public static function mediaDir(int $roomId): string
    {
        return self::MEDIA_DIR . '/chat_' . $roomId;
    }

    protected $guarded = [];

    protected $appends = ['unread_messages'];

    protected $casts = [
        'type' => 'string',
        'last_seq' => 'integer',
        'last_message_id' => 'integer',
        'last_message_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (ChatRoom $room) {
            if ($room->user_id && $room->user_id2 && $room->pair_key === null) {
                $room->pair_key = self::pairKey((int) $room->user_id, (int) $room->user_id2);
            }
        });
    }

    public static function pairKey(int $a, int $b): string
    {
        return min($a, $b) . '-' . max($a, $b);
    }

    public static function betweenOrCreate(int $a, int $b, array $attributes = []): self
    {
        $room = self::query()->where(fn ($q) => $q->betweenUsers($a, $b))->first();
        if ($room) {
            return $room;
        }

        try {
            return self::create(['user_id' => $a, 'user_id2' => $b] + $attributes);
        } catch (\Illuminate\Database\UniqueConstraintViolationException) {
            return self::where('pair_key', self::pairKey($a, $b))->firstOrFail();
        }
    }

    public function messages()
    {
        return $this->hasMany(ChatMessage::class)  
                    ->orderBy('id', 'desc');
    }

    public function unReadMessages()
    {
        return $this->hasMany(ChatMessage::class)->where('status', 'not Like', 'seen');
    }
  

    public function getUnreadMessagesAttribute()
    {
        $userId = auth()->id();
        return $this->messages()
            ->where('user_id', '<>', $userId)
            ->where('status', '<>', 'seen')
            ->count();
    }


    public function userOne()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function userTwo()
    {
        return $this->belongsTo(User::class, 'user_id2');
    }

    public function scopeBetweenUsers($query, $userId, $otherUserId)
    {
        return $query->where('user_id', $userId)->where('user_id2', $otherUserId)
            ->orWhere('user_id', $otherUserId)->where('user_id2', $userId);
    }

    public function lastMessage(): BelongsTo
    {
        return $this->belongsTo(ChatMessage::class, 'last_message_id');
    }
}
