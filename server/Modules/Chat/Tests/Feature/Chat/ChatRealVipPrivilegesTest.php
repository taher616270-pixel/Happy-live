<?php

declare(strict_types=1);

namespace Modules\Chat\Tests\Feature\Chat;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Modules\Chat\Entities\ChatMessage;
use Modules\Chat\Support\ChatPrivacy;
use Modules\Vip\Support\Privileges\PrivilegeKinds;
use Tests\TestCase;

final class ChatRealVipPrivilegesTest extends TestCase
{
    use DatabaseTransactions;
    use \Modules\Chat\Tests\Support\OpensChatSwitches;
    use \Modules\Vip\Tests\Support\GrantsBehaviourByVip;

    protected function setUp(): void
    {
        parent::setUp();
        if (! \App\Support\FeatureSwitchModules::featureInstalled('vip') || ! \App\Support\FeatureSwitchModules::featureInstalled('mall')) {
            $this->markTestSkipped('needs the mall and the vip installed beside the chat');
        }
        $this->openChatSwitches('chat');
        $this->withoutMiddleware([\App\Http\Middleware\CheckLatestToken::class, \App\Http\Middleware\GeneralBanMiddleware::class, \App\Http\Middleware\UpdateLastSeen::class]);
        Cache::flush();
    }

    public function test_registered(): void
    {
        $this->assertTrue(PrivilegeKinds::has(29), 'kind 29 registered');
        $this->assertTrue(PrivilegeKinds::has(20), 'kind 20 registered');
    }

    public function test_real_vip_hides_read_and_online(): void
    {
        [$a, $b, $c] = User::factory()->count(3)->create(['is_logout' => 0, 'status' => 1])->all();
        $this->grantBehaviourByVip($a->id, [29, 20]);
        $this->assertTrue(ChatPrivacy::hidesRead($a), 'hidesRead');
        $this->assertTrue(ChatPrivacy::hidesLastSeen($a), 'hidesLastSeen');
        $this->assertFalse(ChatPrivacy::hidesRead($b));

        Sanctum::actingAs($b);
        $this->postJson('api/Chat-Message', ['user_id' => $a->id, 'message' => 'hi'])->assertOk();
        $m = ChatMessage::where('user_id', $b->id)->latest('id')->first();
        Sanctum::actingAs($a);
        $this->postJson('api/Chat-room/' . $m->chat_room_id . '/read', ['last_read_seq' => (int) $m->server_seq])->assertOk();
        $this->assertSame(1, (int) $m->fresh()->read_hidden);
        Sanctum::actingAs($b);
        $rows = $this->getJson('api/v1/rooms/' . $m->chat_room_id . '/messages?since_seq=0')->assertOk()->json();
        $found = collect($rows['data']['messages'] ?? $rows['messages'] ?? $rows['data'] ?? [])->firstWhere('id', $m->id);
        $this->assertSame('received', $found['status'] ?? null);
        $this->assertSame(['online' => 0, 'last_seen_at' => null], \App\helper\UserDataHelper::presence($a));
    }
}
