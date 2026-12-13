<?php

namespace Modules\AgencyApp\Tests\Feature\Roles;

use App\Models\Admin;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Modules\AgencyApp\Actions\ChangeAgencyAction;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The panel's "change agency" (ChangeAgencyAction) moves a host through the membership (Salim 11-15; owner 11-14, roles are separate):
 *  - the endpoint takes any row: a user in no agency is refused on the server, not by the hidden button alone, and nobody moves;
 *  - the owner of a live host agency stays a host in it: refused with the rule's words;
 *  - a host who owns a charge agency is a host like any other: he moves;
 *  - the label (users.type_user, is_host) follows his roles after the move;
 *  - the destination is a live host agency, whoever the actor is.
 */
final class ChangeAgencyActionRulesTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Cache::put('host_agency', 1);
        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'qa-move-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA MOVE', 'type' => 'employee', 'country_id' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insertOrIgnore(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs(Admin::find($adminId), 'admin');
    }

    private function user(array $columns = []): User
    {
        $user = User::factory()->create();
        DB::table('users')->where('id', $user->id)->update($columns + ['agency_id' => 0, 'is_host' => 0, 'type_user' => 0, 'is_bd' => 0]);

        return $user->fresh();
    }

    private function agency(int $owner, int $type = 1): int
    {
        Schema::disableForeignKeyConstraints();
        $id = (int) DB::table('agencies')->insertGetId([
            'name' => 'QA-MOVE-' . uniqid(), 'type' => $type, 'country_id' => 0, 'app_owner_id' => $owner ?: null, 'coins' => 0,
            'phone' => (string) random_int(10000000, 99999999), 'phone_code' => '+20', 'status' => 1, 'is_frozen' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        Schema::enableForeignKeyConstraints();

        return $id;
    }

    private function row(User $user): array
    {
        return array_map('intval', (array) DB::table('users')->where('id', $user->id)->first(['agency_id', 'type_user', 'is_host']));
    }

    private function move(User $user, int $to): void
    {
        (new ChangeAgencyAction())->handle($user, new Request(['agency_ids' => $to]));
    }

    private function assertRefused(string $message, callable $move): void
    {
        try {
            $move();
            $this->fail('moved: ' . $message);
        } catch (ValidationException $e) {
            $this->assertSame([$message], $e->errors()['error']);
        }
    }

    public function test_a_forged_request_for_a_user_in_no_agency_is_refused_and_he_is_not_moved(): void
    {
        $user = $this->user();
        $to = $this->agency($this->user()->id);

        // the panel's endpoint, posted for a row the button is not drawn on
        $response = $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->post('/admin/_handle_action_', [
            '_action' => 'Modules_AgencyApp_Actions_ChangeAgencyAction', '_model' => 'App_Models_User', '_key' => $user->id,
            '_token' => csrf_token(), 'agency_ids' => $to,
        ]);
        $this->assertFalse((bool) $response->json('status'), $response->getContent());
        $this->assertStringContainsString(__('agencyapp::api.user_must_be_in_agency'), (string) json_encode($response->json(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        $this->assertRefused(__('agencyapp::api.user_must_be_in_agency'), fn () => $this->move($user, $to));
        $this->assertSame(['agency_id' => 0, 'type_user' => 0, 'is_host' => 0], $this->row($user));
        $this->assertSame(0, DB::table('users_joined_agencies')->where('user_id', $user->id)->count());
    }

    public function test_the_owner_of_a_host_agency_is_refused_with_the_rules_words(): void
    {
        $owner = $this->user();
        $own = $this->agency($owner->id);
        DB::table('users')->where('id', $owner->id)->update(['agency_id' => $own, 'is_host' => 1, 'type_user' => 2]);
        $to = $this->agency($this->user()->id);

        $this->assertRefused(__('agencyapp::api.owner_stays_host_in_his_agency'), fn () => $this->move($owner->fresh(), $to));
        $this->assertSame(['agency_id' => $own, 'type_user' => 2, 'is_host' => 1], $this->row($owner), 'still a host in his own agency');
    }

    public function test_a_host_who_owns_a_charge_agency_moves_labelled_a_host(): void
    {
        $from = $this->agency($this->user()->id);
        $to = $this->agency($this->user()->id);
        // his label is the old charge agent's 3 (the old writers overwrote the host's 1)
        $host = $this->user(['agency_id' => $from, 'is_host' => 1, 'type_user' => 3]);
        $this->agency($host->id, 2);

        $this->move($host, $to);

        $this->assertSame(['agency_id' => $to, 'type_user' => 1, 'is_host' => 1], $this->row($host), 'moved, labelled a host (a host before a charge agency)');
    }

    public function test_the_label_follows_his_roles_after_the_move(): void
    {
        $from = $this->agency($this->user()->id);
        $to = $this->agency($this->user()->id);
        // a host left with an old label (the invitation's acceptance wrote none before agencies 1.7.68)
        $host = $this->user(['agency_id' => $from, 'is_host' => 0, 'type_user' => 0]);

        $this->move($host, $to);

        $this->assertSame(['agency_id' => $to, 'type_user' => 1, 'is_host' => 1], $this->row($host));
        $this->assertSame([$to], DB::table('users_joined_agencies')->where('user_id', $host->id)->whereNull('leave_date')->pluck('agency_id')->map(fn ($id) => (int) $id)->all(), 'his open history row is the new agency\'s');
    }

    public function test_the_destination_is_a_live_host_agency(): void
    {
        $from = $this->agency($this->user()->id);
        $host = $this->user(['agency_id' => $from, 'is_host' => 1, 'type_user' => 1]);
        $charge = $this->agency($this->user()->id, 2);

        $this->assertRefused(__('Agency not found'), fn () => $this->move($host, $charge));
        $this->assertRefused(__('Agency not found'), fn () => $this->move($host->fresh(), 0));
        $this->assertSame($from, $this->row($host)['agency_id']);
    }
}
