<?php

namespace Modules\VoiceRooms\Tests\Feature\Reports;

use App\Models\Admin;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Modules\VoiceRooms\Tests\Concerns\BuildsRoomsAndStreams;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/** The report a person files in a room about another person: the room's own endpoint, table and panel page. */
class RoomReportTest extends TestCase
{
    use BuildsRoomsAndStreams;
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
        Cache::flush();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
    }

    private function body(User $target, int $roomId, array $over = []): array
    {
        return array_merge([
            'id' => $target->id, 'room_id' => $roomId, 'type_report' => 'other', 'report_content' => 'He keeps shouting at everyone',
        ], $over);
    }

    private function report(User $reporter, array $data)
    {
        Sanctum::actingAs($reporter);

        return $this->postJson('/api/rooms/report-user', $data);
    }

    public function test_a_report_is_saved_in_the_rooms_own_table(): void
    {
        $reporter = User::factory()->create();
        $target = User::factory()->create();
        $roomId = $this->roomOwnedBy(User::factory()->create());

        $this->report($reporter, $this->body($target, $roomId, ['type_report' => 'suggestion']))->assertOk()->assertJsonPath('success', true);

        $row = DB::table('f_voice_rooms__reports')->where('reporter_id', $reporter->id)->first();
        $this->assertNotNull($row);
        $this->assertSame($target->id, (int) $row->reported_user_id);
        $this->assertSame($roomId, (int) $row->room_id);
        $this->assertSame('suggestion', $row->type);
        $this->assertNull($row->image);
    }

    public function test_the_picture_is_kept_when_one_is_attached(): void
    {
        Storage::fake(\App\Helpers\Common::webDisk());
        $reporter = User::factory()->create();
        $roomId = $this->roomOwnedBy(User::factory()->create());

        $this->report($reporter, $this->body(User::factory()->create(), $roomId, ['image' => UploadedFile::fake()->image('proof.png')]))->assertOk();

        $this->assertNotEmpty(DB::table('f_voice_rooms__reports')->where('reporter_id', $reporter->id)->value('image'));
    }

    public function test_a_person_cannot_report_themselves(): void
    {
        $me = User::factory()->create();
        $roomId = $this->roomOwnedBy($me);

        $this->report($me, $this->body($me, $roomId))->assertStatus(422);

        $this->assertSame(0, DB::table('f_voice_rooms__reports')->where('reporter_id', $me->id)->count());
    }

    public function test_a_wrong_kind_a_short_text_a_missing_person_or_room_are_refused(): void
    {
        $reporter = User::factory()->create();
        $target = User::factory()->create();
        $roomId = $this->roomOwnedBy(User::factory()->create());

        $this->report($reporter, $this->body($target, $roomId, ['type_report' => 'Function Problem']))->assertStatus(422);
        $this->report($reporter, $this->body($target, $roomId, ['report_content' => 'short']))->assertStatus(422);
        $this->report($reporter, $this->body($target, $roomId, ['id' => 999999999]))->assertStatus(422);
        $this->report($reporter, $this->body($target, 999999999))->assertStatus(422);
        $this->report($reporter, $this->body($target, $roomId, ['image' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')]))->assertStatus(422);

        $this->assertSame(0, DB::table('f_voice_rooms__reports')->where('reporter_id', $reporter->id)->count());
    }

    public function test_it_needs_a_signed_in_person(): void
    {
        $this->postJson('/api/rooms/report-user', [])->assertStatus(401);
    }

    public function test_the_requests_a_person_can_send_are_limited(): void
    {
        $reporter = User::factory()->create();
        $target = User::factory()->create();
        $roomId = $this->roomOwnedBy(User::factory()->create());

        for ($i = 0; $i < 10; $i++) {
            $this->report($reporter, $this->body($target, $roomId))->assertOk();
        }
        $this->report($reporter, $this->body($target, $roomId))->assertStatus(429);

        $this->assertSame(10, DB::table('f_voice_rooms__reports')->where('reporter_id', $reporter->id)->count());
    }

    private function adminWith(array $permissions): Admin
    {
        $tag = 'qa-rr-' . uniqid();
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

    public function test_the_panel_page_lists_the_reports_for_the_one_with_the_right(): void
    {
        $reporter = User::factory()->create();
        $roomId = $this->roomOwnedBy(User::factory()->create());
        $this->report($reporter, $this->body(User::factory()->create(), $roomId, ['report_content' => 'zz-room-report-marker-text']))->assertOk();

        $page = $this->actingAs($this->adminWith(['voice_rooms.browse-room-reports']), 'admin')
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->get('/admin/room-reports');

        $page->assertOk();
        $this->assertStringContainsString('zz-room-report-marker-text', $page->getContent());
    }

    public function test_the_feature_declares_its_table_page_and_right(): void
    {
        $feature = json_decode(file_get_contents(base_path('Modules/VoiceRooms/feature.json')), true);
        $this->assertContains('f_voice_rooms__reports', $feature['slots']['data']['tables']);
        $this->assertContains('voice_rooms.browse-room-reports', array_column($feature['slots']['panel_permissions'], 'key'));
        $this->assertContains('room-reports', array_column($feature['slots']['panel_menu'][0]['children'], 'uri'));
    }
}
