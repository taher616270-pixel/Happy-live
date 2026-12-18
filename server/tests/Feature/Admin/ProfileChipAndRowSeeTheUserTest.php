<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Admin\Support\PanelSlots;
use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The admin's user page asks a chip's and a row's visible() about the person whose page it is (as it does for an action), so a figure such as
 * the dollar chip (shown for a host, an agent or a BD only) can decide from the user.
 */
final class ProfileChipAndRowSeeTheUserTest extends TestCase
{
    use ProvisionsAdminRbac, DatabaseTransactions;

    protected function tearDown(): void
    {
        PanelSlots::forget('profile.chip', 'qa_seeuser_chip');
        PanelSlots::forget('profile.row', 'qa_seeuser_row');
        parent::tearDown();
    }

    private function person(string $name): int
    {
        return (int) DB::table('users')->insertGetId([
            'name' => $name, 'email' => 'qa-su-' . uniqid() . '@example.test', 'uid' => '77' . random_int(100000, 999999),
            'created_at' => now(), 'updated_at' => now(), 'lan' => 'en',
        ]);
    }

    private function page(int $id): string
    {
        $adminId = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-su-a-' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'name' => 'QA',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();

        return $this->actingAs(Admin::findOrFail($adminId), 'admin')->get('/admin/users/' . $id)->assertOk()->getContent();
    }

    public function test_a_chip_and_a_row_decide_their_visibility_from_the_user_whose_page_it_is(): void
    {
        PanelSlots::register('profile.chip', 'qa_seeuser_chip', 'qa_seeuser', [
            'label' => 'QA dollar chip', 'value' => fn ($u) => 'dollar-' . $u->id, 'visible' => fn ($u) => $u->name === 'Zed Host',
        ]);
        PanelSlots::register('profile.row', 'qa_seeuser_row', 'qa_seeuser', [
            'label' => 'QA dollar row', 'html' => fn () => 'row-body', 'visible' => fn ($u) => $u->name === 'Zed Host',
        ]);
        $host = $this->person('Zed Host');
        $plain = $this->person('Zed Plain');

        $shown = $this->page($host);
        $this->assertStringContainsString('dollar-' . $host, $shown, 'the chip of a host is drawn');
        $this->assertStringContainsString('QA dollar row', $shown, 'the row of a host is drawn');

        $hidden = $this->page($plain);
        $this->assertStringNotContainsString('dollar-' . $plain, $hidden, 'a plain user has no dollar chip');
        $this->assertStringNotContainsString('QA dollar row', $hidden);
    }
}
