<?php

namespace Modules\Family\Entities;

use Illuminate\Database\Eloquent\Model;

class FamilyLevel extends Model
{
    use \App\Models\Concerns\TranslatableContent;

    /** the name is one box in the default language; the other languages come from the translation screen */
    protected function translatableFields(): array
    {
        return ['name' => ['max_length' => 191]];
    }

    protected $table = 'family_levels';

    protected $fillable = [
        'name',
        'img',
        'bg_img',
        'exp',
        'members',
        'admins',
    ];

    protected static function booted(): void
    {
        // Clear cache when levels are created, updated, or deleted
        static::saved(fn() => \Cache::forget('family_levels_all'));
        static::deleted(fn() => \Cache::forget('family_levels_all'));
    }
}
