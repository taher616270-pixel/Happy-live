<?php

namespace Modules\Mall\Tests\Feature\Api;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Nwidart\Modules\Facades\Module;
use Tests\TestCase;

/**
 * The inventory of the store's API as a real user (a real token, a user row, a ware, a pack): every route that belongs to a Mall controller
 * answers. A GET answers 200; a POST with an empty body answers a refusal (400/404/405/409/422), never a 5xx. It runs in whatever
 * composition is installed (base + mall, base + mall + wallet ...): the answers must not depend on the other features being there.
 */
class MallApiInventoryTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    private function mallRoutes(): array
    {
        $out = [];
        foreach (Route::getRoutes() as $route) {
            $uses = $route->getAction('uses');
            if (is_string($uses) && str_starts_with($uses, 'Modules\\Mall\\Http\\Controllers\\Api\\')) {
                foreach ($route->methods() as $method) {
                    if (in_array($method, ['GET', 'POST'], true)) {
                        $out[] = [$method, $route->uri()];
                    }
                }
            }
        }

        return $out;
    }

    public function test_every_route_of_the_store_answers_a_real_user_without_a_server_error(): void
    {
        $userId = DB::table('users')->insertGetId([
            'name' => 'inv-user', 'uid' => (string) random_int(10000000, 99999999), 'coin_balance' => 1000,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $user = User::findOrFail($userId);
        $wareId = DB::table('wares')->insertGetId([
            'name' => 'inv-ware', 'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => 5, 'get_type' => 4,
            'price' => 1, 'expire' => 30, 'num' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('packs')->insert([
            'user_id' => $userId, 'type' => 5, 'get_type' => 4, 'target_id' => $wareId, 'num' => 1, 'days' => 30,
            'expire' => 0, 'is_used' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->app['auth']->forgetGuards();
        $token = $user->createToken('inventory')->plainTextToken;

        $routes = $this->mallRoutes();
        $this->assertNotEmpty($routes, 'the store registers no API route');

        $report = [];
        $failures = [];
        foreach ($routes as [$method, $uri]) {
            $url = '/' . preg_replace('/\{[^}]+\}/', (string) $userId, $uri) . '?type=5';
            $response = $this->withHeader('Authorization', 'Bearer ' . $token)
                ->json($method, $url, $method === 'GET' ? [] : ['probe' => 'x']);
            $status = $response->getStatusCode();
            $report[] = sprintf('%-4s %-40s %d', $method, $uri, $status);
            if ($status >= 500) {
                $failures[] = "$method $uri answered $status: " . substr((string) $response->getContent(), 0, 200);
            } elseif ($method === 'GET' && $status !== 200) {
                $failures[] = "$method $uri answered $status";
            } elseif ($method === 'POST' && $status >= 400 && ! in_array($status, [400, 404, 405, 409, 422], true)) {
                $failures[] = "$method $uri answered $status";
            }
        }

        $wallet = Module::has('Wallet') && Module::isEnabled('Wallet') ? 'with wallet' : 'without wallet';
        fwrite(STDERR, "\nINVENTORY ($wallet)\n" . implode("\n", $report) . "\n");
        $this->assertSame([], $failures);
    }
}
