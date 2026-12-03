<?php

declare(strict_types=1);

namespace Modules\Live\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One guest seat of one stream. user_id NULL = empty; status is the app's own code for the seat (open, locked, muted...).
 *
 * @property int $stream_id
 * @property int $position
 * @property int|null $user_id
 * @property string $status
 */
class LiveStreamSeat extends Model
{
    protected $table = 'f_live__stream_seats';

    protected $guarded = [];

    protected $casts = [
        'position' => 'integer',
        'stream_id' => 'integer',
    ];
}
