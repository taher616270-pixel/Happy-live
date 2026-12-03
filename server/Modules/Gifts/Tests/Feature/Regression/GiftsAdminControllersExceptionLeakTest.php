<?php

namespace Modules\Gifts\Tests\Feature\Regression;

use Modules\Gifts\Http\Controllers\Web\GiftCategoryController;
use Modules\Gifts\Http\Controllers\Web\GiftController;
use App\Models\Admin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * backend issue #380 (admin/portal batch, remaining
 * controllers). None of these catches had any deliberate throw of their own
 * (confirmed by reading every line of each try block) - every exception
 * reaching them is internal (a QueryException, a ModelNotFoundException) and
 * was being forwarded verbatim, sometimes translated, sometimes
 * concatenated onto a fixed prefix.
 *
 * Every test forces a REAL exception dynamically - no source-text
 * assertions anywhere in this file. Three techniques, picked per seam:
 *  - Cache facade methods (Cache::forget/tags) are mockable directly
 *    (Cache::partialMock()->shouldReceive(...)->andThrow(...)) - this is the facade's own
 *    designed test seam, not a production code change.
 *  - Raw DB writes (DB::table(...)->update(), Eloquent ::find()/->save()) get
 *    a real QueryException by renaming the target table for the duration of
 *    the call (RENAME TABLE ... then back in a finally block) - a real,
 *    deterministic DB failure with no mocking of application code.
 */
class GiftsAdminControllersExceptionLeakTest extends TestCase
{
    use ProvisionsAdminRbac;

    private function actingAsStarAdmin(): int
    {
        $adminId = DB::table('admin_users')->insertGetId([
            'email'   => 'qa-380-ctrl-star-' . uniqid(),
            'password'   => bcrypt('x'),
            'name'       => 'QA-380-CTRL-STAR',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId('qa-380-ctrl-star-role-' . uniqid(), ['name' => 'qa-380-ctrl-star-role-' . uniqid()]);
        $permId = DB::table('admin_permissions')->where('slug', '*')->value('id')
            ?: DB::table('admin_permissions')->insertGetId([
                'name' => 'qa-380-ctrl-all-' . uniqid(), 'slug' => '*',
                'http_method' => '', 'http_path' => '*',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permId]);
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId]);

        $admin = Admin::find($adminId);
        auth('admin')->login($admin);
        Auth::login($admin);

        return $adminId;
    }

    /** every error() of the request, whoever logs it (a mocked cache makes the translator log its own one too) */
    private function captureLogErrors(): \ArrayObject
    {
        $logs = new \ArrayObject();
        Log::shouldReceive('error')->andReturnUsing(function (...$args) use ($logs) {
            $logs[] = $args;
        });

        return $logs;
    }

    private function assertLoggedOnce(\ArrayObject $logs, callable $match): void
    {
        $hits = array_filter($logs->getArrayCopy(), fn (array $args) => $match((string) ($args[0] ?? ''), (array) ($args[1] ?? [])));
        $this->assertCount(1, $hits, 'the failure is logged exactly once, with its real cause');
    }

    private function withTableBroken(string $table, callable $callback)
    {
        $tmp = $table . '_qa380_' . uniqid();
        DB::statement("RENAME TABLE {$table} TO {$tmp}");
        try {
            return $callback();
        } finally {
            DB::statement("RENAME TABLE {$tmp} TO {$table}");
        }
    }

    // ---- GiftCategoryController / GiftController ----

    public function test_gift_category_controller_clear_cache_hides_a_real_internal_failure(): void
    {
        $this->actingAsStarAdmin();
        $marker = 'internal-cache-failure-' . uniqid();
        Cache::partialMock()->shouldReceive('forget')->once()->with('gift_categories:api')->andThrow(new \RuntimeException($marker));
        $logs = $this->captureLogErrors();

        $response = (new GiftCategoryController())->clearCache();
        $body = json_decode($response->getContent(), true);

        $this->assertStringNotContainsString($marker, $body['message']);
        $this->assertSame(__('api_responses.something_went_wrong'), $body['message']);

        $this->assertLoggedOnce($logs, fn (string $logged, array $ctx) => $logged === 'GiftCategoryController::clearCache failed'
                && ($ctx['error'] ?? null) === $marker);
    }

    public function test_gift_category_controller_sort_update_hides_a_real_internal_failure(): void
    {
        $this->actingAsStarAdmin();
        $request = Request::create('/', 'POST', ['category_id' => 1, '_sort' => [['id' => 1, 'sort' => 2]]]);
        app()->instance('request', $request);

        $logs = $this->captureLogErrors();

        $response = $this->withTableBroken(
            'gift_categories',
            fn () => (new GiftCategoryController())->sortUpdate()
        );
        $body = json_decode($response->getContent(), true);

        $this->assertStringNotContainsString('gift_categories', $body['message']);
        $this->assertSame(__('api_responses.something_went_wrong'), $body['message']);

        $this->assertLoggedOnce($logs, fn (string $logged, array $ctx) => $logged === 'GiftCategory Sort Update Failed'
                && str_contains($ctx['error'] ?? '', 'gift_categories'));
    }

    public function test_gift_controller_clear_cache_hides_a_real_internal_failure(): void
    {
        $this->actingAsStarAdmin();
        $marker = 'internal-gift-cache-failure-' . uniqid();
        $logs = $this->captureLogErrors();
        // the cache step of the controller fails for real; the cache the permission check reads is not touched
        $controller = new class($marker) extends GiftController {
            public function __construct(private string $marker)
            {
            }

            protected function forgetGiftCatalogCache(): void
            {
                throw new \RuntimeException($this->marker);
            }
        };

        $response = $controller->clearCache();
        $body = json_decode($response->getContent(), true);

        $this->assertStringNotContainsString($marker, $body['message']);
        $this->assertSame(__('api_responses.something_went_wrong'), $body['message']);

        $this->assertLoggedOnce($logs, fn (string $logged, array $ctx) => $logged === 'GiftController::clearCache failed'
            && ($ctx['error'] ?? null) === $marker);
    }

    public function test_gift_controller_sort_update_hides_a_real_internal_failure(): void
    {
        $this->actingAsStarAdmin();
        $request = Request::create('/', 'POST', ['category_id' => 1, '_sort' => [['id' => 1, 'sort' => 2]]]);
        app()->instance('request', $request);

        $logs = $this->captureLogErrors();

        $response = $this->withTableBroken(
            'gifts',
            fn () => (new GiftController())->sortUpdate()
        );
        $body = json_decode($response->getContent(), true);

        $this->assertStringNotContainsString('gifts', $body['message']);
        $this->assertSame(__('api_responses.something_went_wrong'), $body['message']);

        $this->assertLoggedOnce($logs, fn (string $logged, array $ctx) => $logged === 'GiftController::sortUpdate failed'
                && str_contains($ctx['error'] ?? '', 'gifts'));
    }
}
