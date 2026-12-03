<?php

namespace Modules\Gifts\Observers;

use Modules\Gifts\Entities\Gift;
use Illuminate\Support\Facades\Cache;
use App\Support\FeatureCalls;

class GiftObserver
{
    /**
     * Blocks the delete itself, at the one place every delete path passes
     * through (routes, tinker, artisan, jobs) - not one hook per admin form.
     * A rewards feature has five separate delete routes for gifts/wares
     * (ware-management, wares-vips, special-wares, ware-gifts,
     * gift-achievment) besides the main gifts/wares screens; a hook on any
     * one form left the other four free to repeat #101 (a client, 27 failed
     * reveals, 2026-08-30 -> 09-14).
     */
    public function deleting(Gift $gift): void
    {
        // whoever holds the gift as a prize (a reward) answers; with nobody holding prizes there is nothing to block
        $message = FeatureCalls::call('prizes.delete_blocker', null, 'gift', [$gift->id]);
        if ($message) {
            throw new \Exception($message);
        }
    }

    /**
     * Handle the Gift "saved" event (fires on both create and update).
     *
     * Centralizes API gift-catalog invalidation so every model write
     * (admin form, services, single-model updates) busts the cache.
     */
    public function saved(Gift $gift): void
    {
        try {
            \App\Support\TaggedCache::flush(['gifts']);
            // Also bust the per-gift price/availability cache used in the send-gift charge path (GiftLogService).
            Cache::forget("gift_{$gift->id}");
        } catch (\Exception $e) {
            \Log::warning('Failed to flush gifts cache in GiftObserver@saved: ' . $e->getMessage());
        }
    }

    /**
     * Handle the Gift "created" event.
     */
    public function created(Gift $gift): void
    {
        if ($gift->enable) {
            settings()->set('gifts_update_at', time());
        }
    }

    /**
     * What a phone shows of a gift: its name, its price, its pictures, where it is listed and in what order, who may buy it. The app keeps the catalogue
     * in an HTTP cache of its own (30 minutes) and drops it only when app-check says the gifts changed (cache_update.gifts, compared with this stamp), so a
     * change of any of these has to move the stamp: a price edited in the panel was shown by the panel and as 0 by the phones, because only the
     * on/off switch and the animation moved it.
     */
    public const CATALOGUE_FIELDS = ['name', 'e_name', 'price', 'img', 'show_img', 'show_img2', 'sort', 'gift_category_id', 'vip_level', 'image_type', 'music_gift', 'enable'];

    /**
     * Handle the Gift "updated" event.
     */
    public function updated(Gift $gift): void
    {
        if ($gift->wasChanged(self::CATALOGUE_FIELDS)) {
            settings()->set('gifts_update_at', time());
        }
    }

    /**
     * Handle the Gift "deleted" event.
     */
    public function deleted(Gift $gift): void
    {
        if ($gift->enable) {
            settings()->set('gifts_update_at', time());
        }

        try {
            \App\Support\TaggedCache::flush(['gifts']);
            // Also bust the per-gift price/availability cache used in the send-gift charge path (GiftLogService).
            Cache::forget("gift_{$gift->id}");
        } catch (\Exception $e) {
            \Log::warning('Failed to flush gifts cache in GiftObserver@deleted: ' . $e->getMessage());
        }
    }
}
