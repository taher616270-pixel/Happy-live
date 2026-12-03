<?php

declare(strict_types=1);

namespace Modules\Gifts\Tests\Feature;

use App\Models\User;
use App\Support\EffectSwitches;
use App\Support\UserSettingColumns;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The entrance effect and the waterfall are played by the gifts, and the app reads their switch from the effect-switches block of the user answer (`show_entrance`): a key that is
 * missing reads as OFF there. The store dropped the column on 11-07 and nobody gave it back, so the key left the answer and the effect closed for
 * everybody (the answer and the flip route belong to the feature that serves that block, not to the gifts). The gifts own the switch now (register + column + a follow-up migration that restores the choices saved in the store's backup).
 */
final class EntranceSwitchBelongsToTheGiftsTest extends TestCase
{
    use DatabaseTransactions;

    private const MIGRATION = 'Modules/Gifts/Database/Migrations/2026_11_15_110000_bring_back_the_entrance_switch_of_user_settings.php';

    private const BACKUP = 'f_mall__user_settings_entrance_backup_20261107';

    protected function setUp(): void
    {
        parent::setUp();
        // the store's copy table exists on a server that ran its drop; made here, before this test writes anything (a CREATE commits)
        if (! Schema::hasTable(self::BACKUP)) {
            DB::statement('CREATE TABLE `' . self::BACKUP . '` (`id` bigint unsigned PRIMARY KEY, `user_id` bigint unsigned NULL, `show_entrance` tinyint NULL)');
        }
    }

    private function stored(User $user): ?int
    {
        $v = DB::table('user_settings')->where('user_id', $user->id)->value('show_entrance');

        return $v === null ? null : (int) $v;
    }

    public function test_a_user_who_changed_nothing_has_the_entrance_switch_on(): void
    {
        $user = User::factory()->create();

        $this->assertSame(1, $this->stored($user), 'a new user starts with the entrance effect ON');
        $this->assertEquals(1, EffectSwitches::defaults()['show_entrance']);
        $this->assertEquals(1, EffectSwitches::defaults()['show_git']);
    }

    public function test_the_gifts_register_it_and_the_column_is_theirs(): void
    {
        $this->assertTrue(EffectSwitches::has('show_entrance'));
        $this->assertContains('show_entrance', UserSettingColumns::names('gifts'));
        $this->assertTrue(Schema::hasColumn('user_settings', 'show_entrance'));
    }

    public function test_the_follow_up_migration_restores_saved_choices_and_gives_everybody_else_on(): void
    {
        $off = User::factory()->create();
        $none = User::factory()->create();
        $nullChoice = User::factory()->create();
        $unknown = User::factory()->create();
        $offId = (int) DB::table('user_settings')->where('user_id', $off->id)->value('id');
        $nullId = (int) DB::table('user_settings')->where('user_id', $nullChoice->id)->value('id');
        $unknownId = (int) DB::table('user_settings')->where('user_id', $unknown->id)->value('id');
        // a row that is no longer at the default 1 (a value somebody else wrote since) is not the migration's to turn off, whatever the backup says
        DB::table('user_settings')->where('id', $unknownId)->update(['show_entrance' => null]);

        DB::table(self::BACKUP)->whereIn('id', [$offId, $nullId, $unknownId])->delete();
        DB::table(self::BACKUP)->insert([
            ['id' => $offId, 'user_id' => $off->id, 'show_entrance' => 0],
            ['id' => $nullId, 'user_id' => $nullChoice->id, 'show_entrance' => null],
            ['id' => $unknownId, 'user_id' => $unknown->id, 'show_entrance' => 0],
        ]);

        (require base_path(self::MIGRATION))->up();

        $value = fn (User $u) => (int) DB::table('user_settings')->where('user_id', $u->id)->value('show_entrance');
        $this->assertSame(0, $value($off), 'a saved 0 is put back');
        $this->assertSame(1, $value($none), 'a user who is not in the backup is ON');
        $this->assertSame(1, $value($nullChoice), 'a saved NULL was never a choice');
        $this->assertNull(DB::table('user_settings')->where('user_id', $unknown->id)->value('show_entrance'), 'only a row still at the default 1 is restored');
    }
}
