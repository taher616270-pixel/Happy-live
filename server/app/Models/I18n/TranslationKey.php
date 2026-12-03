<?php

namespace App\Models\I18n;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** I18N-1: one translatable text (a UI string, or one field of one admin-written row). */
class TranslationKey extends Model
{
    public const KIND_UI = 1;

    public const KIND_CONTENT = 2;

    public const SOURCE_JSON = 1;

    public const SOURCE_PHP_GROUP = 2;

    public const SOURCE_APP_ASSET = 3;

    public const SOURCE_CONTENT = 4;

    public const STATUS_ACTIVE = 1;

    public const STATUS_ORPHAN = 2;

    protected $table = 'translation_keys';

    protected $fillable = [
        'kind', 'source', 'namespace', 'group_name', 'key_text', 'key_hash', 'scope_app', 'scope_panel',
        'ref_table', 'ref_id', 'ref_field', 'source_text', 'source_hash', 'feature_slug', 'status',
        'sensitive', 'is_html', 'context', 'in_bundle', 'unclassified',
    ];

    protected $casts = [
        'kind' => 'integer',
        'source' => 'integer',
        'scope_app' => 'integer',
        'scope_panel' => 'integer',
        'status' => 'integer',
        'sensitive' => 'boolean',
        'is_html' => 'boolean',
        'ref_id' => 'integer',
    ];

    public function values(): HasMany
    {
        return $this->hasMany(TranslationValue::class, 'key_id');
    }
}
