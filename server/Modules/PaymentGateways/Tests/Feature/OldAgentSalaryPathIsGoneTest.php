<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Owner decision 2026-11-13: the old salary-withdrawal system is removed whole. The charging agents' old path of withdrawal requests (the agent asks the
 * host agency's earnings through the old add-on's settlement port) is gone from this feature: the withdrawal add-on answers a request now. What
 * stays here is what the charging screens use (the agents list, the countries, the agent's own history), and none of it names the old add-on.
 */
final class OldAgentSalaryPathIsGoneTest extends TestCase
{
    use DatabaseTransactions;

    private const GONE = [
        'Actions/AcceptAgentRequestAction.php',
        'Actions/RejectedAgentRequestAction.php',
        'Http/Controllers/Api/AgentSalaryTransactionController.php',
        'Entities/Concerns/HasAgencyTransferBalance.php',
    ];

    public function test_the_old_files_are_gone(): void
    {
        foreach (self::GONE as $file) {
            $this->assertFileDoesNotExist(base_path('Modules/PaymentGateways/' . $file), $file);
        }
    }

    public function test_the_feature_runs_without_naming_the_old_salary_withdrawal_add_on(): void
    {
        $named = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path('Modules/PaymentGateways'), \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            $path = str_replace('\\', '/', $file->getPathname());
            if (! preg_match('/\.(php|json)$/', $path) || str_contains($path, '/Tests/') || str_contains($path, '/Database/') || str_ends_with($path, '/signature.json')) {
                continue;
            }
            if (preg_match('/SalaryWithdrawal|salary_withdrawal/', (string) file_get_contents($path))) {
                $named[] = $path;
            }
        }

        $this->assertSame([], $named, 'a file of the gateways still names the old add-on, which is removed');
    }

    public function test_the_old_routes_are_not_routed_and_answer_404_to_a_signed_in_user(): void
    {
        $uris = collect(Route::getRoutes()->getRoutes())->map(fn ($r) => $r->uri())->all();
        foreach (['api/salary-transaction-agent/add-request', 'api/earning-withdrawal-agent/add-request'] as $uri) {
            $this->assertNotContains($uri, $uris, "{$uri} is still routed");
        }

        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
        Sanctum::actingAs(User::forceCreate(['name' => 'QA gone', 'uid' => (string) random_int(940000000, 949999999), 'email' => 'qa-gone-' . uniqid() . '@example.test', 'password' => bcrypt('x')]));

        $this->postJson('/api/salary-transaction-agent/add-request', ['amount' => 10, 'type' => 2])->assertNotFound();
        $this->postJson('/api/earning-withdrawal-agent/add-request', ['amount' => 10, 'type' => 2])->assertNotFound();
    }

    public function test_the_charging_screens_lookups_are_still_routed_to_their_new_controller(): void
    {
        $routes = collect(Route::getRoutes()->getRoutes());
        foreach ([['api/agencies/search-agent', 'POST'], ['api/agencies/charge-agent-history', 'GET'], ['api/charge-country', 'GET']] as [$uri, $verb]) {
            $route = $routes->first(fn ($r) => $r->uri() === $uri && in_array($verb, $r->methods(), true));
            $this->assertNotNull($route, "{$verb} {$uri} is routed");
            $this->assertStringContainsString('Api\\ChargeAgentLookupsController', $route->getActionName());
        }
    }
}
