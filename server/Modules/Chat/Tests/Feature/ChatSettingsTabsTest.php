<?php

namespace Modules\Chat\Tests\Feature;

use App\Admin\Support\PanelSlots;
use App\Models\Admin;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Chat\Support\ChatMediaLimits;
use Modules\Chat\Tests\Support\OpensChatSwitches;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

final class ChatSettingsTabsTest extends TestCase
{
    use OpensChatSwitches;
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openChatSwitches();
        foreach ([ChatMediaLimits::TYPES_KEY, ChatMediaLimits::FILE_MB_KEY, ChatMediaLimits::VIDEO_MB_KEY, \Modules\Chat\Support\ForwardLimit::KEY, \Modules\Chat\Support\LinkPreview\LinkPreviewSettings::KEY] as $key) {
            DB::table('settings')->where('key', $key)->delete();
        }
    }

    private function adminWith(array $permissions): Admin
    {
        $tag = 'qa-tabs-' . uniqid();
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

    private function editor(): Admin
    {
        return $this->adminWith(['browse-updates_group_chat', 'create-updates_group_chat', 'edit-updates_group_chat']);
    }

    private function page(string $query = ''): string
    {
        $response = $this->actingAs($this->editor(), 'admin')->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->get('/admin/chat-limits' . $query);
        $response->assertOk();

        return $response->getContent();
    }

    public function test_the_page_is_titled_chat_settings_not_just_settings(): void
    {
        $this->assertStringContainsString('<h1 class="pnl-sr">Chat Settings</h1>', $this->page());
    }

    private function saveMedia(array $data, ?Admin $admin = null)
    {
        return $this->actingAs($admin ?? $this->editor(), 'admin')->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->post('/admin/chat-limits/media', $data);
    }

    public function test_the_page_has_a_tab_strip_with_general_first_and_media_second(): void
    {
        $html = $this->page();

        $this->assertStringContainsString('chat-limits?tab=media', $html, 'the Media tab is in the strip');
        $this->assertStringContainsString('max_message', $html, 'General opens first');
        $this->assertStringNotContainsString('chat-limits/media', $html, 'the media form is not on the first tab');
    }

    public function test_the_media_tab_shows_the_code_defaults_all_five_kinds_and_10_and_200_mb(): void
    {
        $html = $this->page('?tab=media');

        foreach (array_keys(ChatMediaLimits::KINDS) as $kind) {
            $this->assertMatchesRegularExpression('/name="kinds\[\]"\s+value="' . $kind . '"[^>]*\schecked\s/', $html, $kind . ' is on by default');
        }
        $this->assertStringContainsString('name="max_file_mb" value="10"', $html);
        $this->assertStringContainsString('name="max_video_mb" value="200"', $html);
    }

    public function test_saving_the_media_tab_is_what_the_chat_reads_back(): void
    {
        $this->saveMedia(['kinds' => ['image', 'pdf'], 'max_file_mb' => 3, 'max_video_mb' => 50])->assertRedirect();

        $this->assertSame(['image', 'pdf'], ChatMediaLimits::allowedKinds());
        $this->assertSame(['jpeg', 'jpg', 'png', 'pdf'], ChatMediaLimits::extensions());
        $this->assertFalse(ChatMediaLimits::allows('video'));
        $this->assertSame(3, ChatMediaLimits::fileMb());
        $this->assertSame(50, ChatMediaLimits::videoMb());
        $media = $this->page('?tab=media');
        $this->assertDoesNotMatchRegularExpression('/name="kinds\[\]"\s+value="gif"[^>]*\schecked\s/', $media, 'a kind that was switched off shows off');
        $this->assertMatchesRegularExpression('/name="kinds\[\]"\s+value="pdf"[^>]*\schecked\s/', $media);
    }

    public function test_nothing_ticked_means_no_attachments_and_a_size_that_is_not_a_number_is_refused(): void
    {
        $this->saveMedia(['max_file_mb' => 10, 'max_video_mb' => 200]);
        $this->assertSame([], ChatMediaLimits::allowedKinds());
        $this->assertSame([], ChatMediaLimits::extensions());

        foreach ([['max_file_mb' => 0, 'max_video_mb' => 200], ['max_file_mb' => 'x', 'max_video_mb' => 200], ['max_file_mb' => 10, 'max_video_mb' => 100000], ['kinds' => ['exe'], 'max_file_mb' => 10, 'max_video_mb' => 200]] as $bad) {
            $before = [ChatMediaLimits::fileMb(), ChatMediaLimits::videoMb()];
            $this->saveMedia($bad);
            $this->assertSame($before, [ChatMediaLimits::fileMb(), ChatMediaLimits::videoMb()], 'a refused form changes nothing');
        }
    }

    public function test_a_broken_stored_size_reads_as_the_default(): void
    {
        (new SettingsService())->set(ChatMediaLimits::FILE_MB_KEY, '-5');
        (new SettingsService())->set(ChatMediaLimits::VIDEO_MB_KEY, 'abc');

        $this->assertSame(10, ChatMediaLimits::fileMb());
        $this->assertSame(200, ChatMediaLimits::videoMb());
    }

    public function test_the_no_limit_box_shows_what_the_administrator_saved(): void
    {
        $this->assertDoesNotMatchRegularExpression('/max_message_unlimited[^>]*checked/', $this->page());
        \App\Models\Config::updateOrCreate(['name' => 'max_message_unlimited'], ['value' => '1']);
        $this->assertMatchesRegularExpression('/max_message_unlimited[^>]*checked/', $this->page());
    }

    public function test_saving_needs_the_edit_permission(): void
    {
        $viewer = $this->adminWith(['browse-updates_group_chat']);

        $this->saveMedia(['kinds' => ['image'], 'max_file_mb' => 1, 'max_video_mb' => 1], $viewer)->assertForbidden();

        $this->assertSame(10, ChatMediaLimits::fileMb());
    }

    public function test_an_add_on_adds_its_tab_to_this_page_and_no_page_of_its_own(): void
    {
        $view = 'chat::settings.general';
        PanelSlots::register('chat_settings.tab', 'qa_addon', 'qa-feature', ['label' => 'Add-on tab label', 'icon' => 'fa-star', 'view' => $view, 'view_data' => ['maxMessage' => 7, 'unlimited' => false, 'pinLimit' => 5]]);
        try {
            $html = $this->page();
            $this->assertStringContainsString('chat-limits?tab=qa_addon', $html);
            $this->assertStringContainsString('Add-on tab label', $html);
            $this->assertStringContainsString('value="7"', $this->page('?tab=qa_addon'));
        } finally {
            PanelSlots::forget('chat_settings.tab', 'qa_addon');
        }
    }

    public function test_the_forwards_per_minute_are_shown_saved_and_a_bad_number_is_refused(): void
    {
        $this->assertStringContainsString('name="forward_per_minute" value="30"', $this->page('?tab=media'), 'the default is 30');

        $this->saveMedia(['max_file_mb' => 10, 'max_video_mb' => 200, 'forward_per_minute' => 12])->assertRedirect();
        $this->assertSame(12, \Modules\Chat\Support\ForwardLimit::perMinute());
        $this->assertStringContainsString('name="forward_per_minute" value="12"', $this->page('?tab=media'));

        foreach ([0, 'x', 100000] as $bad) {
            $this->saveMedia(['max_file_mb' => 10, 'max_video_mb' => 200, 'forward_per_minute' => $bad]);
            $this->assertSame(12, \Modules\Chat\Support\ForwardLimit::perMinute(), 'a refused form changes nothing');
        }

        $this->saveMedia(['max_file_mb' => 5, 'max_video_mb' => 100]);
        $this->assertSame(12, \Modules\Chat\Support\ForwardLimit::perMinute(), 'a form without the field leaves it as it was');
    }

    public function test_the_minutes_a_message_can_be_edited_are_shown_saved_zero_turns_it_off_and_a_bad_number_is_refused(): void
    {
        $this->assertStringContainsString('name="edit_window_minutes" value="15"', $this->page('?tab=media'), 'the default is 15');

        $this->saveMedia(['max_file_mb' => 10, 'max_video_mb' => 200, 'edit_window_minutes' => 30])->assertRedirect();
        $this->assertSame(30, \Modules\Chat\Support\MessageEdit::windowMinutes());
        $this->assertStringContainsString('name="edit_window_minutes" value="30"', $this->page('?tab=media'));

        $this->saveMedia(['max_file_mb' => 10, 'max_video_mb' => 200, 'edit_window_minutes' => 0]);
        $this->assertSame(0, \Modules\Chat\Support\MessageEdit::windowMinutes(), '0 turns editing off');

        $this->saveMedia(['max_file_mb' => 10, 'max_video_mb' => 200, 'edit_window_minutes' => 20]);
        foreach (['x', -1, 100000] as $bad) {
            $this->saveMedia(['max_file_mb' => 10, 'max_video_mb' => 200, 'edit_window_minutes' => $bad]);
            $this->assertSame(20, \Modules\Chat\Support\MessageEdit::windowMinutes(), 'a refused form changes nothing');
        }

        $this->saveMedia(['max_file_mb' => 5, 'max_video_mb' => 100]);
        $this->assertSame(20, \Modules\Chat\Support\MessageEdit::windowMinutes(), 'a form without the field leaves it as it was');
    }

    public function test_the_link_preview_switch_is_on_by_default_and_what_the_admin_saves_is_what_the_chat_reads(): void
    {
        $this->assertTrue(\Modules\Chat\Support\LinkPreview\LinkPreviewSettings::enabled());
        $this->assertMatchesRegularExpression('/id="chat-link-preview"\s+name="link_preview"\s+value="1"\s+checked/', $this->page('?tab=media'));

        $this->saveMedia(['max_file_mb' => 10, 'max_video_mb' => 200, 'link_preview' => '0'])->assertRedirect();
        $this->assertFalse(\Modules\Chat\Support\LinkPreview\LinkPreviewSettings::enabled());
        $this->assertDoesNotMatchRegularExpression('/id="chat-link-preview"\s+name="link_preview"\s+value="1"\s+checked/', $this->page('?tab=media'));

        $this->saveMedia(['max_file_mb' => 10, 'max_video_mb' => 200])->assertRedirect();
        $this->assertFalse(\Modules\Chat\Support\LinkPreview\LinkPreviewSettings::enabled(), 'a form without the field leaves it as it was');

        $this->saveMedia(['max_file_mb' => 10, 'max_video_mb' => 200, 'link_preview' => 'maybe']);
        $this->assertFalse(\Modules\Chat\Support\LinkPreview\LinkPreviewSettings::enabled(), 'a refused form changes nothing');

        $this->saveMedia(['max_file_mb' => 10, 'max_video_mb' => 200, 'link_preview' => '1'])->assertRedirect();
        $this->assertTrue(\Modules\Chat\Support\LinkPreview\LinkPreviewSettings::enabled());
    }
}
