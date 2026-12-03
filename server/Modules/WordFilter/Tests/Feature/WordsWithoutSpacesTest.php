<?php

declare(strict_types=1);

namespace Modules\WordFilter\Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\WordFilter\Support\BadWordsList;
use Modules\WordFilter\Support\BannedText;
use Tests\TestCase;

/**
 * Chinese and Japanese put no space between words, so a listed word written in their characters is found anywhere in a text; a word
 * of a spaced script is still found whole only ("ass" is not in "class").
 */
final class WordsWithoutSpacesTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        DB::table('sensitive_words')->delete();
        foreach ([['zh', '傻逼'], ['en', 'ass'], ['ko', '씨발']] as [$lang, $term]) {
            DB::table('sensitive_words')->insert(['lang' => $lang, 'term' => $term, 'word' => json_encode([$lang => $term], JSON_UNESCAPED_UNICODE), 'replacement' => '***', 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function test_a_chinese_word_is_found_inside_a_sentence_and_a_spaced_word_only_whole(): void
    {
        $banned = app(BannedText::class);

        $this->assertTrue($banned->in('你是傻逼啊'));
        $this->assertTrue($banned->in('傻逼'));
        $this->assertFalse($banned->in('你是好人啊'));
        $this->assertTrue($banned->in('what an ass'));
        $this->assertFalse($banned->in('a class of its own'), 'a word of a spaced script is matched whole');
        $this->assertTrue($banned->in('씨발'));
        $this->assertFalse($banned->in('씨발점'), 'Korean spaces its words: matched whole');
    }

    public function test_the_pattern_of_a_list_of_both_kinds(): void
    {
        $pattern = BadWordsList::pattern(['傻逼', 'ass']);

        $this->assertSame(1, preg_match($pattern, '他傻逼了'));
        $this->assertSame(0, preg_match($pattern, 'passport'));
        $this->assertNull(BadWordsList::pattern([]));
    }
}
