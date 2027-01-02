<?php

declare(strict_types=1);

namespace Modules\Family\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Modules\WordFilter\Entities\SensitiveWord;
use Modules\WordFilter\Http\Middleware\RejectBannedWords;
use Modules\WordFilter\Support\TextFields;
use Tests\TestCase;

/**
 * No forbidden word in the families. A direct API request (no app in front) that carries a listed word in the name, the
 * introduction or the notice of a new or edited family is refused 422 `word_filter.banned_word` by the word filter's gate, because the
 * families declare those fields in the `text.fields` slot. Without the filter the same text goes through: the families only declare.
 */
final class FamilyTextIsFilteredTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        TextFields::flush();
        SensitiveWord::addTerms('en', ['famlybadword']);
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
        Sanctum::actingAs(User::factory()->create());
    }

    protected function tearDown(): void
    {
        TextFields::flush();
        parent::tearDown();
    }

    private function send(string $uri, array $body)
    {
        return $this->json('POST', $uri, $body, ['X-localization' => 'en', 'Accept' => 'application/json']);
    }

    /** @return array<string, array{0: string, 1: string}> uri, the field the person types in */
    public static function typedPlaces(): array
    {
        $places = [];
        foreach (['name', 'introduce', 'notice'] as $field) {
            $places["{$field} of a new family"] = ['api/families/create', $field];
            $places["{$field} of an edited family"] = ['api/families/edit/5', $field];
        }

        return $places;
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('typedPlaces')]
    #[\PHPUnit\Framework\Attributes\Group('needs:WordFilter')]
    public function test_a_listed_word_in_what_a_person_types_on_a_family_is_refused_422(string $uri, string $field): void
    {
        $r = $this->send($uri, [$field => 'my FamlyBadWord here']);

        $r->assertStatus(422);
        $this->assertSame('word_filter.banned_word', $r->json('code'));
        $this->assertArrayHasKey($field, (array) $r->json('fields'));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('typedPlaces')]
    #[\PHPUnit\Framework\Attributes\Group('needs:WordFilter')]
    public function test_a_clean_text_is_not_refused_by_the_filter(string $uri, string $field): void
    {
        $r = $this->send($uri, [$field => 'a nice family']);

        $this->assertNotSame('word_filter.banned_word', $r->json('code'));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('typedPlaces')]
    #[\PHPUnit\Framework\Attributes\Group('needs:WordFilter')]
    public function test_without_the_word_filter_the_same_text_is_not_refused(string $uri, string $field): void
    {
        $this->withoutMiddleware(RejectBannedWords::class);

        $r = $this->send($uri, [$field => 'my FamlyBadWord here']);

        $this->assertNotSame('word_filter.banned_word', $r->json('code'));
    }
}
