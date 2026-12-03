<?php

declare(strict_types=1);

namespace Modules\WordFilter\Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\WordFilter\Database\Seeders\SensitiveWordsSeeder;
use Modules\WordFilter\Entities\SensitiveWord;
use Modules\WordFilter\Support\BannedText;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * The starter lists: a file per language, each a list of words (no repeat, nothing empty, nothing a row can not hold), seeded into an
 * empty table as one row per (language, word), and never into a table that holds a word (an admin's deletion does not come back).
 */
final class StarterListsTest extends TestCase
{
    use DatabaseTransactions;

    private const LANGUAGES = ['ar', 'bn', 'de', 'en', 'es', 'fa', 'fr', 'hi', 'id', 'ko', 'pt', 'ru', 'tr', 'ur', 'zh'];

    public function test_every_language_has_a_clean_list(): void
    {
        $files = glob(base_path('Modules/WordFilter/Database/Seeders/data/*.php')) ?: [];
        $this->assertSame(self::LANGUAGES, array_map(fn ($f) => basename($f, '.php'), $files));

        foreach ($files as $file) {
            $words = require $file;
            $lang = basename($file, '.php');
            $this->assertIsArray($words, $lang);
            $this->assertNotEmpty($words, $lang);
            foreach ($words as $word) {
                $this->assertIsString($word, $lang);
                $this->assertSame(trim($word), $word, "{$lang}: '{$word}' has spaces around it");
                $this->assertNotSame('', $word, $lang);
                $this->assertLessThanOrEqual(SensitiveWord::MAX_LENGTH, mb_strlen($word), $lang);
            }
            $lower = array_map('mb_strtolower', $words);
            $this->assertSame(count($lower), count(array_unique($lower)), "{$lang}: a word is listed twice");
        }
    }

    public function test_an_empty_table_gets_every_list_and_a_table_with_a_word_gets_nothing(): void
    {
        DB::table('sensitive_words')->delete();

        (new SensitiveWordsSeeder())->run();

        $this->assertSame(self::LANGUAGES, SensitiveWord::query()->distinct()->orderBy('lang')->pluck('lang')->all());
        $this->assertSame(count(require base_path('Modules/WordFilter/Database/Seeders/data/hi.php')), SensitiveWord::query()->where('lang', 'hi')->count());

        SensitiveWord::query()->where('lang', 'hi')->delete();
        (new SensitiveWordsSeeder())->run();

        $this->assertSame(0, SensitiveWord::query()->where('lang', 'hi')->count(), 'what the admin deleted stays deleted');
    }

    public function test_a_word_of_everyday_use_passes_and_the_insult_made_of_it_does_not(): void
    {
        DB::table('sensitive_words')->delete();
        Cache::flush();
        (new SensitiveWordsSeeder())->run();
        $banned = app(BannedText::class);

        foreach (['عندي كلب', 'حيوان أليف', 'هو غبي شوية في الرياضيات', 'خول المدير زامل بالصلاحيات', 'ضرب عشرة في عشرة', 'I have a dog', 'the tit sang', 'summa cum laude', 'sex education news', 'الله يلعن الشيطان', 'المكان وسخ اوي', 'يا حمار كسبت تاني', 'هههه انت غبي يا صاحبي'] as $everyday) {
            $this->assertFalse($banned->in($everyday), "'{$everyday}' is everyday words");
        }
        foreach (['ابن كلب', 'يا حيوان', 'ابن الوسخة', 'حقير', 'نذل', 'ابن المرة', 'كلكم ولاد', 'يا وسخ', 'يلعن ابوك', 'يا كلب', 'يا خنزير'] as $insult) {
            $this->assertTrue($banned->in($insult), "'{$insult}' is an insult");
        }
    }
}
