<?php

declare(strict_types=1);

namespace Modules\Live\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/**
 * One live broadcast. Its id is the one the engine knows it by (the id its room had before the broadcast left the rooms).
 *
 * @property int $id
 * @property int $owner_id
 * @property string $title
 * @property int $status 1 open .. 4
 * @property bool $is_live
 * @property bool $is_broadcasting the host is publishing video now
 * @property int $live_viewers_total unique viewers of the running broadcast
 */
class LiveStream extends Model
{
    protected $table = 'f_live__streams';

    protected $guarded = [];

    protected $casts = [
        'is_live' => 'boolean',
        'is_broadcasting' => 'boolean',
        'pin' => 'boolean',
        'is_comment_closed' => 'boolean',
        'chat_tabs_enabled' => 'boolean',
        'status' => 'integer',
        'live_viewers_total' => 'integer',
        'session' => 'integer',
        'diamonds' => 'integer',
    ];

    /** the viewers of a stream go with it: `live_session_viewers` has no foreign key, so no row of it may outlive its stream */
    protected static function booted(): void
    {
        static::deleted(fn (self $stream) => DB::table('live_session_viewers')->where('room_id', $stream->id)->delete());
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }
}
