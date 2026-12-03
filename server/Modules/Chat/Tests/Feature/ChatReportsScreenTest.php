<?php

namespace Modules\Chat\Tests\Feature;

use App\Models\Admin;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Modules\Chat\Entities\ChatReport;
use Modules\Chat\Tests\Support\OpensChatSwitches;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

final class ChatReportsScreenTest extends TestCase
{
    use OpensChatSwitches;
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openChatSwitches();
    }

    private function employeeWith(array $permissions): Admin
    {
        $tag = 'qa-gate-' . uniqid();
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

    private function page(string $query = ''): string
    {
        $admin = $this->employeeWith(['browse-chat-report']);
        $response = $this->actingAs($admin, 'admin')->get('/admin/chat-reports' . $query);
        $response->assertOk();

        return $response->getContent();
    }

    private function report(User $reporter, User $reported, string $type, string $reason, string $details = 'x'): ChatReport
    {
        return ChatReport::create([
            'reporter_id' => $reporter->id, 'target_type' => $type, 'target_id' => 1,
            'reported_user_id' => $reported->id, 'reason' => $reason, 'details' => $details,
        ]);
    }

    public function test_the_screen_is_the_kit_table_and_lists_reports_newest_first_with_user_text_escaped(): void
    {
        [$a, $b] = User::factory()->count(2)->create()->all();
        $this->report($a, $b, 'user', 'spam', 'first-report');
        $this->report($a, $b, 'message', 'abuse', '<script>alert(1)</script>');

        $html = $this->page();

        $this->assertStringContainsString('pnl-datatable', $html);
        $this->assertStringContainsString('pnl-selectwrap', $html);
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
        $this->assertLessThan(strpos($html, 'first-report'), strpos($html, 'alert(1)'), 'the newest report is first');
    }

    public function test_a_target_type_nobody_registers_is_refused_and_a_kind_added_by_a_feature_is_accepted(): void
    {
        $admin = $this->employeeWith(['browse-chat-report']);

        $this->actingAs($admin, 'admin')->get('/admin/chat-reports?target_type=nonsense')->assertStatus(302);
        $this->assertNotContains('nonsense', \Modules\Chat\Entities\ChatReport::targetTypes());
        $this->assertContains('message', \Modules\Chat\Entities\ChatReport::targetTypes());
        $this->assertContains('user', \Modules\Chat\Entities\ChatReport::targetTypes());
    }

    public function test_each_filter_narrows_the_list(): void
    {
        [$a, $b, $c, $d] = User::factory()->count(4)->create()->all();
        $this->report($a, $b, 'user', 'spam', 'only-spam-by-a');
        $this->report($c, $b, 'message', 'fraud', 'only-fraud-by-c');
        $this->report($a, $d, 'message', 'spam', 'reports-d-by-a');

        $this->assertStringNotContainsString('only-fraud-by-c', $this->page('?reason=spam'));
        $this->assertStringContainsString('only-spam-by-a', $this->page('?reason=spam'));
        $this->assertStringNotContainsString('only-spam-by-a', $this->page('?target_type=message'));
        $this->assertStringNotContainsString('only-spam-by-a', $this->page('?reporter_id=' . $c->id));
        $this->assertStringContainsString('only-fraud-by-c', $this->page('?reported_user_id=' . $b->id . '&reporter_id=' . $c->id));
        $alone = $this->page('?reported_user_id=' . $d->id);
        $this->assertStringContainsString('reports-d-by-a', $alone);
        $this->assertStringNotContainsString('only-spam-by-a', $alone);
        $this->assertStringNotContainsString('only-fraud-by-c', $alone);
    }

    public function test_a_filter_value_outside_the_known_ones_is_refused_not_run_as_a_query(): void
    {
        $admin = $this->employeeWith(['browse-chat-report']);

        $this->actingAs($admin, 'admin')->get('/admin/chat-reports?reason=' . urlencode("x' OR 1=1 --"))->assertSessionHasErrors('reason');
    }

    public function test_the_chat_menu_titles_and_the_report_reasons_have_an_arabic_translation(): void
    {
        $feature = json_decode((string) file_get_contents(base_path('Modules/Chat/feature.json')), true);
        $titles = [];
        foreach ($feature['slots']['panel_menu'] ?? [] as $section) {
            $titles[] = $section['title'];
            foreach ($section['children'] ?? [] as $child) {
                $titles[] = $child['title'];
            }
        }
        $this->assertNotEmpty($titles);

        App::setLocale('ar');
        foreach (array_merge($titles, array_map(fn ($r) => ucfirst(str_replace('_', ' ', $r)), ChatReport::REASONS), ['No reports yet']) as $key) {
            $this->assertNotSame($key, __($key), "'{$key}' has no Arabic translation");
        }
        $row = new \App\Models\AdminMenu(['title' => 'Chat Reports']);
        $this->assertSame(__('Chat Reports'), $row->title);
    }

    public function test_a_report_from_a_conversation_shows_its_copied_messages_escaped_and_no_reason(): void
    {
        [$a, $b] = User::factory()->count(2)->create()->all();
        $report = ChatReport::create([
            'reporter_id' => $a->id, 'target_type' => 'user', 'target_id' => $b->id, 'reported_user_id' => $b->id, 'reason' => null,
        ]);
        foreach (['first line', '<b>second</b>'] as $i => $text) {
            \Modules\Chat\Entities\ChatReportMessage::create(['chat_report_id' => $report->id, 'sender_id' => $b->id, 'type' => 'message', 'body' => $text, 'sent_at' => now()->addSeconds($i)]);
        }

        $html = $this->page();

        $this->assertStringContainsString('first line', $html);
        $this->assertStringContainsString('&lt;b&gt;second&lt;/b&gt;', $html);
        $this->assertStringNotContainsString('<b>second</b>', $html);
        $this->assertStringContainsString(__('No reason given'), $html);
    }
}
