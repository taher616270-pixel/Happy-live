<?php

namespace App\Admin\Controllers\Concerns;

use App\Support\DashboardCache;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Shared by the dashboards (the owner's and the scoped portals')
 * so they cannot drift apart:
 *
 *  1. callAction() puts every data endpoint behind App\Support\DashboardCache, keyed by
 *     the account's scope - so a hit is never served across areas - and by the
 *     endpoint's own parameters, the locale and today. It sits at the single choke point
 *     every route action passes through, so the endpoint bodies are untouched and the
 *     numbers are the very ones they computed.
 *  2. dashboardBundle() answers up to 30 of those endpoints in ONE request. The page used
 *     to open with up to 22 AJAX calls, each through the whole middleware stack (session,
 *     RBAC, rate limit, an operation-log INSERT, an `ips` lookup). The page keeps asking
 *     for the same URLs; a small shim in the dashboard view sends the ones issued
 *     together as one bundle request and hands each caller its own body back.
 *     Each part is computed by calling the same action through callAction(), so the body
 *     is byte-identical to the single endpoint's, and only URLs listed in
 *     dashboardBundleRoutes() are served.
 *
 *  A FEATURE adds a data endpoint with a PanelSlots 'dashboard.card' entry (key = the action name; data: uri, handler, and optionally
 *  ttl, permission, portals). It is served through the same callAction() (cache, bundle, permission); a server without the feature
 *  has no such card and its URL answers 404. A card wins over a method of the same name on the host.
 */
trait CachesDashboardEndpoints
{
    /** Hard cap on parts per bundle request. */
    private const BUNDLE_MAX_PARTS = 30;

    /**
     * The account's base scope, kept ONLY while one bundle request is being answered
     * (null otherwise). Under Octane a controller object can outlive the request it was built
     * for, so nothing about an account may be remembered on it between requests.
     *
     * @var array<string, string>|null
     */
    private ?array $dashboardBundleScopes = null;

    /** 'admin' or the key of a registered panel - part of every cache key. */
    abstract protected function dashboardPortal(): string;

    /**
     * What every endpoint of this account depends on (the areas it may see). Costly to
     * resolve for a scoped account, so a bundle resolves it once for all its parts.
     */
    abstract protected function dashboardScopeBase(): array;

    /** What ONE endpoint depends on beyond the base scope (default: nothing). */
    protected function dashboardScopeExtra(string $method): array
    {
        return [];
    }

    /**
     * Seconds each endpoint may be served from the cache. An endpoint that is not
     * listed is never cached. Endpoints of protected values are the shortest of the lot.
     *
     * @return array<string, int>
     */
    protected function dashboardEndpointTtls(): array
    {
        $cards = [];
        foreach ($this->dashboardCards() as $action => $card) {
            if (isset($card['ttl'])) {
                $cards[$action] = (int) $card['ttl'];
            }
        }

        return $cards + [
            'comparisonUserSignUp' => 300,
            'getStatsData' => 60,
            'onlineStats' => 15,
        ];
    }

    /**
     * The URLs a bundle may carry: path below the portal prefix => action.
     *
     * @return array<string, string>
     */
    protected function dashboardBundleRoutes(): array
    {
        $cards = [];
        foreach ($this->dashboardCards() as $action => $card) {
            $cards[(string) $card['uri']] = $action;
        }

        return $cards + [
            'statistics/comparison-user-signup' => 'comparisonUserSignUp',
            'statistics/stats-data' => 'getStatsData',
            'statistics/overview-users' => 'getOverviewUsers',
            'statistics/users-online-stats' => 'onlineStats',
        ];
    }

    /**
     * Who may call ANY action of the host, checked before the cache or the action is reached. Default: the route's own middleware
     * is the only gate (the portals); the admin's per-area statistics page demands the page's permission here.
     */
    protected function authorizeDashboardAction(string $method): void
    {
    }

    /**
     * The dashboard cards the installed features registered for this portal: action => [uri, handler, ttl?, permission?, portals?].
     *
     * @return array<string, array<string, mixed>>
     */
    protected function dashboardCards(): array
    {
        $portal = $this->dashboardPortal();

        return array_filter(
            \App\Admin\Support\PanelSlots::all('dashboard.card'),
            fn (array $card): bool => \App\Admin\Support\PanelSlots::availableIn($card, $portal)
        );
    }

    /** the permission a feature's card asks for, or null (the host's own table decides for its own actions) */
    protected function dashboardCardPermission(string $method): ?string
    {
        return $this->dashboardCards()[$method]['permission'] ?? null;
    }

    private function runDashboardAction(string $method, array $parameters)
    {
        $card = $this->dashboardCards()[$method] ?? null;
        if ($card === null) {
            return parent::callAction($method, $parameters);
        }

        $request = null;
        foreach ($parameters as $parameter) {
            if ($parameter instanceof Request) {
                $request = $parameter;
                break;
            }
        }
        $scope = new \App\Admin\Support\DashboardCardScope(fn ($query, ?string $column = null) => $this->constrainAreaScope($query, $column), $this->dashboardPortal(), fn (): ?array => ! empty(\App\Http\Middleware\AuthenticateWeb::portal($this->dashboardPortal())['tenant']) && method_exists($this, 'ownerParentIds') ? $this->ownerParentIds() : null);

        return ($card['handler'])($request ?? request(), $scope);
    }

    public function callAction($method, $parameters)
    {
        $this->authorizeDashboardAction($method);

        if (! method_exists($this, $method) && ! isset($this->dashboardCards()[$method])) {
            abort(404);
        }

        $ttl = $this->dashboardEndpointTtls()[$method] ?? null;

        if ($ttl === null) {
            return $this->runDashboardAction($method, $parameters);
        }

        $request = null;
        foreach ($parameters as $parameter) {
            if ($parameter instanceof Request) {
                $request = $parameter;
                break;
            }
        }

        // Within one bundle the account's base scope is resolved once, not once per part
        // (a scoped account's own areas are a query).
        $base = $this->dashboardBundleScopes === null
            ? json_encode($this->dashboardScopeBase())
            : ($this->dashboardBundleScopes['base'] ??= json_encode($this->dashboardScopeBase()));
        $scope = $base . json_encode($this->dashboardScopeExtra($method));

        $key = DashboardCache::key($this->dashboardPortal(), $method, $scope, ($request ?? request())->query());

        return DashboardCache::remember($key, $ttl, fn () => $this->runDashboardAction($method, $parameters));
    }

    /**
     * The URL prefix the bundled endpoints live under: the portal's first segment. A screen whose endpoints sit deeper (the
     * admin's per-area statistics page) names its own.
     */
    protected function dashboardBundleBase(Request $request): string
    {
        return (string) $request->segment(1);
    }

    /** GET <prefix>/statistics/bundle?u[]=<url>&u[]=<url>... */
    public function dashboardBundle(Request $request): Response
    {
        $urls = array_values(array_filter((array) $request->query('u', []), 'is_string'));
        $urls = array_slice($urls, 0, self::BUNDLE_MAX_PARTS);

        $routes = $this->dashboardBundleRoutes();
        $prefix = $this->dashboardBundleBase($request);
        $parts = [];

        $this->dashboardBundleScopes = [];

        try {
            // the account and its areas are resolved once for the whole bundle, not once per read of every part
            \App\Support\Scope\ScopeMemo::remember(function () use ($urls, $request, $prefix, $routes, &$parts) {
                foreach ($urls as $url) {
                    $parts[] = $this->dashboardBundlePart($request, $prefix, $url, $routes);
                }
            });
        } finally {
            $this->dashboardBundleScopes = null;
        }

        return response('{"results":[' . implode(',', $parts) . ']}', 200, ['Content-Type' => 'application/json']);
    }

    private function dashboardBundlePart(Request $request, string $prefix, string $url, array $routes): string
    {
        $path = trim((string) parse_url($url, PHP_URL_PATH), '/');
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        // "<prefix>/<endpoint path>": the prefix must be this portal's own.
        $endpoint = str_starts_with($path, $prefix . '/') ? substr($path, strlen($prefix) + 1) : null;
        $method = $endpoint === null ? null : ($routes[$endpoint] ?? null);

        if ($method === null) {
            return '{"status":404,"body":null}';
        }

        $sub = Request::create('/' . $prefix . '/' . $endpoint, 'GET', $query);
        $sub->setUserResolver($request->getUserResolver());

        $outer = app('request');
        app()->instance('request', $sub);

        try {
            $args = isset($this->dashboardCards()[$method]) || (new \ReflectionMethod($this, $method))->getNumberOfParameters() > 0 ? [$sub] : [];
            $response = $this->callAction($method, $args);

            if (! $response instanceof JsonResponse) {
                return '{"status":500,"body":null}';
            }

            return '{"status":' . $response->getStatusCode() . ',"body":' . $response->getContent() . '}';
        } catch (HttpExceptionInterface $e) {
            // a part the account may not read (403), or that is not there (404): its own answer, not a failure worth an error log
            return '{"status":' . $e->getStatusCode() . ',"body":null}';
        } catch (\Throwable $e) {
            Log::error('dashboard bundle: part failed', ['endpoint' => $method, 'where' => basename($e->getFile()) . ':' . $e->getLine()] + \App\Support\FailureForLog::of($e));

            return '{"status":500,"body":null}';
        } finally {
            app()->instance('request', $outer);
        }
    }
}
