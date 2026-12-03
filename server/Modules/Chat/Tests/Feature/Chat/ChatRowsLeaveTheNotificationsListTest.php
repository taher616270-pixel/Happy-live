<?php

namespace Modules\Chat\Tests\Feature\Chat;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class ChatRowsLeaveTheNotificationsListTest extends TestCase
{
    use DatabaseTransactions;

    private function migration(string $module, string $glob): object
    {
        return require (string) glob(base_path("Modules/{$module}/Database/Migrations/{$glob}"))[0];
    }

    private function row(int $userId, ?string $kind): int
    {
        return (int) DB::table('official_messages')->insertGetId([
            'title' => 'Dina', 'user_id' => $userId, 'content' => 'hello', 'type' => 1, 'kind' => $kind, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_the_rows_of_chat_and_group_messages_leave_the_list_with_a_copy_and_the_others_stay(): void
    {
        foreach (['chat_message', 'group_message'] as $name) {
            DB::statement('CREATE TABLE IF NOT EXISTS `official_messages_' . $name . '_backup_20261102` AS SELECT * FROM `official_messages` WHERE 1 = 0');
        }
        $u = User::factory()->create();
        $chat = $this->row($u->id, 'chat.message');
        $group = $this->row($u->id, 'chat_groups.message');
        $friend = $this->row($u->id, 'profile.friend_request');
        $plain = $this->row($u->id, null);

        $this->migration('Chat', '2026_11_10_000200_*')->up();
        $this->migration('ChatGroups', '2026_11_10_000200_*')->up();

        $left = DB::table('official_messages')->where('user_id', $u->id)->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$friend, $plain], $left);
        $this->assertSame(1, DB::table('official_messages_chat_message_backup_20261102')->where('id', $chat)->count());
        $this->assertSame(1, DB::table('official_messages_group_message_backup_20261102')->where('id', $group)->count());

        $this->migration('Chat', '2026_11_10_000200_*')->down();
        $this->assertTrue(DB::table('official_messages')->where('id', $chat)->exists(), 'down puts the copied row back');
        $this->assertTrue(Schema::hasTable('official_messages_chat_message_backup_20261102'));
    }
}
