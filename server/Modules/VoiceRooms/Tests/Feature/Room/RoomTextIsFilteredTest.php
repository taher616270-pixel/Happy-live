<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Tests\Feature\Room;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\WordFilter\Entities\SensitiveWord;
use Modules\WordFilter\Http\Middleware\RejectBannedWords;
use Modules\WordFilter\Support\TextFields;
use Tests\TestCase;

/**
 * Owner decision 11-21: the room is filtered, the chat is not. The room's name and announcement (create, edit) and a private comment tell the word
 * filter where a person types (slot `text.fields`); with the filter installed a listed word there is refused 422 `word_filter.banned_word`, and
 * without it the same text goes through, because the room only declares the fields and never calls the filter.
 */
#[\PHPUnit\Framework\Attributes\Group('needs:WordFilter')]
final class RoomTextIsFilteredTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        TextFields::flush();
        // The filter reads the rows by language and term (WordFilter 1.1.0), not the old `word` json.
        SensitiveWord::addTerms('en', ['roombadword']);
        SensitiveWord::addTerms('ar', ['كلمةسيئة']);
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
        return $this->postJson($uri, $body, ['X-localization' => 'en', 'Accept' => 'application/json']);
    }

    /** @return array<string, array{0: string, 1: string}> uri, the field the person types in */
    public static function typedPlaces(): array
    {
        return [
            'the name at creation' => ['api/rooms/create', 'room_name'],
            'the announcement at creation' => ['api/rooms/create', 'room_description'],
            'the name at edit' => ['api/rooms/5/edit', 'room_name'],
            'the announcement at edit' => ['api/rooms/5/edit', 'room_description'],
            'a private comment' => ['api/rooms/5/send-private-comment', 'message'],
        ];
    }

    /** @dataProvider typedPlaces */
    public function test_a_listed_word_in_what_a_person_types_for_a_room_is_refused_422(string $uri, string $field): void
    {
        $r = $this->send($uri, [$field => 'my RoomBadWord here']);

        $r->assertStatus(422);
        $this->assertSame('word_filter.banned_word', $r->json('code'));
        $this->assertArrayHasKey($field, (array) $r->json('fields'));
    }

    /** @dataProvider typedPlaces */
    public function test_without_the_word_filter_the_same_text_is_not_refused(string $uri, string $field): void
    {
        // the filter is a feature of its own: when it is not installed its gate is not in the api group and nothing here refuses
        $this->withoutMiddleware(RejectBannedWords::class);

        $r = $this->send($uri, [$field => 'my RoomBadWord here']);

        $this->assertNotSame('word_filter.banned_word', $r->json('code'));
    }

    public function test_a_clean_name_is_not_refused_by_the_filter(): void
    {
        $r = $this->send('api/rooms/5/edit', ['room_name' => 'a quiet room']);

        $this->assertNotSame('word_filter.banned_word', $r->json('code'));
    }

    public function test_the_room_declares_its_three_places_and_not_the_chat_line(): void
    {
        $entry = \App\Admin\Support\PanelSlots::get('text.fields', 'voice_rooms');

        $this->assertNotNull($entry, 'the room registers text.fields');
        $this->assertSame([
            'POST api/rooms/create' => ['room_name', 'room_description'],
            'POST api/rooms/*/edit' => ['room_name', 'room_description'],
            'POST api/rooms/*/send-private-comment' => ['message'],
        ], $entry['routes']);
    }
}
