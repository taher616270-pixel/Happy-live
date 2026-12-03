<?php

namespace Modules\Chat\Tests\Feature;

use App\Admin\Support\PanelSlots;
use App\Models\Admin;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Chat\Entities\ChatRoom;
use Modules\Chat\Support\ChatStatistics;
use Modules\Chat\Tests\Support\OpensChatSwitches;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

final class ChatStatisticsTest extends TestCase
{
    use OpensChatSwitches;
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openChatSwitches();
        Cache::flush();
        DB::table('chat_reports')->delete();
        DB::table('chat_messages')->delete();
    }

    private function adminWith(array $permissions): Admin
    {
        $tag = 'qa-stats-' . uniqid();
        $adminId = DB::table('admin_users')->insertGetId([
            'email' => $tag, 'password' => bcrypt('x'), 'name' => $tag, 'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId($tag, ['name' => $tag]);
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        foreach ($permissions as $slug) {
            $id = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?: DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'http_method' => '', 'http_path' => '', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        }

        return Admin::find($adminId);
    }

    private function as(Admin $admin, string $uri)
    {
        return $this->actingAs($admin, 'admin')->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->get($uri);
    }

    private function message(ChatRoom $room, User $from, CarbonImmutable $at): void
    {
        DB::table('chat_messages')->insert([
            'chat_room_id' => $room->id, 'user_id' => $from->id, 'message' => 'm', 'type' => 'message', 'created_at' => $at, 'updated_at' => $at,
        ]);
    }

    private function world(): array
    {
        [$a, $b, $c] = User::factory()->count(3)->create(['name' => 'Chatty'])->all();
        $one = ChatRoom::create(['user_id' => $a->id, 'user_id2' => $b->id, 'type' => 'friends']);
        $two = ChatRoom::create(['user_id' => $a->id, 'user_id2' => $c->id, 'type' => 'friends']);

        return [$a, $b, $one, $two];
    }

    public function test_today_is_counted_against_yesterday_with_the_change(): void
    {
        [$a, $b, $one, $two] = $this->world();
        $today = CarbonImmutable::today();
        $this->message($one, $a, $today->subDay()->setTime(10, 0));
        $this->message($one, $a, $today->setTime(0, 1));
        $this->message($one, $b, $today->setTime(0, 2));
        $this->message($two, $a, $today->setTime(0, 3));

        $now = ChatStatistics::figures('day');
        $before = ChatStatistics::figures('day', true);

        $this->assertSame(['messages' => 3, 'rooms' => 2, 'senders' => 2, 'reports' => 0], $now);
        $this->assertSame(1, $before['messages']);
        $this->assertSame('+200%', ChatStatistics::change($now['messages'], $before['messages']));
        $this->assertNull(ChatStatistics::change(5, 0), 'nothing to compare with');
    }

    public function test_the_notices_a_group_writes_about_itself_are_not_messages(): void
    {
        [$a, $b, $one] = $this->world();
        $today = CarbonImmutable::today();
        $this->message($one, $a, $today->setTime(0, 1));
        $this->message($one, $b, $today->setTime(0, 2));
        DB::table('chat_messages')->insert(['chat_room_id' => $one->id, 'user_id' => $a->id, 'message' => 'joined', 'type' => 'system', 'kind' => 'system', 'created_at' => $today->setTime(0, 3), 'updated_at' => $today->setTime(0, 3)]);

        $this->assertSame(2, ChatStatistics::figures('day')['messages'], 'two written messages, not the notice');
        $this->assertSame(2, array_sum(ChatStatistics::perDay(1)['values']));
        $this->assertSame(2, array_sum(array_column(ChatStatistics::topSenders('day'), 'count')));
    }

    public function test_the_first_id_of_a_day_is_found_on_the_primary_key_even_with_older_rows_before_it(): void
    {
        [$a, , $one] = $this->world();
        $today = CarbonImmutable::today();
        foreach ([5, 4, 3, 2] as $daysAgo) {
            $this->message($one, $a, $today->subDays($daysAgo)->setTime(12, 0));
        }
        $this->message($one, $a, $today->setTime(8, 0));
        $this->message($one, $a, $today->setTime(9, 0));
        $first = (int) DB::table('chat_messages')->where('created_at', '>=', $today)->min('id');

        $this->assertSame($first, ChatStatistics::firstIdAtOrAfter($today));
        $this->assertSame((int) DB::table('chat_messages')->max('id') + 1, ChatStatistics::firstIdAtOrAfter($today->addDay()), 'nothing after tomorrow starts: one past the last id');
        $this->assertSame([0, 1, 1, 1, 1, 0, 2], ChatStatistics::perDay(7)['values'], 'a message per day for four days, none yesterday, two today');
    }

    public function test_the_top_senders_come_most_first_with_their_names_escaped_on_the_page(): void
    {
        [$a, $b, $one] = $this->world();
        $a->update(['name' => '<b>Loud</b>']);
        $today = CarbonImmutable::today();
        foreach ([1, 2, 3] as $i) {
            $this->message($one, $a, $today->setTime(1, $i));
        }
        $this->message($one, $b, $today->setTime(2, 0));

        $top = ChatStatistics::topSenders('day');
        $this->assertSame([$a->id, $b->id], array_map(fn ($r) => $r['user']->id, $top));
        $this->assertSame([3, 1], array_column($top, 'count'));

        $html = $this->as($this->adminWith(['chat.browse-statistics']), '/admin/chat-activity')->getContent();
        $this->assertStringContainsString('&lt;b&gt;Loud&lt;/b&gt;', $html);
        $this->assertStringNotContainsString('<b>Loud</b>', $html);
    }

    public function test_the_page_needs_the_permission_and_has_a_tab_per_period(): void
    {
        $this->as($this->adminWith(['browse-chat-report']), '/admin/chat-activity')->assertForbidden();

        $page = $this->as($this->adminWith(['chat.browse-statistics']), '/admin/chat-activity');
        $page->assertOk();
        $html = $page->getContent();
        $this->assertStringContainsString('pnl-stat', $html);
        $this->assertStringContainsString('chat-activity?tab=week', $html);
        $this->assertStringContainsString('chat-activity?tab=month', $html);
        $this->as($this->adminWith(['chat.browse-statistics']), '/admin/chat-activity?tab=week')->assertOk();
    }

    public function test_the_dashboard_section_is_the_chat_cards_and_an_add_on_card_joins_the_grid(): void
    {
        $this->assertArrayHasKey('chat', PanelSlots::all('dashboard.section'));
        $view = 'chat::statistics.cards';
        $this->assertStringContainsString('pnl-statgrid', view('chat::dashboard.stats_section')->render());

        $dir = sys_get_temp_dir() . '/chat-stats-' . bin2hex(random_bytes(4));
        mkdir($dir);
        file_put_contents($dir . '/qa_card.blade.php', '<x-panel.stat-card label="Add-on card label" value="42" />');
        \Illuminate\Support\Facades\View::addNamespace('qastats', $dir);
        PanelSlots::register('chat_statistics.card', 'qa_addon', 'qa-feature', ['view' => 'qastats::qa_card', 'order' => 5]);
        try {
            $this->assertStringContainsString('Add-on card label', view($view, ['period' => 'week'])->render());
        } finally {
            PanelSlots::forget('chat_statistics.card', 'qa_addon');
            @unlink($dir . '/qa_card.blade.php');
            @rmdir($dir);
        }
    }

    public function test_the_dashboard_section_shows_only_to_an_admin_who_may_open_the_statistics(): void
    {
        $this->app->instance('request', \Illuminate\Http\Request::create('/admin'));
        $visible = PanelSlots::all('dashboard.section')['chat']['visible'];

        $this->actingAs($this->adminWith(['chat.browse-statistics']), 'admin');
        $this->assertTrue($visible());

        $this->actingAs($this->adminWith(['browse-chat-report']), 'admin');
        $this->assertFalse($visible());
    }
}
