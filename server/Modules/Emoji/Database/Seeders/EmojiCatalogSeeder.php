<?php

namespace Modules\Emoji\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * What a fresh install of the emojis starts with (owner 11-10: "put one or two, leave the rest empty, the admin adds what he wants"): one default
 * category and two example emojis, with pictures that ship inside the feature (Database/Seeders/assets) and are copied to the public disk under
 * files/emojis/default/. Idempotent: a row that is there (by its picture path) is not touched, a picture that is there is not written again.
 *
 * The old catalogue (data/cats.json, data/emojis.json: 631 emojis whose pictures were never in any repository) is no longer seeded; it stays only
 * so the upgrade task ClearTheUntouchedSeedEmojis knows exactly which rows an older install got from it.
 */
class EmojiCatalogSeeder extends Seeder
{
    /** @var array<string, array{name: string, name_en: string, sort: int}> picture file => the row */
    public const EXAMPLES = [
        'emoji_smile.png' => ['name' => 'Smile', 'name_en' => 'Smile', 'sort' => 1],
        'emoji_laugh.png' => ['name' => 'Laugh', 'name_en' => 'Laugh', 'sort' => 2],
    ];

    public function run(): void
    {
        $now = now();
        $category = DB::table('emoji_categories')->where('type', 'default')->value('id');
        if ($category === null) {
            $category = DB::table('emoji_categories')->insertGetId([
                'title' => json_encode(['en' => 'default', 'ar' => 'افتراضي'], JSON_UNESCAPED_UNICODE),
                'type' => 'default',
                'sort' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        foreach (self::EXAMPLES as $file => $row) {
            $path = 'files/emojis/default/' . $file;
            if (! Storage::disk('public')->exists($path)) {
                Storage::disk('public')->put($path, (string) file_get_contents(__DIR__ . '/assets/' . $file));
            }
            if (DB::table('emojis')->where('emoji', $path)->doesntExist()) {
                DB::table('emojis')->insert([
                    'pid' => 0,
                    'name' => $row['name'],
                    'name_en' => $row['name_en'],
                    'emoji' => $path,
                    't_length' => 1,
                    'enable' => 1,
                    'sort' => $row['sort'],
                    'image_type' => 'png',
                    'emoji_category_id' => $category,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }
}
