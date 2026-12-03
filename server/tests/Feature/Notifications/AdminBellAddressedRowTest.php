<?php

namespace Tests\Feature\Notifications;

use App\Helpers\AdminNotificationHelper;
use App\Models\Admin;
use App\Models\AdminNotification;
use App\Models\AdminWebPushToken;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** A bell row with an admin_id is that staff member's alone: list, count, page, mark-as-read, grid and the push. A row without one is everyone's. */
class AdminBellAddressedRowTest extends TestCase
{
    use DatabaseTransactions;

    private function admin(): Admin
    {
        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-addr-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA addr',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        Admin::flushAllCachedPermissions();

        return Admin::findOrFail($id);
    }

    private function row(string $title, ?int $adminId): AdminNotification
    {
        return AdminNotification::create(['type' => 'qa_addr', 'title' => $title, 'message' => 'm', 'data' => [], 'admin_id' => $adminId]);
    }

    /** the controller is called as the signed-in member, not through the route: the panel's permission gate is not what this test is about (and it exit()s) */
    private function controller(Admin $as): \App\Http\Controllers\Dashboard\Notification\AdminNotificationController
    {
        $this->actingAs($as, 'admin');

        return new \App\Http\Controllers\Dashboard\Notification\AdminNotificationController;
    }

    public function test_count_and_list_show_only_the_rows_for_everyone_and_the_ones_addressed_to_the_member(): void
    {
        $mine = $this->admin();
        $other = $this->admin();
        $this->row('QA-FOR-ALL', null);
        $this->row('QA-FOR-MINE', $mine->id);
        $this->row('QA-FOR-OTHER', $other->id);
        $before = AdminNotification::where('is_read', false)->whereNull('admin_id')->count();

        $count = $this->controller($mine)->count()->getData(true)['count'];
        $this->assertSame($before + 1, $count, 'the shared rows plus my own, not the other member\'s');

        $list = $this->controller($mine)->list()->render();
        $this->assertStringContainsString('QA-FOR-ALL', $list);
        $this->assertStringContainsString('QA-FOR-MINE', $list);
        $this->assertStringNotContainsString('QA-FOR-OTHER', $list);
    }

    public function test_another_members_row_has_no_page_and_cannot_be_marked_read(): void
    {
        $mine = $this->admin();
        $other = $this->admin();
        $theirs = $this->row('QA-THEIRS', $other->id);

        foreach ([
            fn () => $this->controller($mine)->show($theirs->id, new \Encore\Admin\Layout\Content),
            fn () => $this->controller($mine)->markAsRead($theirs->id),
        ] as $call) {
            try {
                $call();
                $this->fail('another member\'s row must be not found');
            } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertFalse((bool) $theirs->fresh()->is_read);

        $this->controller($other)->show($theirs->id, new \Encore\Admin\Layout\Content);
        $this->assertTrue((bool) $theirs->fresh()->is_read, 'the owner opening it reads it');
    }

    public function test_mark_all_read_leaves_another_members_row_unread(): void
    {
        $mine = $this->admin();
        $other = $this->admin();
        $theirs = $this->row('QA-THEIRS', $other->id);
        $mineRow = $this->row('QA-MINE', $mine->id);

        $this->controller($mine)->markAllRead();

        $this->assertTrue((bool) $mineRow->fresh()->is_read);
        $this->assertFalse((bool) $theirs->fresh()->is_read);
    }

    public function test_the_full_list_screen_is_scoped_to_the_member_in_the_grid_and_the_detail_lookup(): void
    {
        $mine = $this->admin();
        $other = $this->admin();
        $this->row('QA-GRID-MINE', $mine->id);
        $this->row('QA-GRID-OTHER', $other->id);
        $this->actingAs($mine, 'admin');
        $portal = new \App\Admin\Support\AdminNotificationPortal;

        $grid = new \Encore\Admin\Grid(new AdminNotification);
        $portal->scopeGrid($grid);
        $this->assertTrue((new \ReflectionProperty($grid->model(), 'queries'))->getValue($grid->model())->contains(fn ($q) => $q['method'] === 'addressedTo' && $q['arguments'] === [$mine->id]), 'the grid is pinned to the signed-in member');

        $query = AdminNotification::query();
        $portal->scopeQuery($query);
        $titles = $query->pluck('title')->all();
        $this->assertContains('QA-GRID-MINE', $titles);
        $this->assertNotContains('QA-GRID-OTHER', $titles);
    }

    public function test_the_push_of_an_addressed_row_goes_to_its_owner_alone(): void
    {
        config(['app.projectName' => 'qa-bell']);
        Cache::put('firebase_google_access_token', 'test-access-token', 3500);
        Http::fake(['fcm.googleapis.com/*' => Http::response(['name' => 'ok'], 200)]);
        $owner = $this->admin();
        $other = $this->admin();
        AdminWebPushToken::remember($owner->id, 'tok-owner');
        AdminWebPushToken::remember($other->id, 'tok-other');

        AdminNotificationHelper::notify('qa_addr', 'T', 'B', null, [], $owner->id, false);
        $sent = [];
        Http::assertSent(function ($request) use (&$sent) {
            $sent[] = $request['message']['token'];

            return true;
        });
        $this->assertSame(['tok-owner'], $sent);

        Http::fake(['fcm.googleapis.com/*' => Http::response(['name' => 'ok'], 200)]);
        AdminNotificationHelper::notify('qa_addr', 'T2', 'B2');
        $all = [];
        Http::assertSent(function ($request) use (&$all) {
            $all[] = $request['message']['token'];

            return true;
        });
        $this->assertContains('tok-other', $all, 'a row with no admin_id still goes to every member');
        $this->assertContains('tok-owner', $all);
    }
}
