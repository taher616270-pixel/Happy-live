<?php

namespace App\Models\I18n;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** I18N-1: the text of one key in one non-default language. */
class TranslationValue extends Model
{
    public const ORIGIN_FILE = 1;

    public const ORIGIN_MANUAL = 2;

    public const ORIGIN_IMPORT = 4;

    protected $table = 'translation_values';

    protected $fillable = [
        'key_id', 'language_code', 'text', 'origin', 'reviewed', 'quarantined', 'source_hash', 'run_id', 'updated_by',
    ];

    protected $casts = [
        'origin' => 'integer',
        'reviewed' => 'boolean',
        'quarantined' => 'boolean',
        'key_id' => 'integer',
        'run_id' => 'integer',
    ];

    public function key(): BelongsTo
    {
        return $this->belongsTo(TranslationKey::class, 'key_id');
    }
}
