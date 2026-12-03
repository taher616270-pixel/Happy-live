<?php

namespace Modules\Chat\Tests\Feature\Bans;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\AppliesPanelBans;
use Modules\Chat\Tests\Support\OpensChatSwitches;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class WriteBanCoversStartingAChatTest extends TestCase
{
    use OpensChatSwitches;
    use AppliesPanelBans;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openChatSwitches();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
        Cache::flush();
        Queue::fake();
    }

    public static function chatStarters(): array
    {
        return [
            'open a chat (ensure)' => ['/api/Chat-room/ensure'],
        ];
    }

    #[DataProvider('chatStarters')]
    public function test_the_route_carries_the_write_restriction(string $uri): void
    {
        $this->assertRouteCarriesRestriction('POST', $uri, 'write');
    }

    #[DataProvider('chatStarters')]
    public function test_a_user_under_a_write_ban_is_refused_with_377(string $uri): void
    {
        $user = $this->appUser();
        $this->applyPanelBan($user, ['duration' => 'permanent', 'restrictions' => ['write']]);

        $this->assertRefusedByRestriction($user, 'POST', $uri, ['user_id' => 1, 'id' => 1]);
    }

    public function test_a_user_under_another_restriction_is_not_refused_by_the_write_guard(): void
    {
        $user = $this->appUser();
        $this->applyPanelBan($user, ['duration' => 'permanent', 'restrictions' => ['reels']]);

        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
        \Laravel\Sanctum\Sanctum::actingAs($user);

        $this->assertNotSame(377, $this->postJson('/api/Chat-room/ensure', ['user_id' => 1])->getStatusCode());
    }
}
