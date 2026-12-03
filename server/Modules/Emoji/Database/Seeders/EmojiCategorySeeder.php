<?php

namespace Modules\Emoji\Database\Seeders;

use Modules\Emoji\Entities\Emoji;
use Modules\Emoji\Entities\EmojiCategory;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class EmojiCategorySeeder extends Seeder
{
    public function run(): void
    {
        $emojiCategory = EmojiCategory::where('type', 'default')->first();
        if (!$emojiCategory) {
            $emojiCategory = EmojiCategory::create([
                'title' => [
                    'en' => 'default',
                    'ar' => 'افتراضي',
                ],
                'type' => 'default',
            ]);
        }


        Emoji::whereNull('emoji_category_id')
            ->update(['emoji_category_id' => $emojiCategory->id]);
    }
}
