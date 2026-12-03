<?php

namespace Modules\Chat\Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * 2026_11_19_000100 drops user_settings.hide_chat and the chat_status setting after copying what they held, and down puts them back.
 * The column is added here the way it was (tinyint(1) NOT NULL DEFAULT 1) and taken away again after the test: an ALTER cannot be rolled back,
 * so the class commits and the base TestCase takes its rows back and expects every table it found to be there when the class ends.
 */
final class RemoveHideChatMigrationTest extends TestCase
{
    /** @var list<int> */
    private array $userIds = [];

    protected function setUp(): void
    {
        parent::setUp();
        Schema::dropIfExists('f_chat__hide_chat_backup');
        if (! Schema::hasColumn('user_settings', 'hide_chat')) {
            Schema::table('user_settings', function (Blueprint $table) {
                $table->boolean('hide_chat')->default(true);
            });
        }
        DB::table('settings')->where('key', 'chat_status')->delete();
    }

    protected function tearDown(): void
    {
        if (Schema::hasColumn('user_settings', 'hide_chat')) {
            Schema::table('user_settings', function (Blueprint $table) {
                $table->dropColumn('hide_chat');
            });
        }
        Schema::dropIfExists('f_chat__hide_chat_backup');
        DB::table('settings')->where('key', 'chat_status')->delete();
        if ($this->userIds !== []) {
            DB::table('users')->whereIn('id', $this->userIds)->delete();
        }
        // the migrated database holds the empty copy table: a class that commits leaves the database as it found it
        $this->migration()->up();
        parent::tearDown();
    }

    private function migration(): object
    {
        return require module_path('Chat', 'Database/Migrations/2026_11_19_000100_remove_the_hide_chat_switch.php');
    }

    /** a person whose settings row says $value for the switch */
    private function person(int $value): int
    {
        $id = User::factory()->create()->id;
        $this->userIds[] = $id;
        DB::table('user_settings')->updateOrInsert(['user_id' => $id], ['hide_chat' => $value, 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    public function test_the_column_and_the_setting_go_and_what_they_held_is_copied_first(): void
    {
        $off = $this->person(0);
        $on = $this->person(1);
        DB::table('settings')->insert(['key' => 'chat_status', 'value' => 'off', 'created_at' => now(), 'updated_at' => now()]);

        $this->migration()->up();

        $this->assertFalse(Schema::hasColumn('user_settings', 'hide_chat'));
        $this->assertSame(0, DB::table('settings')->where('key', 'chat_status')->count());
        $this->assertSame([$off], DB::table('f_chat__hide_chat_backup')->where('kind', 'user')->pluck('user_id')->map(fn ($id) => (int) $id)->all(), 'only the person whose chat was switched off; the default is not copied');
        $this->assertNotContains($on, DB::table('f_chat__hide_chat_backup')->pluck('user_id')->map(fn ($id) => (int) $id)->all());
        $this->assertSame(['off'], DB::table('f_chat__hide_chat_backup')->where('kind', 'setting')->pluck('value')->all());
    }

    public function test_down_puts_the_column_the_values_and_the_setting_back_and_drops_the_copy(): void
    {
        $off = $this->person(0);
        $on = $this->person(1);
        DB::table('settings')->insert(['key' => 'chat_status', 'value' => 'on', 'created_at' => now(), 'updated_at' => now()]);
        $migration = $this->migration();
        $migration->up();

        $migration->down();

        $this->assertTrue(Schema::hasColumn('user_settings', 'hide_chat'));
        $this->assertSame(0, (int) DB::table('user_settings')->where('user_id', $off)->value('hide_chat'));
        $this->assertSame(1, (int) DB::table('user_settings')->where('user_id', $on)->value('hide_chat'));
        $this->assertSame('on', DB::table('settings')->where('key', 'chat_status')->value('value'));
        $this->assertFalse(Schema::hasTable('f_chat__hide_chat_backup'));
    }

    public function test_it_runs_on_a_server_that_never_had_the_column_or_the_setting(): void
    {
        Schema::table('user_settings', function (Blueprint $table) {
            $table->dropColumn('hide_chat');
        });

        $this->migration()->up();

        $this->assertSame(0, DB::table('f_chat__hide_chat_backup')->count());
    }
}
