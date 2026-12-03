<?php

namespace Modules\Banners\Tests\Feature\Country;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Hesham's IDOR spec (11-12): the country whose carousel the portal shows or changes is the one the scope port gives the signed-in
 * account (accountScope()['area_ids'], the first positive id), never the account's own column alone and never anything of the request.
 * A country's assistant works in its manager's country; an account with no country (a manager that is gone) reaches nothing.
 */
class CountryCarouselCountryIsTheAccountsTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private int $a;
    private int $b;
    private int $bannerA;
    private int $bannerB;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        $country = fn (string $n) => (int) DB::table('countries')->insertGetId(['name' => $n . uniqid(), 'e_name' => $n . uniqid(), 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->a = $country('QA-CCA-A-');
        $this->b = $country('QA-CCA-B-');
        $this->bannerA = $this->banner($this->a, 'qa/cca-a-' . uniqid() . '.png');
        $this->bannerB = $this->banner($this->b, 'qa/cca-b-' . uniqid() . '.png');
    }

    private function banner(int $country, string $img): int
    {
        $id = (int) DB::table('home_carousels')->insertGetId(['img' => $img, 'enable' => 1, 'sort' => 1, 'type' => '0', 'input' => 0, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('banner_country')->insert(['home_carousel_id' => $id, 'country_id' => $country]);

        return $id;
    }

    private function img(int $banner): string
    {
        return (string) DB::table('home_carousels')->where('id', $banner)->value('img');
    }

    /** a country manager of $country and its assistant, the assistant's own column saying $assistantColumn (what it was made with) */
    private function team(int $country, int $assistantColumn): array
    {
        $row = fn (string $type, int $parent, int $column) => (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-cca-' . $type . '-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA CCA ' . $type, 'type' => $type,
            'country_id' => $column, 'parent_id' => $parent ?: null, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $manager = $row('country', 0, $country);
        $assistant = $row('sub_country', $manager, $assistantColumn);
        $role = $this->adminRoleId('qa-cca-' . uniqid(), ['type' => 'country']);
        foreach ([$manager, $assistant] as $id) {
            DB::table('admin_role_users')->insert(['role_id' => $role, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        }
        foreach (['browse-banner', 'show-banner', 'create-banner', 'edit-banner', 'delete-banner', 'action-switch-banner'] as $slug) {
            $pid = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?? DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_role_permissions')->insertOrIgnore(['role_id' => $role, 'permission_id' => $pid]);
        }
        Admin::flushAllCachedPermissions();

        return [$manager, $assistant];
    }

    private function as(Admin $who)
    {
        \App\Listeners\ResetLaravelAdminStateBeforeOctaneRequest::reset($this->app);
        $this->app['auth']->forgetGuards();
        $this->actingAs($who, 'admin');

        return $this;
    }

    private function edit(Admin $who, int $banner, string $query = ''): int
    {
        return $this->as($who)->get("/country/home-carousel/{$banner}/edit{$query}")->getStatusCode();
    }

    private function list(Admin $who, string $query = ''): string
    {
        return (string) $this->as($who)->get('/country/home-carousel' . $query)->getContent();
    }

    /** the request cannot name the country: a manager of A posting B's id as a query or a body field still gets A's carousel and B's is closed to it */
    public function test_the_request_cannot_name_the_country(): void
    {
        [$manager] = $this->team($this->a, $this->a);
        $who = Admin::findOrFail($manager);

        $this->assertSame(200, $this->edit($who, $this->bannerA), 'the control: the manager edits its own country\'s banner');
        $this->assertSame(404, $this->edit($who, $this->bannerB, "?country_id={$this->b}"), 'the query named B');

        $grid = $this->list($who, "?country_id={$this->b}");
        $this->assertStringContainsString(basename($this->img($this->bannerA)), $grid, 'the control: its own banner is listed');
        $this->assertStringNotContainsString(basename($this->img($this->bannerB)), $grid, 'B\'s banner is listed to the manager of A');

        $before = (array) DB::table('home_carousels')->where('id', $this->bannerB)->first();
        $this->as($who)->json('PUT', "/country/home-carousel/{$this->bannerB}", ['country_id' => $this->b, 'sort' => 77, 'type' => 'normal', 'form' => 1, 'input' => 1]);
        $this->as($who)->deleteJson("/country/home-carousel/{$this->bannerB}?country_id={$this->b}", ['country_id' => $this->b]);
        $this->assertSame($before, (array) DB::table('home_carousels')->where('id', $this->bannerB)->first(), 'B\'s banner was changed or deleted by the manager of A');
    }

    /** RED on the parent: the assistant read its own column (B, what it was made with) and worked in B */
    public function test_an_assistant_works_in_its_managers_country(): void
    {
        [, $assistant] = $this->team($this->a, $this->b);
        $who = Admin::findOrFail($assistant);

        $this->assertSame(200, $this->edit($who, $this->bannerA), 'the assistant cannot reach its manager\'s country banner');
        $this->assertSame(404, $this->edit($who, $this->bannerB), 'the assistant reaches the banner of its own stale column');

        $grid = $this->list($who);
        $this->assertStringContainsString(basename($this->img($this->bannerA)), $grid);
        $this->assertStringNotContainsString(basename($this->img($this->bannerB)), $grid);

        $this->as($who)->deleteJson("/country/home-carousel/{$this->bannerB}");
        $this->assertNotNull(DB::table('home_carousels')->where('id', $this->bannerB)->first(), 'the assistant deleted a banner of the country it does not work in');
    }

    /** RED on the parent: a manager that moved to B (an assistant keeps the column A) - the assistant follows, and so does a manager whose column is stale */
    public function test_a_moved_manager_and_its_assistant_see_the_new_country_only(): void
    {
        [$manager, $assistant] = $this->team($this->a, $this->a);
        DB::table('admin_users')->where('id', $manager)->update(['country_id' => $this->b]);

        $who = Admin::findOrFail($assistant);
        $this->assertSame(200, $this->edit($who, $this->bannerB), 'the assistant does not follow its moved manager');
        $this->assertSame(404, $this->edit($who, $this->bannerA), 'the assistant still reaches the old country\'s banner');
        $this->assertSame(200, $this->edit(Admin::findOrFail($manager), $this->bannerB), 'the control: the moved manager itself');
        $this->assertSame(404, $this->edit(Admin::findOrFail($manager), $this->bannerA), 'the moved manager still reaches the old banner');
    }

    /** RED on the parent: a deleted manager (and its assistant, which has no manager any more) reach nothing, and see no data */
    public function test_a_deleted_manager_and_its_assistant_reach_nothing(): void
    {
        [$manager, $assistant] = $this->team($this->a, $this->a);
        $assistantAdmin = Admin::findOrFail($assistant);
        $managerAdmin = Admin::findOrFail($manager);
        $this->assertSame(200, $this->edit($assistantAdmin, $this->bannerA), 'the control: before the manager is deleted');

        DB::table('admin_users')->where('id', $manager)->update(['deleted_at' => now()]);

        foreach ([$assistantAdmin, $managerAdmin] as $who) {
            $this->assertContains($this->edit($who, $this->bannerA), [403, 404], 'a banner of the old country is reached');
            $this->assertContains($this->edit($who, $this->bannerB), [403, 404], 'a banner of another country is reached');
            $grid = $this->list($who);
            $this->assertStringNotContainsString(basename($this->img($this->bannerA)), $grid, 'the old country\'s banner is listed');
            $this->assertStringNotContainsString(basename($this->img($this->bannerB)), $grid, 'a foreign banner is listed');
        }
    }

    /** a banner of another country is not shown (detail, not only edit): the mutant that drops the check from detail() lives without this */
    public function test_the_show_page_of_a_foreign_banner_is_closed(): void
    {
        [$manager] = $this->team($this->a, $this->a);

        $this->assertSame(404, $this->as(Admin::findOrFail($manager))->get("/country/home-carousel/{$this->bannerB}")->getStatusCode());
    }

    /** the show page of the account's own banner is an ordinary response (no exit of the request), and it is shown once */
    public function test_the_show_page_of_an_own_banner_is_an_ordinary_response(): void
    {
        [$manager, $assistant] = $this->team($this->a, $this->b);

        foreach ([$manager, $assistant] as $id) {
            $response = $this->as(Admin::findOrFail($id))->get("/country/home-carousel/{$this->bannerA}");
            $this->assertSame(200, $response->getStatusCode());
            $this->assertStringContainsString(e(trans('HomeCarousel')), (string) $response->getContent());
        }
    }

    /** an account with no country (its manager is gone) makes no banner, and nothing is written under country 0 */
    public function test_a_countryless_account_creates_nothing(): void
    {
        [$manager, $assistant] = $this->team($this->a, $this->a);
        DB::table('admin_users')->where('id', $manager)->update(['deleted_at' => now()]);
        $banners = DB::table('home_carousels')->count();
        $rows = DB::table('banner_country')->where('country_id', 0)->count();

        $post = ['img' => \Illuminate\Http\UploadedFile::fake()->image('x.png'), 'sort' => 1, 'type' => 'normal', 'form' => 1, 'input' => 1, 'enable' => 'on'];
        $status = $this->as(Admin::findOrFail($assistant))->post('/country/home-carousel', $post)->getStatusCode();

        $this->assertContains($status, [403, 404]);
        $this->assertSame($banners, DB::table('home_carousels')->count(), 'a countryless account created a banner');
        $this->assertSame($rows, DB::table('banner_country')->where('country_id', 0)->count(), 'a banner was given country 0');
    }

    /** the accounts with no country do not share "country 0": a banner of country 0 is shown, listed, changed and deleted to none of them */
    public function test_the_country_zero_is_nobodys(): void
    {
        $orphan = $this->banner(0, 'qa/cca-orphan-' . uniqid() . '.png');
        [$manager, $assistant] = $this->team($this->a, $this->a);
        DB::table('admin_users')->where('id', $manager)->update(['deleted_at' => now()]);
        $who = Admin::findOrFail($assistant);

        $this->assertContains($this->edit($who, $orphan), [403, 404], 'edit');
        $this->assertContains($this->as($who)->get("/country/home-carousel/{$orphan}")->getStatusCode(), [403, 404], 'show');
        $this->assertContains($this->as($who)->get('/country/home-carousel')->getStatusCode(), [403, 404], 'index');
        $this->assertStringNotContainsString(basename($this->img($orphan)), $this->list($who), 'the list');
        $before = (array) DB::table('home_carousels')->where('id', $orphan)->first();
        $this->assertContains($this->as($who)->json('PUT', "/country/home-carousel/{$orphan}", ['sort' => 77, 'type' => 'normal', 'form' => 1, 'input' => 1])->getStatusCode(), [403, 404], 'update');
        $this->assertContains($this->as($who)->deleteJson("/country/home-carousel/{$orphan}")->getStatusCode(), [403, 404], 'destroy');
        $this->assertSame($before, (array) DB::table('home_carousels')->where('id', $orphan)->first(), 'the country 0 banner was changed or deleted');
    }
}
