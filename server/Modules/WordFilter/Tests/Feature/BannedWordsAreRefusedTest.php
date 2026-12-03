<?php

declare(strict_types=1);

namespace Modules\WordFilter\Tests\Feature;

use Modules\WordFilter\Support\TextFields;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * The word filter's gate: a declared text field (slot text_fields) holding a listed whole word of the request language is refused
 * 422 `word_filter.banned_word` with a translated message; an undeclared field, a longer word, another language and a route nobody declared pass.
 */
final class BannedWordsAreRefusedTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        TextFields::flush();
        Route::middleware('api')->post('api/_wf_probe', fn () => response()->json(['saved' => true]));
        Route::middleware('api')->post('api/_wf_other', fn () => response()->json(['saved' => true]));
        TextFields::register('probe', ['api/_wf_probe' => ['content', 'items.*.text']]);
        foreach (['en' => 'maherbad', 'ar' => 'كلمةسيئة'] as $lang => $word) {
            DB::table('sensitive_words')->insert([
                'lang' => $lang, 'term' => $word, 'word' => json_encode([$lang => $word], JSON_UNESCAPED_UNICODE),
                'replacement' => '***', 'severity' => 'medium', 'action' => 'filter', 'is_active' => 1,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    protected function tearDown(): void
    {
        TextFields::flush();
        parent::tearDown();
    }

    private function send(string $uri, array $body, string $lang = 'en')
    {
        return $this->postJson($uri, $body, ['X-localization' => $lang, 'Accept' => 'application/json']);
    }

    public function test_a_declared_field_with_a_listed_word_is_refused_422_in_the_users_language(): void
    {
        $r = $this->send('api/_wf_probe', ['content' => 'hello MaherBad there']);
        $r->assertStatus(422);
        $this->assertSame('word_filter.banned_word', $r->json('code'));
        $this->assertNotSame('word_filter::errors.banned_word', $r->json('message'), 'the message is translated, not the key');
        $this->assertArrayHasKey('content', (array) $r->json('fields'));

        $ar = $this->send('api/_wf_probe', ['content' => 'قال كلمةسيئة وسكت'], 'ar');
        $ar->assertStatus(422);
        $this->assertNotSame($r->json('message'), $ar->json('message'), 'Arabic user gets the Arabic text');
    }

}
