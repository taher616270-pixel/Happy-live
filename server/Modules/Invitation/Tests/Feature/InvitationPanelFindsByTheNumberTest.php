<?php

declare(strict_types=1);

namespace Modules\Invitation\Tests\Feature;

use App\Models\Admin as AdminAccount;
use App\Models\AppFeature;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The invitation pages of the panel name a person by the number the base shows for him (the ID; with the public-number add-on its number too) and
 * find him by it: the search box of the inviters' list and of the invitees' list, and the card of an invited user.
 *
 * users.uid is the public-number add-on's column. On a server without that add-on it is empty, and a search that compared the typed number with
 * the column alone found nobody (the same reason the redeem of a typed code went through the base's lookup); the card printed a literal "UID: "
 * before a number that was the ID. The users of these tests are made with no public number: that is the server the test describes.
 */
final class InvitationPanelFindsByTheNumberTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private function actAsAdmin(): void
    {
        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'heba-find-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'F', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId('administrator');
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        $permissionId = DB::table('admin_permissions')->insertGetId([
            'name' => 'All permission ' . uniqid(), 'slug' => '*-' . uniqid(), 'http_method' => '', 'http_path' => '*',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs(AdminAccount::find($adminId), 'admin');

        AppFeature::query()->updateOrCreate(['slug' => 'invite_code'], ['name' => 'invite_code', 'status' => 1]);
        Cache::forget('app_feature_status_invite_code');
    }

    /** @return list<User> the inviter, then the people he invited (in the order of $inviteeNames) */
    private function inviterWith(string $inviterName, array $inviteeNames): array
    {
        $people = [User::factory()->create(['notification_id' => null, 'name' => $inviterName])];
        foreach ($inviteeNames as $name) {
            $invitee = User::factory()->create(['notification_id' => null, 'name' => $name]);
            DB::table('user_code_invitations')->insert([
                'user_id' => $people[0]->id, 'invited_id' => $invitee->id, 'invited_charge' => 0, 'user_percentage' => 0,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $people[] = $invitee;
        }

        return $people;
    }

    /** the name of the search box of the grid a page draws: laravel-admin names a filter input after a hash of its closure's place in the file */
    private function searchBoxOf(string $uri): string
    {
        $html = $this->get($uri)->assertOk()->getContent();
        $this->assertSame(1, preg_match('/<input[^>]*placeholder="[^"]*"[^>]*name="([0-9a-f]{32})"/', $html, $found), 'the page has the search box of its grid');

        return $found[1];
    }

    public function test_the_inviters_list_finds_an_inviter_by_his_id(): void
    {
        $this->actAsAdmin();
        [$wanted] = $this->inviterWith('Heba Wanted Inviter', ['Heba Wanted Friend']);
        $this->inviterWith('Heba Other Inviter', ['Heba Other Friend']);
        $box = $this->searchBoxOf('/admin/parent-users');

        $page = $this->get('/admin/parent-users?' . $box . '=' . $wanted->id);

        $page->assertOk();
        $page->assertSee('Heba Wanted Inviter');
        $page->assertDontSee('Heba Other Inviter');
    }

    public function test_the_invitees_list_finds_an_invitee_by_his_id(): void
    {
        $this->actAsAdmin();
        [$inviter, $first] = $this->inviterWith('Heba Boss', ['Heba Invitee One', 'Heba Invitee Two']);
        $uri = '/admin/parent-users?name=users&ids=' . $inviter->id;
        $box = $this->searchBoxOf($uri);

        $page = $this->get($uri . '&' . $box . '=' . $first->id);

        $page->assertOk();
        $page->assertSee('Heba Invitee One');
        $page->assertDontSee('Heba Invitee Two');
    }

    public function test_a_number_nobody_has_finds_nobody(): void
    {
        $this->actAsAdmin();
        [$inviter] = $this->inviterWith('Heba Lonely Inviter', ['Heba Lonely Friend']);
        $box = $this->searchBoxOf('/admin/parent-users');

        $page = $this->get('/admin/parent-users?' . $box . '=' . ($inviter->id + 900000000));

        $page->assertOk();
        $page->assertDontSee('Heba Lonely Inviter');
    }

    public function test_the_card_of_an_invited_user_holds_his_id_in_the_id_row_of_the_profile_head(): void
    {
        $this->actAsAdmin();
        [, $invitee] = $this->inviterWith('Heba Card Inviter', ['Heba Card Invitee']);

        $page = $this->get('/admin/parent-users?name=operations&useer_operation_id=' . $invitee->id);

        $page->assertOk();
        $page->assertSee('Heba Card Invitee');
        $page->assertSee('pnl-ident__row--id', false);
        $page->assertSee('<bdi dir="ltr" class="pnl-num">' . $invitee->id . '</bdi>', false);
        // the head draws a second row for the uid itself while the uid add-on is on; the ID row is the one that must hold the id
        $this->assertMatchesRegularExpression('#<div class="pnl-ident__row pnl-ident__row--id">(?:(?!</div>).)*<bdi dir="ltr" class="pnl-num">' . $invitee->id . '</bdi>#s', $page->getContent(), 'the id is inside the ID: row itself');
    }
}
