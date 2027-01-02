<?php

namespace Modules\Family\Entities;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FamilyReport extends Model
{
    public const REASONS = ['abuse', 'inappropriate_content', 'fraud', 'spam', 'other'];

    protected $table = 'f_families__reports';

    protected $fillable = ['reporter_id', 'family_id', 'reason', 'details'];

    protected $casts = ['reporter_id' => 'integer', 'family_id' => 'integer'];

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }

    public function family(): BelongsTo
    {
        return $this->belongsTo(Family::class, 'family_id');
    }
}
