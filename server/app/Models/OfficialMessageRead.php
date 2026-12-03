<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** What one user did with one message of the notifications inbox: read_at when he read it, opened_at when he opened it (from the push or the list). */
class OfficialMessageRead extends Model
{
    protected $table = 'official_message_reads';

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = [
        'read_at' => 'datetime',
        'opened_at' => 'datetime',
    ];
}
