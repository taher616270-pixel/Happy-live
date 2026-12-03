<?php

namespace Modules\Chat\Tests\Feature\Chat;

use App\Http\Middleware\FeatureRouteGuard;
use App\Models\AppFeature;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

final class ChatSwitchGatesItsRoutesTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    private function routesOf(string $namespace): array
    {
        return array_values(array_filter(
            Route::getRoutes()->getRoutes(),
            fn (LaravelRoute $r) => str_starts_with($r->uri(), 'api/') && str_starts_with(ltrim($r->getActionName(), '\\'), $namespace)
        ));
    }

    private function guardAnswers(LaravelRoute $route): int
    {
        $path = preg_replace('/\{[^}]+\}/', '7', $route->uri());
        $request = Request::create('/' . $path, $route->methods()[0]);
        $request->setRouteResolver(fn () => $route);
        $request->headers->set('Accept', 'application/json');

        return (new FeatureRouteGuard())->handle($request, fn () => response('through'))->getStatusCode();
    }

    private function setSwitch(string $slug, int $status): void
    {
        AppFeature::updateOrCreate(['slug' => $slug], ['name' => $slug, 'status' => $status]);
        Cache::flush();
    }

    public function test_a_closed_chat_switch_refuses_every_chat_api_route(): void
    {
        $routes = $this->routesOf('Modules\\Chat\\');
        $this->assertGreaterThan(15, count($routes));

        $this->setSwitch('chat', 0);
        $open = [];
        foreach ($routes as $route) {
            if ($this->guardAnswers($route) !== 403) {
                $open[] = $route->methods()[0] . ' ' . $route->uri();
            }
        }
        $this->assertSame([], $open, "These chat routes stay callable while the chat switch is closed (add them to FeatureRouteGuard::ROUTE_FEATURE_MAP):\n" . implode("\n", $open));

        $this->setSwitch('chat', 1);
        foreach ($routes as $route) {
            $this->assertSame(200, $this->guardAnswers($route), $route->uri());
        }
    }

    public function test_a_missing_row_is_open(): void
    {
        AppFeature::where('slug', 'chat')->delete();
        Cache::flush();

        foreach ($this->routesOf('Modules\\Chat\\') as $route) {
            $this->assertSame(200, $this->guardAnswers($route), $route->uri());
        }
    }

}
