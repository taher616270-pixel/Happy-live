<?php

namespace Modules\Gifts\Observers;

use Modules\Gifts\Entities\GiftCategory;
use Illuminate\Support\Facades\Cache;

class GiftCategoryObserver
{
    /**
     * Handle the GiftCategory "updating" event.
     */
    public function updating(GiftCategory $giftCategory): void
    {
        // Clear any cache related to gift categories
        $this->clearCache();
    }

    /**
     * Handle the GiftCategory "updated" event.
     */
    public function updated(GiftCategory $giftCategory): void
    {
        // Clear cache after update
        $this->clearCache();
    }

    /**
     * Handle the GiftCategory "creating" event.
     */
    public function creating(GiftCategory $giftCategory): void
    {
        // Ensure sort has a default value
        if (is_null($giftCategory->sort)) {
            $giftCategory->sort = GiftCategory::max('sort') + 1;
        }
    }

    /**
     * Handle the GiftCategory "created" event.
     */
    public function created(GiftCategory $giftCategory): void
    {
        $this->clearCache();
    }

    /**
     * Handle the GiftCategory "deleted" event.
     */
    public function deleted(GiftCategory $giftCategory): void
    {
        $this->clearCache();
    }
    
    /**
     * Clear all related caches
     */
    protected function clearCache(): void
    {
        try {
            \App\Support\TaggedCache::flush(['gift_categories', 'admin_data']);
            // A category change affects the API gift catalog (by-category lists) too.
            \App\Support\TaggedCache::flush(['gifts']);
        } catch (\Exception $e) {
            \Log::warning('Failed to clear tagged cache in GiftCategoryObserver: ' . $e->getMessage());
        }

        Cache::forget('gift_categories:api');

        if (function_exists('opcache_reset')) {
            opcache_reset();
        }
    }
}
