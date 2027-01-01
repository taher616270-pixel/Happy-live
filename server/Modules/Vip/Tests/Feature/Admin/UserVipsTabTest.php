<?php

namespace Modules\Vip\Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Modules\Vip\Admin\UserVipsTab;
use Modules\Vip\Entities\UserVip;
use Tests\TestCase;

/**
 * A8: the "vips" tab of the panel's user screens is the VIP feature's (Modules/Vip/Admin/UserVipsTab), no longer drawn by
 * user_profile.blade.php / SharedUserListScreen::vipList. What it shows must be what those showed.
 */
final class UserVipsTabTest extends TestCase
{
    use DatabaseTransactions;

    private function grant(User $u, int $level, array $extra = []): UserVip
    {
        return UserVip::query()->create($extra + ['user_id' => $u->id, 'vip_id' => 1, 'level' => $level, 'expire' => 0, 'qty' => 700 + $level, 'total' => 0, 'is_used' => 0]);
    }

    private function profile(User $u, int $page = 1): string
    {
        return UserVipsTab::profile($u, Request::create('/admin/users/' . $u->id, 'GET', ['tab' => 'vips', 'vip_page' => $page]));
    }

    public function test_the_profile_tab_pages_the_users_vips_ten_at_a_time_with_a_delete_button_each(): void
    {
        $u = User::factory()->create();
        $other = User::factory()->create();
        foreach (range(1, 12) as $level) {
            $this->grant($u, $level);
        }
        $this->grant($other, 99, ['qty' => 424242]);

        $first = $this->profile($u);
        $second = $this->profile($u, 2);

        $this->assertSame(10, substr_count($first, 'data-label="#"'), 'ten rows on the first page');
        $this->assertSame(2, substr_count($second, 'data-label="#"'), 'the other two on the second');
        $this->assertSame(10, substr_count($first, 'delete-vip-btn" data-id'), 'a delete button on each row of the first page');
        $this->assertSame(2, substr_count($second, 'delete-vip-btn" data-id'), 'and of the second');
        $this->assertStringContainsString('12 ', strip_tags($first), 'the total');
        $this->assertStringNotContainsString('424242', $first . $second, "another user's grant is never listed");
        $this->assertStringContainsString('vip_page=2', $first, 'the pager keeps the tab and the page name');
    }

    public function test_a_user_without_vips_gets_the_empty_state_and_no_button(): void
    {
        $html = $this->profile(User::factory()->create());

        $this->assertStringContainsString(__('No VIP records found'), $html);
        $this->assertStringNotContainsString('delete-vip-btn', $html);
    }

    public function test_the_send_vip_row_names_its_sender_and_an_admin_dedicate_row_its_admin(): void
    {
        $u = User::factory()->create(['name' => 'Receiver QA']);
        $sender = User::factory()->create(['name' => 'Sender QA A8']);
        $this->grant($u, 3, ['receive_type' => 'send-vip', 'sender_id' => $sender->id, 'sender_type' => User::class]);

        $html = $this->profile($u);

        $this->assertStringContainsString('send-vip', $html);
        $this->assertStringContainsString('Sender QA A8', $html);
        $this->assertStringContainsString('admin/users/' . $sender->id, $html);
    }

    public function test_the_grid_of_the_list_screens_shows_only_this_users_grants_with_the_delete_row_action(): void
    {
        $u = User::factory()->create();
        $other = User::factory()->create();
        $this->grant($u, 5);
        $this->grant($other, 6, ['qty' => 424243]);

        $html = UserVipsTab::render($u, Request::create('/admin/free-users/' . $u->id), 'free-users');

        $this->assertStringContainsString('705', $html);
        $this->assertStringNotContainsString('424243', $html, "another user's grant");
        $this->assertSame(1, substr_count($html, 'grid-row-action-'), 'one delete row action, drawn by the grid');
        $this->assertStringContainsString(__('vip::dashboard.delete'), $html);
    }

    public function test_the_list_screens_and_the_profile_use_different_bodies(): void
    {
        $u = User::factory()->create();
        $this->grant($u, 4);

        $this->assertStringContainsString('id="vip"', UserVipsTab::render($u, Request::create('/'), 'user_profile'), 'the profile draws the kit table');
        $this->assertStringContainsString('delete-vip-btn', UserVipsTab::render($u, Request::create('/'), 'user_profile'));
        $this->assertStringNotContainsString('delete-vip-btn', UserVipsTab::render($u, Request::create('/'), 'users-family'));
        $this->assertStringNotContainsString('id="vip"', UserVipsTab::render($u, Request::create('/'), 'users-family'), 'the list screens draw the grid');
    }

    public function test_the_delete_button_posts_its_own_grant_to_the_vip_delete_route_with_a_csrf_token_and_a_confirm(): void
    {
        $u = User::factory()->create();
        $vip = $this->grant($u, 4);

        $html = $this->profile($u);

        $this->assertStringContainsString('action="' . url('admin/delete-user-vip/' . $vip->id) . '"', $html);
        $this->assertStringContainsString('name="_token"', $html);
        $this->assertStringContainsString('data-confirm=', $html);
        $this->assertStringContainsString('delete-vip-btn" data-id="' . $vip->id . '"', $html);
    }

    public function test_the_vip_feature_registers_its_tab_on_the_profile_and_both_list_screens(): void
    {
        \Modules\Vip\Providers\VipServiceProvider::registerProfileTabs();

        foreach ([\App\Admin\Support\ProfileTabs::SURFACE_PROFILE, 'free-users', 'users-family'] as $surface) {
            $this->assertSame('vip', \App\Admin\Support\ProfileTabs::registered($surface)['vips'] ?? null, $surface);
        }
        $this->assertStringContainsString('self::registerProfileTabs();', (string) file_get_contents(base_path('Modules/Vip/Providers/VipServiceProvider.php')), 'boot() registers it');
    }
}
