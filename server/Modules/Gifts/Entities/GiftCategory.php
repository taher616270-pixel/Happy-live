<?php

namespace Modules\Gifts\Entities;

use Modules\Gifts\Observers\GiftCategoryObserver;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Modules\Gifts\Database\Factories\GiftCategoryFactory;

class GiftCategory extends Model
{
    use HasFactory;

    protected static function newFactory(): GiftCategoryFactory
    {
        return GiftCategoryFactory::new();
    }
    
    protected $guarded = [];
    
    protected $casts = [
        'title' => 'array',
    ];
    
    /**
     * The title as the admin wrote it in the panel: the default language's text first (whatever language the panel is read in), then the English one, then any.
     * The tabs, the lists and the pickers of the panel all name a category with this and never by its type.
     */
    public static function adminTitle(mixed $titles, string $fallback = ''): string
    {
        $titles = array_filter((array) $titles, fn ($text) => is_string($text) && trim($text) !== '');

        return (string) ($titles[\App\Support\I18n\DefaultLanguageText::code()] ?? $titles['en'] ?? (reset($titles) ?: $fallback));
    }

    // Disable caching for Octane compatibility
    public $timestamps = true;
    
    // Prevent Octane from caching this model
    protected static $unguarded = false;

    // Configure sortable for grid-sortable extension
    public $sortable = [
        'order_column_name' => 'sort',
        'sort_when_creating' => true,
    ];

    // Register the observer
    protected static function booted()
    {
        parent::booted();
        static::observe(GiftCategoryObserver::class);
    }
}
