<?php

namespace Modules\AgencyApp\Tests\Feature\Admin;

use App\Models\Admin;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The agencies feature names no other feature (its boundary rule). The user report's detail and edit pages still carried the
 * family's and the chat's columns as fields with their own words ("Family id", "Chat id"; audit 11-11 item 8). They are gone:
 * the pages render, and neither column nor word is on them.
 */
final class ReportUserPagesNameNoOtherFeatureTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private Admin $admin;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL admin schema');
        }

        $id = DB::table('admin_users')->insertGetId([
            'email' => 'ru_' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'name' => 'report user admin',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        $this->admin = Admin::findOrFail($id);
        $this->user = User::factory()->create();

        // the agencies switch as the panel reads it (the screen answers 404 while the feature is closed)
        \Illuminate\Support\Facades\Cache::flush();
        \Illuminate\Support\Facades\Cache::forever('host_agency', 1);
    }

    protected function tearDown(): void
    {
        \Illuminate\Support\Facades\Cache::flush();
        parent::tearDown();
    }

    public static function pages(): array
    {
        return ['detail' => ['/admin/report_user/%d'], 'edit' => ['/admin/report_user/%d/edit']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('pages')]
    public function test_the_page_carries_neither_the_family_nor_the_chat_column(string $uri): void
    {
        $html = $this->actingAs($this->admin, 'admin')->get(sprintf($uri, $this->user->id))->assertOk()->getContent();

        foreach (['family_id', 'chat_id', 'Family ID', 'Chat ID', __('Family id'), __('Chat id')] as $needle) {
            $this->assertStringNotContainsString($needle, $html, $uri . " still carries " . $needle);
        }
        $this->assertStringContainsString(e(__('Agency id')), $html, 'the page still renders its own fields');
    }
}
