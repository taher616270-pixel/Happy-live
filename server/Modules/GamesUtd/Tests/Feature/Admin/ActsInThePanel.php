<?php

namespace Modules\GamesUtd\Tests\Feature\Admin;

use App\Models\Admin;
use Encore\Admin\Facades\Admin as AdminFacade;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\ProvisionsAdminRbac;

/** What the two classes of these tests share. */
trait ActsInThePanel
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;
    use \Modules\GamesUtd\Tests\Support\RequiresFeatures;

    protected function setUp(): void
    {
        parent::setUp();
        // A fresh install leaves these switches closed, and the panel then refuses their screens.
        \App\Models\AppFeature::query()->updateOrCreate(['slug' => 'gifts'], ['status' => 1, 'name' => 'gifts']);
        \Illuminate\Support\Facades\Cache::forget('app_feature_status_gifts');
        // The agencies' create screens answer 403 while the cached host-agency switch is not '1'.
        \Illuminate\Support\Facades\Cache::put('host_agency', 1);

        DB::table('admin_users')->where('type', 'bd')->where('default', 1)->update(['default' => 0]);
    }

    private function login(string $type, array $attrs = []): int
    {
        $id = DB::table('admin_users')->insertGetId(array_merge([
            'email' => 'scan-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'Scan account', 'type' => $type,
            'created_at' => now(), 'updated_at' => now(),
        ], $attrs));
        DB::table('admin_role_users')->insert([
            'role_id' => $this->adminRoleId('administrator'), 'user_id' => $id,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        \Illuminate\Support\Facades\Auth::shouldUse('admin');
        AdminFacade::guard()->login(Admin::find($id));

        return $id;
    }

    private function postStore(string $uri, array $data, callable $store)
    {
        $request = \Illuminate\Http\Request::create($uri, 'POST', $data);
        $request->setRouteResolver(fn () => Route::getRoutes()->match($request));
        app()->instance('request', $request);

        try {
            return $store();
        } catch (\Throwable $e) {
            return $e;
        }
    }

    private function assertRefusedWithErrorsOn(array $columns, $response, string $table, int $before): void
    {
        $this->assertFalse(DB::table($table)->where('id', '>', $before)->exists(), "an empty POST must not insert into {$table}");
        $this->assertInstanceOf(
            \Illuminate\Http\RedirectResponse::class,
            $response,
            'a refusal is a form error - got ' . (is_object($response) ? get_class($response) . ($response instanceof \Throwable ? ': ' . $response->getMessage() : '') : gettype($response))
        );
        $errors = $response->getSession()?->get('errors');
        $this->assertNotNull($errors, 'the form must say which fields are missing');
        foreach ($columns as $column) {
            $this->assertTrue($errors->has($column), "missing error for {$column}: " . json_encode($errors->toArray()));
        }
    }
}
