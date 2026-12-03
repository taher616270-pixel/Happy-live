<?php

namespace Modules\Chat\Entities;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class ChatMessage extends Model
{
    protected $guarded = [];

    protected $casts = [
        'server_seq' => 'integer',
        'system_meta' => 'array',
        'edited_at' => 'datetime',
        'link_preview' => 'array',
    ];

    public function room()
    {
        return $this->belongsTo(ChatRoom::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function reacts()
    {
        return $this->hasMany(React::class);
    }

    public function albums()
    {
        return $this->hasMany(MessageAlbum::class);
    }

    public function scopeByUserInRoom($query, $chatRoomId, $userId)
    {
        return $query->where('chat_room_id', $chatRoomId)->where('user_id', $userId);
    }
}
