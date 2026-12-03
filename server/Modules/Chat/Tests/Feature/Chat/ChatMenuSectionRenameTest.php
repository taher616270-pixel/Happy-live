<?php

namespace Modules\Chat\Tests\Feature\Chat;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class ChatMenuSectionRenameTest extends TestCase
{
    use DatabaseTransactions;

    private function migration(): object
    {
        return require module_path('Chat', 'Database/Migrations/2026_11_01_200000_rename_the_chat_menu_section_to_chat.php');
    }

    private function plant(string $title): int
    {
        return (int) DB::table('admin_menu')->insertGetId([
            'parent_id' => 0, 'order' => 999, 'title' => $title, 'icon' => 'fa-comments', 'uri' => null, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function record(string $slug, string $section, int $id): void
    {
        DB::table('feature_panel_rows')->insert(['feature_slug' => $slug, 'kind' => 'menu', 'ref_key' => 'section:' . $section, 'ref_id' => $id, 'created_at' => now()]);
    }

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('feature_panel_rows')->where('kind', 'menu')->whereIn('ref_key', ['section:Chat', 'section:Chat & Groups'])->delete();
        DB::table('admin_menu')->where('parent_id', 0)->whereNull('uri')->whereIn('title', ['Chat', 'Chat & Groups'])->delete();
    }

    public function test_the_stored_section_and_every_features_record_of_it_take_the_new_title(): void
    {
        $id = $this->plant('Chat & Groups');
        $this->record('chat', 'Chat & Groups', $id);
        $this->record('chat_groups', 'Chat & Groups', $id);

        $this->migration()->up();

        $this->assertSame('Chat', DB::table('admin_menu')->where('id', $id)->value('title'));
        $this->assertSame(['chat', 'chat_groups'], DB::table('feature_panel_rows')->where('kind', 'menu')->where('ref_key', 'section:Chat')->orderBy('feature_slug')->pluck('feature_slug')->all());
        $this->assertFalse(DB::table('feature_panel_rows')->where('ref_key', 'section:Chat & Groups')->exists());
    }

    public function test_running_it_again_changes_nothing(): void
    {
        $id = $this->plant('Chat & Groups');
        $this->record('chat', 'Chat & Groups', $id);
        $this->migration()->up();
        $this->migration()->up();

        $this->assertSame(1, DB::table('admin_menu')->where('parent_id', 0)->where('title', 'Chat')->count());
        $this->assertSame(1, DB::table('feature_panel_rows')->where('ref_key', 'section:Chat')->count());
    }

    public function test_a_section_already_called_chat_is_left_alone_never_two_of_the_same_name(): void
    {
        $old = $this->plant('Chat & Groups');
        $this->plant('Chat');

        $this->migration()->up();

        $this->assertSame('Chat & Groups', DB::table('admin_menu')->where('id', $old)->value('title'));
    }

    public function test_it_goes_back(): void
    {
        $id = $this->plant('Chat');
        $this->record('chat', 'Chat', $id);

        $this->migration()->down();

        $this->assertSame('Chat & Groups', DB::table('admin_menu')->where('id', $id)->value('title'));
        $this->assertTrue(DB::table('feature_panel_rows')->where('ref_key', 'section:Chat & Groups')->exists());
    }

    public function test_the_section_keeps_its_own_order_and_icon_when_it_is_retitled(): void
    {
        $id = (int) DB::table('admin_menu')->insertGetId([
            'parent_id' => 0, 'order' => 7, 'title' => 'Chat & Groups', 'icon' => 'fa-star', 'uri' => null, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->migration()->up();

        $row = DB::table('admin_menu')->where('id', $id)->first();
        $this->assertSame('Chat', $row->title);
        $this->assertSame(7, (int) $row->order);
        $this->assertSame('fa-star', $row->icon);
        $this->assertSame(1, DB::table('admin_menu')->where('parent_id', 0)->whereNull('uri')->whereIn('title', ['Chat', 'Chat & Groups'])->count());
    }

    public function test_a_features_record_under_both_titles_ends_with_one_record_under_the_new_one(): void
    {
        $id = $this->plant('Chat & Groups');
        $this->record('chat', 'Chat & Groups', $id);
        $this->record('chat', 'Chat', $id);

        $this->migration()->up();

        $this->assertSame(1, DB::table('feature_panel_rows')->where('feature_slug', 'chat')->where('kind', 'menu')->where('ref_key', 'section:Chat')->count());
        $this->assertFalse(DB::table('feature_panel_rows')->where('feature_slug', 'chat')->where('ref_key', 'section:Chat & Groups')->exists(), 'the old record is deleted, not kept beside the new one');
    }
}
