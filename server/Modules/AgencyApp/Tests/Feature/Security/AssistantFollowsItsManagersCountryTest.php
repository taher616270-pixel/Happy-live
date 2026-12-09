<?php

namespace Modules\AgencyApp\Tests\Feature\Security;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Ziad's R5 (11-12, Hesham's spec): a country's assistant (sub_country) carries a country_id of its own, written when it was made. The
 * country it works in is its manager's, through the scope port (AdminRecordScope::lookupAccount - none at all when the manager is gone).
 * The hosts form stamped the assistant's own column on every save, and the agencies picker listed the agencies of that column: an
 * assistant whose manager moved to another country moved hosts back into the old one, and one whose manager was deleted still picked
 * the old country's agencies.
 */
class AssistantFollowsItsManagersCountryTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private int $old;
    private int $new;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        Cache::put('host_agency', 1);
        $country = fn (string $n) => (int) DB::table('countries')->insertGetId(['name' => $n . uniqid(), 'e_name' => $n . uniqid(), 'status' => '1', 'created_at' => now(), 'updated_at' => now()]);
        $this->old = $country('QA-AFM-OLD-');
        $this->new = $country('QA-AFM-NEW-');
    }

    /** a country manager of $country and its assistant, which was made while the manager was in $country (its own column says so) */
    private function team(int $country): array
    {
        $row = fn (string $type, int $parent) => (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-afm-' . $type . '-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA AFM ' . $type, 'type' => $type,
            'country_id' => $country, 'parent_id' => $parent ?: null, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $manager = $row('country', 0);
        $assistant = $row('sub_country', $manager);
        foreach ([$manager, $assistant] as $id) {
            DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
            $pid = DB::table('admin_permissions')->insertGetId(['name' => 'All ' . uniqid(), 'slug' => '*-' . uniqid(), 'http_method' => '', 'http_path' => '*', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_user_permissions')->insert(['user_id' => $id, 'permission_id' => $pid, 'created_at' => now(), 'updated_at' => now()]);
        }
        Admin::flushAllCachedPermissions();

        return [$manager, $assistant];
    }

    /** RED on the parent: the save stamped the assistant's own country_id (the old one) on a host of the manager's new country */
    public function test_a_host_saved_by_the_assistant_stays_in_its_managers_country(): void
    {
        [$manager, $assistant] = $this->team($this->old);
        DB::table('admin_users')->where('id', $manager)->update(['country_id' => $this->new]);
        $host = (int) DB::table('users')->insertGetId(['name' => 'QA-AFM-HOST', 'uid' => (string) random_int(10000000, 99999999), 'country_id' => $this->new, 'is_host' => 1, 'type_user' => 1, 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs(Admin::findOrFail($assistant), 'admin')
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->put("/country/ag/users/{$host}", ['name' => 'QA-AFM-HOST-SAVED', 'country_id' => $this->old, '_method' => 'PUT']);

        $row = DB::table('users')->where('id', $host)->first(['name', 'country_id']);
        $this->assertSame('QA-AFM-HOST-SAVED', $row->name, 'the control: the assistant reaches the host of its manager\'s country and saves it');
        $this->assertSame($this->new, (int) $row->country_id, 'the host was moved into the assistant\'s old country');
    }

    /** RED on the parent: the agencies picker listed the old country's agencies to the assistant of a deleted manager */
    public function test_the_agencies_picker_follows_the_manager_and_is_empty_without_one(): void
    {
        [$manager, $assistant] = $this->team($this->old);
        DB::table('agencies')->insert(['name' => 'QA-AFM-AGENCY', 'type' => 1, 'country_id' => $this->old, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $picker = function () use ($assistant): string {
            $this->actingAs(Admin::findOrFail($assistant), 'admin');
            \Encore\Admin\Facades\Admin::guard()->setUser(Admin::findOrFail($assistant));

            return (string) (new \Modules\AgencyApp\Selectables\Agencies())->render();
        };

        $this->assertStringContainsString('QA-AFM-AGENCY', $picker(), 'the control: a live manager\'s assistant picks the agencies of its country');

        // the manager moved: the assistant picks the new country's agencies and no longer the old one's (Karam's N2: the deleted manager alone
        // let a picker that reads the assistant's own column pass)
        DB::table('agencies')->insert(['name' => 'QA-AFM-AGENCY-NEW', 'type' => 1, 'country_id' => $this->new, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_users')->where('id', $manager)->update(['country_id' => $this->new]);
        $moved = $picker();
        $this->assertStringContainsString('QA-AFM-AGENCY-NEW', $moved, 'the assistant of a moved manager does not pick the new country\'s agencies');
        $this->assertDoesNotMatchRegularExpression('/QA-AFM-AGENCY(?!-NEW)/', $moved, 'the assistant of a moved manager still picks the old country\'s agencies');

        DB::table('admin_users')->where('id', $manager)->update(['deleted_at' => now()]);
        $this->assertStringNotContainsString('QA-AFM-AGENCY', $picker(), 'the assistant of a deleted manager picked the old country\'s agencies');
    }
}
