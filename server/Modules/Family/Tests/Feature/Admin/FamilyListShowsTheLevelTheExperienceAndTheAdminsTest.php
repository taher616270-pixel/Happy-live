<?php

namespace Modules\Family\Tests\Feature\Admin;

use App\Models\Admin;
use App\Models\Language;
use Encore\Admin\Facades\Admin as AdminFacade;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Family\Entities\Family;
use Modules\Family\Entities\FamilyUser;
use Modules\Family\Tests\Support\BaseFactoryColumns;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The Families list of the panel shows, for each family, the level it reached, the experience of that level and "admins / the most it may have".
 * The three are worked out from the family levels, not stored on the family: the list showed the first two empty and the third as "3/".
 */
class FamilyListShowsTheLevelTheExperienceAndTheAdminsTest extends TestCase
{
    use BaseFactoryColumns;
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private function user(string $tag): int
    {
        return DB::table('users')->insertGetId([
            'name' => 'QA-list-' . $tag, 'uid' => (string) random_int(10000000, 99999999), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function signInAsAdministrator(): void
    {
        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'family-list-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'Family list',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['user_id' => $adminId, 'role_id' => $this->adminRoleId('administrator'), 'created_at' => now(), 'updated_at' => now()]);
        Auth::shouldUse('admin');
        AdminFacade::guard()->login(Admin::find($adminId));
        Admin::flushAllCachedPermissions();
    }

    public function test_the_list_shows_the_level_its_experience_and_admins_over_the_most_allowed(): void
    {
        // a level above every level already there, so it is the one this family reached
        $exp = (int) DB::table('family_levels')->max('exp') + 7919;
        $name = 'lvl-' . uniqid();
        DB::table('family_levels')->insert(['name' => $name, 'img' => 'x', 'exp' => $exp, 'members' => 40, 'admins' => 7, 'created_at' => now(), 'updated_at' => now()]);
        Cache::flush();
        $owner = $this->user('owner');
        $family = Family::query()->create(['name' => 'list-' . uniqid(), 'introduce' => 'x', 'notice' => 'y', 'user_id' => $owner, 'num' => 20, 'image' => '', 'total_diamond' => $exp + 1]);
        FamilyUser::query()->create(['user_id' => $owner, 'family_id' => $family->id, 'user_type' => 2, 'status' => 1]);
        foreach (['a', 'b', 'c'] as $tag) {
            FamilyUser::query()->create(['user_id' => $this->user($tag), 'family_id' => $family->id, 'user_type' => 1, 'status' => 1]);
        }
        $this->signInAsAdministrator();

        $html = $this->get('/admin/families')->assertOk()->assertSee($family->name)->getContent();

        $this->assertStringContainsString($name, $html, 'the level the family reached');
        $this->assertMatchesRegularExpression('/>\s*' . $exp . '\s*</', $html, 'the experience of that level');
        $this->assertMatchesRegularExpression('#>\s*3/7\s*<#', $html, 'three admins of the seven the level allows');
    }

    public function test_a_level_name_is_shown_as_text(): void
    {
        $exp = (int) DB::table('family_levels')->max('exp') + 7919;
        DB::table('family_levels')->insert(['name' => '<b>bold</b>', 'img' => 'x', 'exp' => $exp, 'members' => 40, 'admins' => 7, 'created_at' => now(), 'updated_at' => now()]);
        Cache::flush();
        $owner = $this->user('owner');
        $family = Family::query()->create(['name' => 'list-' . uniqid(), 'introduce' => 'x', 'notice' => 'y', 'user_id' => $owner, 'num' => 20, 'image' => '', 'total_diamond' => $exp]);
        FamilyUser::query()->create(['user_id' => $owner, 'family_id' => $family->id, 'user_type' => 2, 'status' => 1]);
        $this->signInAsAdministrator();

        $html = $this->get('/admin/families')->assertOk()->getContent();

        $this->assertStringContainsString('&lt;b&gt;bold&lt;/b&gt;', $html);
        $this->assertStringNotContainsString('<b>bold</b>', $html);
    }

    private int $lookups = 0;

    private bool $listening = false;

    /** @return int the queries on translation_values one request of the Families list makes, in the panel's other language */
    private function translationLookupsOfTheList(): int
    {
        Cache::flush();
        if (! $this->listening) {
            DB::listen(function ($query): void {
                if (str_contains($query->sql, 'translation_values')) {
                    $this->lookups++;
                }
            });
            $this->listening = true;
        }
        $this->lookups = 0;
        $this->get('/admin/families?locale=ar')->assertOk();

        return $this->lookups;
    }

    public function test_the_level_names_cost_one_lookup_for_the_page_not_one_per_family(): void
    {
        DB::table('languages')->delete();
        foreach (['en', 'ar'] as $code) {
            DB::table('languages')->insert([
                'code' => $code, 'name' => $code, 'native_name' => $code, 'direction' => $code === 'ar' ? 'RTL' : 'LTR',
                'is_enabled' => 1, 'is_default' => $code === 'en' ? 1 : 0, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        Language::flushRegistry();
        DB::table('family_user')->delete();
        DB::table('families')->delete();
        $top = (int) DB::table('family_levels')->max('exp');
        $owner = $this->user('owner');
        $family = function (int $exp) use ($owner): void {
            $name = 'lvl-' . uniqid();
            DB::table('family_levels')->insert(['name' => $name, 'img' => 'x', 'exp' => $exp, 'members' => 40, 'admins' => 7, 'created_at' => now(), 'updated_at' => now()]);
            $id = Family::query()->create(['name' => 'list-' . uniqid(), 'introduce' => 'x', 'notice' => 'y', 'user_id' => $owner, 'num' => 20, 'image' => '', 'total_diamond' => $exp])->id;
            FamilyUser::query()->create(['user_id' => $owner, 'family_id' => $id, 'user_type' => 2, 'status' => 1]);
        };
        $this->signInAsAdministrator();

        $family($top + 100);
        // the first request of the test also loads the panel's own texts (ar, then en) once for the whole process: it is not counted
        $this->translationLookupsOfTheList();
        $one = $this->translationLookupsOfTheList();
        $family($top + 200);
        $family($top + 300);
        $three = $this->translationLookupsOfTheList();

        $this->assertSame($one, $three, 'three families on three levels cost the lookups of one');
    }
}
