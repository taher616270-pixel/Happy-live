<?php

namespace Modules\Chat\Entities;

use Illuminate\Database\Eloquent\Model;

class ChatReportMessage extends Model
{
    protected $table = 'f_chat__report_messages';

    protected $guarded = [];

    protected $casts = [
        'chat_report_id' => 'integer',
        'chat_message_id' => 'integer',
        'sender_id' => 'integer',
        'sent_at' => 'datetime',
    ];
}
