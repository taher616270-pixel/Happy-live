<?php

namespace Modules\Chat\Entities;

use Illuminate\Database\Eloquent\Model;

class MessageReplay extends Model
{
    protected $guarded = [];

    public function message()
    {
        return $this->belongsTo(ChatMessage::class, 'message_id');
    }

    public function from_message()
    {
        return $this->belongsTo(ChatMessage::class, 'from_message_id');
    }
}
