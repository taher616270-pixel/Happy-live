<?php

namespace Modules\Chat\Entities;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ChatReport extends Model
{
    public const REASONS = ['abuse', 'harassment', 'fraud', 'inappropriate_content', 'spam', 'other'];

    public const TARGET_TYPES = ['message', 'user'];

    public static function targetTypes(): array
    {
        return array_merge(self::TARGET_TYPES, \Modules\Chat\Support\RoomKinds::reportTargets());
    }

    protected $fillable = [
        'reporter_id',
        'target_type',
        'target_id',
        'reported_user_id',
        'chat_room_id',
        'reason',
        'details',
    ];

    protected $casts = [
        'reporter_id' => 'integer',
        'target_id' => 'integer',
        'reported_user_id' => 'integer',
        'chat_room_id' => 'integer',
    ];

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }

    public function reportedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_user_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(ChatReportMessage::class, 'chat_report_id')->orderBy('sent_at')->orderBy('id');
    }
}
