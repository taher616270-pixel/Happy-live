<?php

namespace Modules\Invitation\Tests\Feature;

use Modules\Invitation\Admin\Actions\InviteSwitchAction;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class InviteSwitchActionHandleTest extends TestCase
{
    use DatabaseTransactions;

    private function user(): User
    {
        return User::factory()->create(['notification_id' => null]);
    }

    public function test_a_user_without_a_settings_row_gets_a_clean_refusal_not_a_crash(): void
    {
        $u = $this->user();
        DB::table('user_settings')->where('user_id', $u->id)->delete();
        $u = User::find($u->id);
        $this->assertNull($u->userSetting);

        $res = (new InviteSwitchAction())->handle($u);

        $plugin = $res->getPlugin();
        $this->assertSame('error', (fn () => $this->type)->call($plugin), 'a refusal, not a success toast');
        $this->assertSame(0, DB::table('user_settings')->where('user_id', $u->id)->count(), 'a refusal creates nothing');
    }

    public function test_the_switch_still_toggles_the_flag(): void
    {
        $u = $this->user();
        DB::table('user_settings')->updateOrInsert(['user_id' => $u->id], ['show_invite_code' => 1]);
        $u = User::find($u->id);

        (new InviteSwitchAction())->handle($u);
        $this->assertSame(0, (int) DB::table('user_settings')->where('user_id', $u->id)->value('show_invite_code'));

        (new InviteSwitchAction())->handle(User::find($u->id));
        $this->assertSame(1, (int) DB::table('user_settings')->where('user_id', $u->id)->value('show_invite_code'));
    }
}
