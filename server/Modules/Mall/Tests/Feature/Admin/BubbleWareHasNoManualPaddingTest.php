<?php

namespace Modules\Mall\Tests\Feature\Admin;

use App\Http\Middleware\CheckLatestToken;
use App\Http\Middleware\UpdateLastSeen;
use App\Models\Admin;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * voice-room/meow-live-backend#692 (owner): the bubble (ware type 5) is dynamic in the app, so the panel no longer offers
 * the manual top/left/right/bottom margins. The columns on `wares` and GET mall/padding stay exactly as they were: the apps
 * clients already run still read them.
 */
class BubbleWareHasNoManualPaddingTest extends TestCase
{
    use \Modules\Mall\Tests\Support\RequiresFeatures;

    protected array $needsFeatures = ['Mall'];

    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private function admin(): Admin
    {
        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'bubble-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'bubble',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);

        return Admin::find($adminId);
    }

    private function bubbleWare(array $extra = []): int
    {
        return DB::table('wares')->insertGetId(array_merge([
            'name' => 'QA-BUBBLE-' . uniqid(), 'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => 5, 'get_type' => 4,
            'price' => 100, 'expire' => 7, 'num' => 1, 'created_at' => now(), 'updated_at' => now(),
        ], $extra));
    }

    private function paddingInputs(string $html): array
    {
        $dom = new \DOMDocument();
        @$dom->loadHTML('<?xml encoding="utf-8"?>' . $html);
        $found = [];
        foreach ((new \DOMXPath($dom))->query('//input[@name] | //select[@name] | //textarea[@name]') as $el) {
            if (in_array($el->getAttribute('name'), ['top', 'left', 'right', 'bottom'], true)) {
                $found[] = $el->getAttribute('name');
            }
        }

        return $found;
    }

    public function test_the_create_form_of_a_bubble_has_no_padding_fields(): void
    {
        $html = $this->actingAs($this->admin(), 'admin')->get('/admin/wares/create?type=5')->assertOk()->getContent();

        $this->assertStringContainsString('name="type"', $html, 'not the ware form: the route changed');
        $this->assertSame([], $this->paddingInputs($html));
    }

    public function test_the_edit_form_of_a_bubble_has_no_padding_fields(): void
    {
        $id = $this->bubbleWare(['top' => 33, 'left' => 22, 'right' => 21, 'bottom' => 20]);

        $html = $this->actingAs($this->admin(), 'admin')->get("/admin/wares/{$id}/edit")->assertOk()->getContent();

        $this->assertStringContainsString('name="type"', $html, 'not the ware form: the route changed');
        $this->assertSame([], $this->paddingInputs($html));
    }

    public function test_saving_a_bubble_from_the_panel_leaves_its_stored_margins_alone(): void
    {
        $id = $this->bubbleWare(['top' => 33, 'left' => 22, 'right' => 21, 'bottom' => 20]);

        $this->actingAs($this->admin(), 'admin')->put("/admin/wares/{$id}", ['name' => 'QA-BUBBLE-RENAMED', 'type' => 5, 'price' => 100]);

        $row = DB::table('wares')->where('id', $id)->first();
        $this->assertEquals([33, 22, 21, 20], [$row->top, $row->left, $row->right, $row->bottom], 'the stored margins changed');
    }

}
