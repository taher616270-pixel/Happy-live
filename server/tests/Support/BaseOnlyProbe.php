<?php

/**
 * Run by tests/Feature/Migrations/BaseOnlyServesItsAppTest inside `artisan tinker --execute` on a scratch database that was migrated and
 * seeded with every feature module off (the base's own modules on). A person signs up and signs in by e-mail, then this calls what the
 * app calls: the profile and settings endpoints, every GET api/ route that takes no parameter, and every part of the owner dashboard.
 * It prints ONE line "RESULT:<json>" for the test to judge.
 */

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

$kernel = app(\Illuminate\Contracts\Http\Kernel::class);

$call = function (string $method, string $uri, array $body = [], ?string $token = null, string $device = 'basecheck-device-0001') use ($kernel): array {
    $server = ['HTTP_ACCEPT' => 'application/json', 'HTTP_X_DEVICE_TOKEN' => $device];
    if ($token) {
        $server['HTTP_AUTHORIZATION'] = 'Bearer ' . $token;
    }
    Cache::flush();   // the throttles live in this array cache: every request starts clean
    try {
        $r = $kernel->handle(Request::create($uri, $method, $body, [], [], $server));

        return ['status' => $r->getStatusCode(), 'body' => (string) $r->getContent()];
    } catch (\Throwable $e) {
        return ['status' => 599, 'body' => get_class($e) . ': ' . substr($e->getMessage(), 0, 200)];
    }
};

DB::table('settings')->updateOrInsert(['key' => 'email_register_verification'], ['value' => '0']);
$email = 'base.only.probe@example.test';
$call('POST', '/api/auth/email/register', ['email' => $email, 'password' => 'Correct-Horse-1']);
$login = $call('POST', '/api/auth/login', ['type' => 'email_pass', 'email' => $email, 'password' => 'Correct-Horse-1'], null, 'basecheck-device-0002');
$token = (string) data_get(json_decode($login['body'], true), 'data.auth_token', '');

$out = ['login' => $login['status'], 'token' => $token !== '', 'core' => [], 'sweep' => [], 'dashboard' => []];

// what the app asks for on the profile tab and after sign-in
foreach (['api/my-data', 'api/user-app-setting', 'api/users/online', 'api/search/users'] as $uri) {
    $r = $call('GET', '/' . $uri, [], $token);
    $out['core'][$uri] = ['status' => $r['status'], 'body' => $r['status'] === 200 ? '' : substr($r['body'], 0, 240)];
}

// a person on a base alone has an ID and no UID: the app reads `id` (the number he is shown and found by) and `uid` carries the same number
$me = (array) (json_decode($call('GET', '/api/my-data', [], $token)['body'], true)['data'] ?? []);
$out['identity'] = [
    'id' => $me['id'] ?? null,
    'uid' => $me['uid'] ?? null,
    'raw_uid' => DB::table('users')->where('email', $email)->value('uid'),
    'has_uid_part' => \App\Support\UserPayload::has('uid'),
    'public_id_key' => array_key_exists('public_id', $me),
    'base_id_key' => array_key_exists('base_id', $me),
    'found_by_id' => \App\Models\User::query()->searchByUid((string) ($me['id'] ?? 0))->pluck('id')->all(),
    'user_menu_has_uid_field' => array_key_exists('uid', \App\Admin\Support\PanelSlots::all('users.form_field')),
];

$check = $call('POST', '/api/config/app-check', ['version' => '1', 'os' => 'android'], null);
$out['features'] = data_get(json_decode($check['body'], true), 'data.features', data_get(json_decode($check['body'], true), 'features'));
$out['app_check_status'] = $check['status'];

// every GET api/ route without a parameter
foreach (app('router')->getRoutes() as $route) {
    $uri = $route->uri();
    if (! in_array('GET', $route->methods(), true) || ! str_starts_with($uri, 'api/') || str_contains($uri, '{') || $uri === 'api/account/delete') {
        continue;   // that GET deletes the signed-in account
    }
    $r = $call('GET', '/' . $uri, [], $token);
    $out['sweep'][$uri] = ['status' => $r['status'], 'local' => in_array('local', $route->gatherMiddleware(), true), 'body' => $r['status'] >= 500 ? substr($r['body'], 0, 240) : ''];
}

// the owner dashboard: every part of the bundle, as the first admin account
$admin = \App\Models\Admin::query()->orderBy('id')->first();
\Illuminate\Support\Facades\Auth::guard('admin')->setUser($admin);
$controller = app(\App\Admin\Controllers\AllStatisticController::class);
$m = new ReflectionMethod($controller, 'dashboardBundleRoutes');
$m->setAccessible(true);
foreach ($m->invoke($controller) as $uri => $action) {
    $sub = Request::create('/admin/' . $uri, 'GET');
    $sub->setUserResolver(fn () => $admin);
    app()->instance('request', $sub);
    try {
        $args = (new ReflectionMethod($controller, $action))->getNumberOfParameters() > 0 ? [$sub] : [];
        $r = $controller->callAction($action, $args);
        $out['dashboard'][$action] = method_exists($r, 'getStatusCode') ? $r->getStatusCode() : 0;
    } catch (\Throwable $e) {
        $out['dashboard'][$action] = get_class($e) . ': ' . substr($e->getMessage(), 0, 200);
    }
}

// the admin's user profile (admin/users/{id}) of the person who signed up, on every tab: it must be built from the base alone
$out['profile'] = [];
$uid = (int) DB::table('users')->where('email', $email)->value('id');
foreach (['', '?tab=bans', '?tab=demo-tab-a', '?tab=demo-tab-b', '?tab=demo-tab-c'] as $query) {
    try {
        \Illuminate\Support\Facades\Auth::guard('admin')->setUser($admin);
        $sub = Request::create('/admin/users/' . $uid . $query, 'GET');
        $sub->setUserResolver(fn () => $admin);
        app()->instance('request', $sub);
        $page = app(\App\Admin\Controllers\UserController::class)->callAction('show', [$uid, app(\Encore\Admin\Layout\Content::class)]);
        \Illuminate\Support\Facades\View::share('errors', new \Illuminate\Support\ViewErrorBag());
        $html = method_exists($page, 'render') ? (string) $page->render() : (string) $page->getContent();
        // laravel-admin swallows an exception of the page into a box on the page itself: look for the box, not only for a thrown error
        $box = preg_match('~<div class="alert alert-warning[^"]*">(.{0,600})~s', $html, $bm) ? trim(preg_replace('/\s+/', ' ', strip_tags($bm[1]))) : null;
        $out['profile'][$query === '' ? 'overview' : $query] = $box !== null ? 'exception box: ' . substr($box, 0, 300) : (strlen($html) > 2000 ? 200 : 'short page: ' . strlen($html));
    } catch (\Throwable $e) {
        $out['profile'][$query === '' ? 'overview' : $query] = get_class($e) . ': ' . substr($e->getMessage(), 0, 240);
    }
}

// the base's panel pages with USERS in the database (a fresh base has none, and an empty table hides every broken eager load): fifty
// people, then every page of the base's menu, the grids with rows, a user's profile and edit form, the statistics, the tickets, the bans
$out['pages'] = [];
try {
    \App\Models\User::factory()->count(50)->create();
} catch (\Throwable $e) {
    $out['pages']['seed users'] = get_class($e) . ': ' . substr($e->getMessage(), 0, 240);
}
// rows for the other base grids too: soft-deleted accounts, bans, tickets, official messages, deletion reasons and requests
$seedRows = function (string $table, array $candidate, int $n) use (&$out): void {
    try {
        $cols = \Illuminate\Support\Facades\Schema::getColumnListing($table);
        for ($i = 0; $i < $n; $i++) {
            DB::table($table)->insert(array_intersect_key($candidate + ['created_at' => now(), 'updated_at' => now()], array_flip($cols)));
        }
    } catch (\Throwable $e) {
        $out['pages']['seed ' . $table] = get_class($e) . ': ' . substr($e->getMessage(), 0, 200);
    }
};
$ids = DB::table('users')->orderBy('id')->pluck('id')->all();
$seedRows('bans', ['user_id' => $ids[0] ?? 1, 'uid' => (string) ($ids[0] ?? 1), 'user_type' => 0, 'duration' => 3600, 'description_en' => 'qa', 'restriction' => 'all', 'type' => 'ban', 'expires_at' => now()->addDay()], 3);
$seedRows('official_messages', ['title' => 'qa', 'body' => 'qa', 'message' => 'qa', 'content' => 'qa'], 2);
$seedRows('delete_accounts', ['title' => 'qa', 'name' => 'qa'], 2);
try {
    \App\Models\User::query()->whereIn('id', array_slice($ids, 3, 5))->delete();   // soft delete: the trashed-users grid has rows
} catch (\Throwable $e) {
    $out['pages']['seed trashed users'] = get_class($e) . ': ' . substr($e->getMessage(), 0, 200);
}
$someUser = (int) DB::table('users')->orderByDesc('id')->value('id');
$pageUris = [
    '/admin', '/admin/users', '/admin/users?page=2', '/admin/users?online=1', '/admin/users?signups=today', '/admin/users?signups=month',
    '/admin/users/' . $someUser, '/admin/users/' . $someUser . '/edit',
    '/admin/trashed-users', '/admin/user-statistics', '/admin/bans', '/admin/notification-templates',
    '/admin/auth/users', '/admin/auth/roles', '/admin/auth/logs', '/admin/settings', '/admin/third-party-settings',
    '/admin/pages', '/admin/languages', '/admin/app-features', '/admin/default-app-screen-settings', '/admin/auth/menu',
    '/admin/queue-monitor', '/admin/account-settings',
];
foreach ($pageUris as $uri) {
    try {
        \Illuminate\Support\Facades\Auth::guard('admin')->setUser($admin);
        Cache::flush();
        $res = $kernel->handle(Request::create($uri, 'GET', [], [], [], ['HTTP_ACCEPT' => 'text/html']));
        $html = (string) $res->getContent();
        $box = preg_match('~<div class="alert alert-warning[^"]*">(.{0,600})~s', $html, $bm) ? trim(preg_replace('/\s+/', ' ', strip_tags($bm[1]))) : null;
        $whoops = str_contains($html, 'Whoops') || str_contains($html, 'ErrorException') || str_contains($html, 'QueryException') ? 'exception page: ' . substr(trim(preg_replace('/\s+/', ' ', strip_tags($html))), 0, 260) : null;
        $status = $res->getStatusCode();
        $out['pages'][$uri] = $box !== null ? 'exception box: ' . substr($box, 0, 300) : ($whoops ?? ($status >= 500 ? $status . ' ' . substr(trim(preg_replace('/\s+/', ' ', strip_tags($html))), 0, 260) : $status));
    } catch (\Throwable $e) {
        $out['pages'][$uri] = get_class($e) . ': ' . substr($e->getMessage(), 0, 260);
    }
}

// a base has no page to send a notification (the customer_service add-on has it)
\Illuminate\Support\Facades\Auth::guard('admin')->setUser($admin);
$out['send_page'] = $kernel->handle(Request::create('/admin/official_msgs', 'GET', [], [], [], ['HTTP_ACCEPT' => 'text/html']))->getStatusCode();

// a base alone has nothing that comes from a module: no provider, no view namespace, no route controller
$out['module_sources'] = [];
foreach (array_keys(app()->getLoadedProviders()) as $provider) {
    if (str_starts_with($provider, 'Modules\\')) {
        $out['module_sources'][] = 'provider ' . $provider;
    }
}
foreach (app('view')->getFinder()->getHints() as $namespace => $paths) {
    foreach ($paths as $path) {
        if (str_contains(str_replace(chr(92), '/', $path), '/Modules/')) {
            $out['module_sources'][] = 'view namespace ' . $namespace;
        }
    }
}
foreach (app('router')->getRoutes() as $route) {
    $action = $route->getActionName();
    if (str_starts_with($action, 'Modules\\')) {
        $out['module_sources'][] = 'route ' . $route->uri() . ' -> ' . $action;
    }
}

echo "\nRESULT:" . json_encode($out, JSON_UNESCAPED_UNICODE) . "\n";
