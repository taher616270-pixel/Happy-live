<?php

namespace Database\Seeders;

use App\Models\I18n\TranslationValue;
use App\Support\I18n\ContentKeys;
use App\Support\I18n\TranslationRejected;
use App\Support\I18n\TranslationWriter;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The reasons a user can pick when deleting the account (delete_accounts) are read from the language files (an empty list gets the default ones, in the default language); this gives
 * each its key in the translation system and its Arabic text, so the panel and the app show them in the reader's language. Insert-if-missing:
 * a text an admin or the AI already wrote is never replaced. Runs after LanguageSeeder.
 */
class DeleteAccountReasonsSeeder extends Seeder
{
    /** the reasons, each as [default-language text, Arabic text], both read from resources/lang (the English text is the key) */
    private static function reasons(): array
    {
        return [
            [__('I no longer use the app', [], 'en'), __('I no longer use the app', [], 'ar')],
            [__('I am taking a break and will come back later', [], 'en'), __('I am taking a break and will come back later', [], 'ar')],
            [__('I have another account', [], 'en'), __('I have another account', [], 'ar')],
            [__('I receive too many notifications', [], 'en'), __('I receive too many notifications', [], 'ar')],
            [__('I had a bad experience with other users', [], 'en'), __('I had a bad experience with other users', [], 'ar')],
            [__('I am worried about my privacy', [], 'en'), __('I am worried about my privacy', [], 'ar')],
            [__('The app does not work well on my phone', [], 'en'), __('The app does not work well on my phone', [], 'ar')],
            [__('Another reason', [], 'en'), __('Another reason', [], 'ar')],
        ];
    }

    public function run(): void
    {
        if (! Schema::hasTable('delete_accounts') || ! Schema::hasTable('translation_keys') || ! Schema::hasTable('languages')) {
            return;
        }
        // plant the reasons only into an empty list: an install that curated its own must not get ours appended
        if (DB::table('delete_accounts')->count() === 0) {
            $now = now();
            DB::table('delete_accounts')->insert(array_map(
                fn (string $title) => ['title' => $title, 'image' => null, 'created_at' => $now, 'updated_at' => $now],
                array_column(self::reasons(), 0)
            ));
        }

        $arabic = array_column(self::reasons(), 1, 0);

        foreach (DB::table('delete_accounts')->orderBy('id')->get(['id', 'title']) as $row) {
            $title = trim((string) $row->title);
            if ($title === '') {
                continue;
            }
            $key = DB::transaction(fn () => ContentKeys::ensure('delete_accounts', $row->id, 'title', $title));
            if (! isset($arabic[$title]) || $arabic[$title] === $title) {
                continue;
            }
            try {
                TranslationWriter::save($key, 'ar', $arabic[$title], TranslationValue::ORIGIN_FILE, publish: false, keepExisting: true);
            } catch (TranslationRejected) {
                // Arabic is not an installed language here: the reader falls back to the default language
            }
        }
    }
}
