<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Tests\Feature\SpecialMessage;

use App\Models\User;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Modules\VoiceRooms\Jobs\AllOpeningRoomsZegoRequest;
use Modules\WordFilter\Entities\SensitiveWord;
use Modules\WordFilter\Support\TextFields;
use Tests\TestCase;

/**
 * The special message is shown to every open room, so the word filter must see it: the module declares its `message` field in the
 * `text.fields` slot. A listed word is refused 422 before anything is charged or broadcast.
 */
#[\PHPUnit\Framework\Attributes\Group('needs:WordFilter')]
final class SpecialMessageIsFilteredTest extends TestCase
{
    use \Tests\Concerns\AppliesPanelBans;
    use \Modules\VoiceRooms\Tests\Concerns\BuildsRoomsAndStreams;

    /** @var list<int> */
    private array $users = [];
    /** @var list<int> */
    private array $rooms = [];

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('app_features')->where('slug', 'special_message')->delete();
        Cache::flush();
        TextFields::flush();
        SensitiveWord::addTerms('en', ['specialbadword']);
        $this->withoutMiddleware([\App\Http\Middleware\CheckLatestToken::class, \App\Http\Middleware\UpdateLastSeen::class]);
    }

    protected function tearDown(): void
    {
        TextFields::flush();
        DB::table('user_coin_logs')->whereIn('user_id', $this->users)->delete();
        DB::table('rooms')->whereIn('id', $this->rooms)->delete();
        DB::table('users')->whereIn('id', $this->users)->delete();
        Cache::flush();
        parent::tearDown();
    }

    private function user(array $a = []): User
    {
        $u = $this->appUser($a + ['notification_id' => null]);
        $this->users[] = $u->id;

        return $u;
    }

    private function send(User $sender, int $room, string $message)
    {
        Sanctum::actingAs($sender);

        return $this->postJson('/api/special-message', ['room_id' => $room, 'message' => $message], ['X-localization' => 'en']);
    }

    public function test_a_listed_word_is_refused_422_with_no_charge_and_no_broadcast(): void
    {
        Queue::fake();
        $this->rooms[] = $room = $this->roomOwnedBy($this->user());
        $s = $this->user(['coin_balance' => 500]);

        $r = $this->send($s, $room, 'hello SpecialBadWord all');

        $r->assertStatus(422);
        $this->assertSame('word_filter.banned_word', $r->json('code'));
        $this->assertArrayHasKey('message', (array) $r->json('fields'));
        $this->assertSame(500, (int) DB::table('users')->where('id', $s->id)->value('coin_balance'));
        $this->assertSame(0, DB::table('user_coin_logs')->where('user_id', $s->id)->count());
        Queue::assertNotPushed(AllOpeningRoomsZegoRequest::class);
    }

    public function test_a_clean_message_still_goes_out(): void
    {
        Queue::fake();
        $this->rooms[] = $room = $this->roomOwnedBy($this->user());
        $s = $this->user(['coin_balance' => 500]);

        $this->send($s, $room, 'a kind hello')->assertOk();

        Queue::assertPushed(AllOpeningRoomsZegoRequest::class, 1);
    }

    public function test_the_module_declares_its_message_field(): void
    {
        $entry = \App\Admin\Support\PanelSlots::get('text.fields', 'voice_rooms_special_message');

        $this->assertNotNull($entry);
        $this->assertSame(['POST api/special-message' => ['message']], $entry['routes']);
    }
}
