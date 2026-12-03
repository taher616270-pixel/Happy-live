<?php

declare(strict_types=1);

namespace Modules\Chat\Tests\Feature;

use App\Listeners\ResetLaravelAdminStateBeforeOctaneRequest;
use App\Models\Admin;
use App\Models\User;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use Modules\Chat\Entities\ChatMessage;
use Modules\Chat\Entities\ChatRoom;
use Modules\Chat\Tests\Support\OpensChatSwitches;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Every GET page of /admin and every GET route of /api that belongs to the chat family (chat, chat_groups, chat_channels, chat_stories,
 * customer_service) is asked for, as the account that uses it (the platform administrator for the panel, the owner of the rows for the app),
 * with the realtime keys filled and with them empty, and none may answer 500. Two panel pages had answered 500 on a real server for days
 * because no test asked for them with the realtime keys filled.
 *
 * A route that takes an id is asked with an id nobody has (a 404 is the right answer, a 500 is not) and with the ids of the rows this test
 * plants (a direct room with messages, a group, a channel, a story, a support conversation), so a page that loops over rows is walked too.
 * Only the members installed on the server under test have routes, so the sweep covers whichever of the five are on.
 */
class ChatFamilyGetRoutesNeverAnswer500Test extends TestCase
{
    use DatabaseTransactions;
    use OpensChatSwitches;
    use ProvisionsAdminRbac;

    private const FAMILY = ['Chat', 'ChatGroups', 'ChatChannels', 'ChatStories', 'CustomerService'];

    /** a GET that ends a session or changes a thing is not a page to walk */
    private const SKIP = '~(logout|log-out|terminate|delete|destroy|truncate|migrate|seed|reset|impersonat|login|backup|artisan|restart|kick|_ignition|/stream$)~i';

    /** @var list<int> ids the routes are asked with */
    private array $ids = [987654321];

    private ?User $owner = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
        config(['queue.default' => 'sync', 'chat.seq.driver' => 'db']);
        Queue::fake();
        $this->openChatSwitches('chat', 'chat_groups', 'chat_channels', 'chat_stories', 'customer_service');
        $this->plant();
    }

    private function installed(string $module): bool
    {
        foreach (Route::getRoutes()->getRoutes() as $route) {
            if ($this->moduleOf($route) === $module) {
                return true;
            }
        }

        return false;
    }

    private function moduleOf(LaravelRoute $route): ?string
    {
        $uses = $route->getAction('uses');
        $file = $uses instanceof \Closure ? (new \ReflectionFunction($uses))->getFileName() : null;
        $class = is_string($uses) ? ltrim(explode('@', $uses)[0], '\\') : '';
        foreach (self::FAMILY as $module) {
            if (str_starts_with($class, 'Modules\\' . $module . '\\')) {
                return $module;
            }
            if ($file !== null && str_contains(str_replace('\\', '/', $file), '/Modules/' . $module . '/')) {
                return $module;
            }
        }

        return null;
    }

    /** the rows the pages loop over: one of each kind of the members that are installed */
    private function plant(): void
    {
        [$a, $b] = User::factory()->count(2)->create()->all();
        $this->owner = $a;
        $this->ids[] = $a->id;
        $this->ids[] = $b->id;

        $room = ChatRoom::create(['user_id' => $a->id, 'user_id2' => $b->id, 'type' => 'friends']);
        $message = ChatMessage::create(['chat_room_id' => $room->id, 'user_id' => $b->id, 'message' => 'hello sweep', 'type' => 'message']);
        $room->update(['last_message_id' => $message->id, 'last_message_at' => $message->created_at]);
        array_push($this->ids, $room->id, $message->id);

        if ($this->installed('ChatGroups')) {
            $group = app(\Modules\ChatGroups\Services\GroupService::class)->createGroup($a, ['name' => 'Sweep group', 'privacy' => 'public']);
            app(\Modules\ChatGroups\Services\GroupService::class)->addMembers($a, $group, [$b->id]);
            $this->ids[] = $group->id;
        }
        if ($this->installed('ChatChannels')) {
            $channel = app(\Modules\ChatChannels\Services\ChannelService::class)->createChannel($a, ['name' => 'Sweep channel']);
            app(\Modules\ChatChannels\Services\ChannelService::class)->join($b, $channel);
            $this->ids[] = $channel->id;
        }
        if ($this->installed('ChatStories')) {
            $story = \Modules\ChatStories\Entities\Story::query()->create([
                'user_id' => $a->id, 'type' => 'text', 'text' => 'hello sweep', 'background' => 'primary',
                'privacy' => 'contacts', 'views_count' => 0, 'expires_at' => now()->addHours(5),
            ]);
            $this->ids[] = $story->id;
        }
        if ($this->installed('CustomerService')) {
            $chat = app(\Modules\CustomerService\Support\SupportDesk::class)->userSend($b, 'text', 'where are my coins', null, null, 'p-' . uniqid())[0];
            $this->ids[] = $chat->id;
        }
        $this->ids = array_values(array_unique($this->ids));
    }

    /** @return list<string> the paths to ask for: a route without a parameter once, a route with one for each id */
    private function paths(string $prefix): array
    {
        $paths = [];
        foreach (Route::getRoutes()->getRoutesByMethod()['GET'] ?? [] as $route) {
            $uri = $route->uri();
            if (($uri !== $prefix && ! str_starts_with($uri, $prefix . '/')) || $this->moduleOf($route) === null || preg_match(self::SKIP, $uri)) {
                continue;
            }
            foreach (str_contains($uri, '{') ? $this->ids : [0] as $id) {
                $paths['/' . preg_replace('~\{[^}]+\}~', (string) $id, $uri)] = true;
            }
        }
        $paths = array_keys($paths);
        sort($paths);

        return $paths;
    }

    private function administrator(): Admin
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'qa-sweep-' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'name' => 'QA-SWEEP-' . uniqid(), 'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);

        return Admin::query()->findOrFail($id);
    }

    private function keys(bool $filled): void
    {
        foreach (['pusher_app_id' => '12345', 'pusher_key' => 'SWEEP-KEY-9', 'pusher_secret' => 'secret-9', 'pusher_cluster' => 'eu'] as $row => $value) {
            \App\Helpers\Common::withGuardedKeyWrite(fn () => (new SettingsService())->set($row, $filled ? $value : ''));
            SettingsService::forgetSettingCaches($row);
        }
        config(['broadcasting.connections.pusher.app_id' => '', 'broadcasting.connections.pusher.key' => '', 'broadcasting.connections.pusher.secret' => '']);
    }

    /** a 503 "chat needs Pusher" is the designed answer of a server without keys; any other 5xx is a crash */
    private function crashed($response): bool
    {
        return $response->getStatusCode() >= 500 && ! ($response->getStatusCode() === 503 && str_contains((string) $response->getContent(), 'chat_needs_pusher'));
    }

    private function why($response): string
    {
        return $response->getStatusCode() . ' ' . substr((string) ($response->exception?->getMessage() ?: $response->getContent()), 0, 200);
    }

    /** @return array<string, array{bool}> */
    public static function keySets(): array
    {
        return ['realtime keys filled' => [true], 'realtime keys empty' => [false]];
    }

    /** @dataProvider keySets */
    public function test_no_panel_page_of_the_family_answers_500(bool $filled): void
    {
        $this->keys($filled);
        $paths = $this->paths('admin');
        $this->assertNotEmpty($paths, 'the family has panel pages');
        $admin = $this->administrator();
        $bad = [];
        foreach ($paths as $path) {
            ResetLaravelAdminStateBeforeOctaneRequest::reset($this->app);
            $this->app['auth']->forgetGuards();
            $this->actingAs($admin, 'admin');
            $response = $this->get($path);
            if ($this->crashed($response)) {
                $bad[] = $path . ' => ' . $this->why($response);
            }
        }

        $this->assertSame([], $bad, count($paths) . " panel pages asked:\n" . implode("\n", $bad));
    }

    /** @dataProvider keySets */
    public function test_no_app_route_of_the_family_answers_500(bool $filled): void
    {
        $this->keys($filled);
        $paths = $this->paths('api');
        $this->assertNotEmpty($paths, 'the family has app routes');
        Sanctum::actingAs($this->owner);
        $bad = [];
        foreach ($paths as $path) {
            $response = $this->getJson($path);
            if ($this->crashed($response)) {
                $bad[] = $path . ' => ' . $this->why($response);
            }
        }

        $this->assertSame([], $bad, count($paths) . " app routes asked:\n" . implode("\n", $bad));
    }
}
