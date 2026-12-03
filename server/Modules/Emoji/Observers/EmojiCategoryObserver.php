<?php

namespace Modules\Emoji\Observers;

use Modules\Emoji\Entities\EmojiCategory;
use Illuminate\Support\Facades\Cache;

class EmojiCategoryObserver
{
    /**
     * Handle the EmojiCategory "saved" event (fires on both create and update).
     */
    public function saved(EmojiCategory $emojiCategory): void
    {
        $this->clearCache();
    }

    /**
     * Handle the EmojiCategory "deleted" event.
     */
    public function deleted(EmojiCategory $emojiCategory): void
    {
        $this->clearCache();
    }

    /**
     * Invalidate the API emoji caches.
     */
    protected function clearCache(): void
    {
        try {
            \App\Support\TaggedCache::flush(['emojis']);
        } catch (\Exception $e) {
            \Log::warning('Failed to clear tagged cache in EmojiCategoryObserver: ' . $e->getMessage());
        }
    }
}
