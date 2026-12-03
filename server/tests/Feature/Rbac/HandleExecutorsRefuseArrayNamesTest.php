<?php

namespace Tests\Feature\Rbac;

use App\Admin\Support\HandleActionRegistry;
use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\Feature\Rbac\Fixtures\ProbeRenderable;
use Tests\TestCase;

/**
 * The panel's shared executors name the class they run with a request parameter: _handle_selectable_?selectable=, _handle_renderable_?renderable=&key=,
 * _handle_form_ with _form_. `selectable[]=x` reached the controller as an array, and writing it as the class name is a PHP warning that the framework
 * raises as an exception: a 500 from a request any signed-in staff account can send, before the allow list had a say. _handle_action_ has refused such a
 * parameter from the start (HandleActionPolicy::allScalar); the three others now do the same, with the same 403.
 *
 * Every request sends X-Requested-With: a laravel-admin denial otherwise exit()s and kills the PHPUnit process.
 */
class HandleExecutorsRefuseArrayNamesTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private const PROBE = 'Tests_Feature_Rbac_Fixtures_ProbeRenderable';

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->fail('needs the MySQL admin schema, but the test DB is not MySQL.');
        }

        foreach (['admin_users', 'admin_roles', 'admin_role_users', 'admin_permissions'] as $table) {
            if (! Schema::hasTable($table)) {
                $this->fail("required table {$table} is missing in the test DB: migrate it (DB_DATABASE=<db> APP_ENV=testing php artisan migrate --force).");
            }
        }

        Cache::flush();
    }

    protected function tearDown(): void
    {
        HandleActionRegistry::flush();
        parent::tearDown();
    }

    private function platformAdmin(): Admin
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'arraynames_' . uniqid(), 'password' => bcrypt('x'), 'name' => 'array names', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert([
            'role_id' => $this->adminRoleId('administrator', ['name' => 'Administrator']),
            'user_id' => $id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return Admin::findOrFail($id);
    }

    private function fetch(string $url)
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($this->platformAdmin(), 'admin')->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->get($url);
    }

    private function registerTheProbe(): void
    {
        HandleActionRegistry::register('array_names_probe', ['renderables' => [ProbeRenderable::class => ['array-names-probe']]]);
    }

    public function test_a_selectable_named_as_an_array_is_refused_not_a_500(): void
    {
        foreach (['selectable[]=x', 'selectable[a]=b', 'selectable[][]=1', 'selectable[]=x&selectable[]=y'] as $query) {
            $this->fetch('/admin/_handle_selectable_?' . $query)->assertForbidden();
        }
    }

    public function test_a_selectable_named_as_text_is_still_decided_by_the_allow_list(): void
    {
        // not an array: the same refusal as before, for a class no screen lists - even for a platform admin
        $this->fetch('/admin/_handle_selectable_?selectable=App_Selectables_NoScreenRendersThis')->assertForbidden();
        $this->fetch('/admin/_handle_selectable_?selectable=')->assertForbidden();
    }

    public function test_a_renderable_or_its_key_given_as_an_array_is_refused_not_a_500(): void
    {
        $this->registerTheProbe();

        $this->fetch('/admin/_handle_renderable_?renderable[]=x')->assertForbidden();
        $this->fetch('/admin/_handle_renderable_?renderable[a]=b')->assertForbidden();
        // a class the screens list, but a key that is not one value
        $this->fetch('/admin/_handle_renderable_?renderable=' . self::PROBE . '&key[]=1')->assertForbidden();
        $this->fetch('/admin/_handle_renderable_?renderable=' . self::PROBE . '&key[a]=1&key[b]=2')->assertForbidden();
    }

    public function test_a_renderable_a_screen_lists_is_still_served_for_a_plain_key(): void
    {
        $this->registerTheProbe();

        $this->assertSame('probe:7', $this->fetch('/admin/_handle_renderable_?renderable=' . self::PROBE . '&key=7')->assertOk()->getContent());
        $this->fetch('/admin/_handle_renderable_?renderable=App_Admin_Extensions_Modals_NoScreenOpensThis&key=7')->assertForbidden();
    }

    public function test_a_widget_form_named_as_an_array_is_refused_not_a_500(): void
    {
        foreach ([['_form_' => ['x']], ['_form_' => ['a' => 'b']], ['_form_' => [['x']]]] as $body) {
            $this->app['auth']->forgetGuards();

            $this->actingAs($this->platformAdmin(), 'admin')->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
                ->post('/admin/_handle_form_', $body)
                ->assertForbidden();
        }
    }
}
