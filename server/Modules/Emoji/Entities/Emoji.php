<?php

namespace Modules\Emoji\Entities;

use Illuminate\Database\Eloquent\Model;
use Modules\Emoji\Observers\EmojiObserver;

class Emoji extends Model
{

    protected $table = 'emojis';

    protected $guarded = [];

    protected static function booted(): void
    {
        static::observe(EmojiObserver::class);
    }
}
