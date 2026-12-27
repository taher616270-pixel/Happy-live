<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Gifts the owner sent as files, planted once into the catalog.
 *
 * Panel uploads land on the container's ephemeral disk and vanish on the
 * next deploy (the dragon gift's icon and animation were lost that way),
 * so the owner's gift files ship inside the server image under
 * public/images/gifts/ and this plants the catalog row pointing at them.
 * Insert-if-missing only, keyed by e_name: a price, name or enable flag
 * the owner later changes in the panel is never overwritten. Runs in the
 * base, no signed module is edited.
 */
final class OwnerGiftCatalog
{
    /** @var array<int,array{name:string,e_name:string,category_ar:string,category_en:string,file:string}> */
    private const GIFTS = [
        [
            'name' => 'مركبة المدينة النيون',
            'e_name' => 'Neon City Ride',
            'category_ar' => 'السيارات',
            'category_en' => 'Cars',
            'file' => 'neon-city-ride',
        ],
    ];

    public static function plant(): void
    {
        try {
            if (! Schema::hasTable('gifts') || ! Schema::hasTable('gift_categories')) {
                return;
            }
            foreach (self::GIFTS as $gift) {
                $existing = DB::table('gifts')->where('e_name', $gift['e_name'])->first();
                if ($existing !== null) {
                    // The owner's clip packs colour + alpha mask side by
                    // side; planted as plain mp4 it drew both shapes.
                    // Correct our own planting to alpha (panel price/name
                    // edits stay untouched).
                    if (($existing->image_type ?? null) === 'mp4') {
                        DB::table('gifts')->where('id', $existing->id)
                            ->update(['image_type' => 'alpha']);
                        try {
                            Cache::tags(['gifts'])->flush();
                        } catch (\Throwable) {
                        }
                    }
                    continue;
                }
                $categoryId = self::categoryId($gift['category_ar'], $gift['category_en']);
                // No price was named for this gift: the catalog's existing
                // animated gift (the dragon) is the reference price.
                $price = (int) (DB::table('gifts')->where('name', 'التنين')->value('price') ?: 19999);
                $base = self::baseUrl();
                DB::table('gifts')->insert([
                    'name' => $gift['name'],
                    'e_name' => $gift['e_name'],
                    'type' => 1,
                    'vip_level' => 0,
                    'price' => $price,
                    'img' => $base . '/images/gifts/' . $gift['file'] . '.png',
                    'show_img' => $base . '/images/gifts/' . $gift['file'] . '.mp4',
                    'image_type' => 'alpha',
                    'gift_category_id' => $categoryId,
                    'enable' => 1,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                try {
                    Cache::tags(['gifts'])->flush();
                } catch (\Throwable) {
                }
            }
        } catch (\Throwable) {
            // a catalog table that is not ready yet must not break boot;
            // the next request plants it once the table answers
        }
    }

    private static function categoryId(string $arabic, string $english): int
    {
        $existing = DB::table('gift_categories')
            ->where('title', 'like', '%' . $arabic . '%')
            ->value('id');
        if ($existing !== null) {
            return (int) $existing;
        }

        return (int) DB::table('gift_categories')->insertGetId([
            'title' => json_encode(['ar' => $arabic, 'en' => $english], JSON_UNESCAPED_UNICODE),
            'type' => 'normal',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private static function baseUrl(): string
    {
        $url = rtrim((string) config('app.url'), '/');
        if ($url === '' || str_contains($url, 'localhost') || str_contains($url, '127.0.0.1')) {
            $url = 'https://happy-live.ethiodeploy.app';
        }

        return $url;
    }
}
