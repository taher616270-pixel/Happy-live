<?php

namespace Tests\Feature\Notifications;

use App\Services\Notifications\TemplateFeatureGroups;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The Notification Templates screen splits first by feature: the base, then each INSTALLED feature that planted notifications, by its name
 * (built from the planted rows and the manifests, so the base knows no feature name); inside one, the counts of the app and the dashboard.
 */
class TemplateFeatureGroupsTest extends TestCase
{
    use DatabaseTransactions;

    private function row(string $audience, ?string $slug): void
    {
        DB::table('notification_templates')->insert([
            'key' => 'qa_' . uniqid(), 'audience' => $audience, 'title' => 'T', 'body' => 'B', 'channels' => 'push',
            'enabled' => 1, 'mandatory' => 0, 'editable' => 1, 'sort' => 1, 'feature_slug' => $slug, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_base_first_then_installed_features_by_name_and_not_installed_ones_are_left_out(): void
    {
        DB::table('notification_templates')->delete();
        $this->row('user', null);
        $this->row('admin', null);
        $this->row('user', 'zeta-qa');
        $this->row('admin', 'zeta-qa');
        $this->row('user', 'alpha-qa');
        $this->row('user', 'gone-qa');

        $groups = TemplateFeatureGroups::all([
            'zeta-qa' => ['name' => 'Zeta QA'],
            'alpha-qa' => ['name' => 'Alpha QA'],
        ]);

        $this->assertSame(['base', 'alpha-qa', 'zeta-qa'], array_column($groups, 'key'));
        $this->assertSame([2, 1, 2], array_column($groups, 'count'));
        $this->assertSame('Alpha QA', $groups[1]['name']);
        $this->assertSame(['user' => 1, 'admin' => 1], TemplateFeatureGroups::audienceCounts('zeta-qa'));
        $this->assertSame(['user' => 1, 'admin' => 1], TemplateFeatureGroups::audienceCounts('base'));
        $this->assertSame(['user' => 1, 'admin' => 0], TemplateFeatureGroups::audienceCounts('alpha-qa'));
    }

    public function test_an_unknown_or_missing_group_falls_back_to_the_base(): void
    {
        $groups = [['key' => 'base', 'name' => 'Base', 'count' => 0], ['key' => 'chat', 'name' => 'Chat', 'count' => 1]];

        $this->assertSame('chat', TemplateFeatureGroups::resolve('chat', $groups));
        $this->assertSame('base', TemplateFeatureGroups::resolve('gone', $groups));
        $this->assertSame('base', TemplateFeatureGroups::resolve(null, $groups));
    }

    public function test_the_tabs_view_links_keep_feature_and_tab_and_has_no_feature_column(): void
    {
        $html = view('admin.notifications.template-tabs', [
            'groups' => [['key' => 'base', 'name' => 'Base', 'count' => 3], ['key' => 'chat', 'name' => 'Chat', 'count' => 2]],
            'feature' => 'chat', 'tab' => 'panel', 'counts' => ['user' => 1, 'admin' => 1], 'base' => 'http://x.test/admin/notification-templates',
        ])->render();

        $this->assertStringContainsString('feature=chat&amp;tab=panel', $html);
        $this->assertStringContainsString('feature=base&amp;tab=panel', $html);
        $this->assertStringContainsString('pnl-tabs--wrap', $html);
        $this->assertSame(2, substr_count($html, 'is-active'));
    }

    public function test_the_list_page_draws_the_grid_under_the_tabs(): void
    {
        // the controller overrides index(), so MainController draws nothing: without this line the tabs show over an empty page
        $source = (string) file_get_contents(app_path('Admin/Controllers/NotificationsTemplatesController.php'));
        $this->assertStringContainsString('->body($this->grid())', $source);
    }
}
