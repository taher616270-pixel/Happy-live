<?php
// Run in its own process by ChargeReportsPermissionDeniedTest: an admin account holding ONE permission (PROBE_PERMISSION,
// default `browse-users`: seeded with an empty http_path, like practically every permission row) asks for a charge report.
// That account gets past the route-level admin.permission check (which falls back to "does the actor hold ANY permission
// with an empty http_path") and past AdminRbacGuard (a GET is not a write). The only thing left standing between it and the
// money is the controller's own Permission::check('browse-charger-reports') in MainController::index - which is what this
// probe measures. The panel answers a refusal with exit() (Pjax::respond), which would end phpunit itself, so the page is asked
// here and the parent reads what this process printed. Every row this script creates it removes.
// usage: php charge_report_denied_probe.php <uri>   ({user} / {region} / {country} stand for an account of that kind that exists)
// env:   PROBE_PERMISSION=<slug>        the one permission the account holds
//        PROBE_AS_ADMINISTRATOR=1       hold the administrator role instead

$root = dirname(__DIR__, 5);
chdir($root);
putenv('APP_ENV=testing');
$_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = 'testing';

require $root . '/vendor/autoload.php';
$app = require $root . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

$uri = $argv[1] ?? '/admin/user-charges-report/{user}';
$now = now();
// admin_users.country_id is the positions feature's column: the accounts carry it only on a server that has it
$countryColumn = \Illuminate\Support\Facades\Schema::hasColumn('admin_users', 'country_id') ? ['country_id' => 0] : [];

// A page for an account that does not exist dies in its header view (null->id) BEFORE the permission gate is reached, and
// says nothing about the gate. So the placeholders become real accounts.
$temp = ['users' => [], 'admin_users' => []];
$account = function (string $type) use (&$temp, $now, $countryColumn): int {
    $id = (int) DB::table('admin_users')->insertGetId([
        'email' => 'qa-probe-' . $type . '-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA probe ' . $type,
        'type' => $type, 'created_at' => $now, 'updated_at' => $now,
    ] + $countryColumn);
    $temp['admin_users'][] = $id;

    return $id;
};
if (str_contains($uri, '{user}')) {
    $userId = DB::table('users')->value('id');
    if (! $userId) {
        $userId = \App\Models\User::factory()->create()->id;
        $temp['users'][] = $userId;
    }
    $uri = str_replace('{user}', (string) $userId, $uri);
}
foreach (['region', 'country'] as $type) {
    if (str_contains($uri, '{' . $type . '}')) {
        $uri = str_replace('{' . $type . '}', (string) $account($type), $uri);
    }
}

$adminId = (int) DB::table('admin_users')->insertGetId([
    'email' => 'qa-denied-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA denied probe',
    'type' => 'employee', 'created_at' => $now, 'updated_at' => $now,
] + $countryColumn);

$created = ['role' => null, 'permission' => null, 'wildcard' => false];

if (getenv('PROBE_AS_ADMINISTRATOR') === '1') {
    // a database built without the seeders has no administrator role (or no '*' grant): create them for this probe and take them back
    $hadAdministrator = DB::table('admin_roles')->where('slug', 'administrator')->exists();
    $hadWildcard = DB::table('admin_permissions')->where('slug', '*')->exists();
    $administratorId = (new class { use \Tests\Concerns\ProvisionsAdminRbac { adminRoleId as public; } })->adminRoleId('administrator');
    $created['role'] = $hadAdministrator ? null : $administratorId;
    $created['wildcard'] = ! $hadWildcard;
    DB::table('admin_role_users')->insert(['role_id' => $administratorId, 'user_id' => $adminId, 'created_at' => $now, 'updated_at' => $now]);
} else {
    $slug = getenv('PROBE_PERMISSION') ?: 'browse-users';
    $permissionId = DB::table('admin_permissions')->where('slug', $slug)->value('id');
    if (! $permissionId) {
        $permissionId = $created['permission'] = (int) DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'http_path' => '', 'created_at' => $now, 'updated_at' => $now]);
    }
    $roleId = $created['role'] = (new class { use \Tests\Concerns\ProvisionsAdminRbac { adminRoleId as public; } })->adminRoleId('qa-probe-' . uniqid(), ['name' => 'QA probe role']);
    DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => $now, 'updated_at' => $now]);
    DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => $now, 'updated_at' => $now]);
}

ob_start();
register_shutdown_function(function () use ($adminId, $uri, &$created, &$temp) {
    $printed = (string) ob_get_clean();
    DB::table('admin_role_users')->where('user_id', $adminId)->delete();
    if ($created['role']) {
        DB::table('admin_role_permissions')->where('role_id', $created['role'])->delete();
        DB::table('admin_roles')->where('id', $created['role'])->delete();
    }
    if ($created['permission']) {
        DB::table('admin_permissions')->where('id', $created['permission'])->delete();
    }
    if ($created['wildcard']) {
        $wildcardId = DB::table('admin_permissions')->where('slug', '*')->value('id');
        DB::table('admin_role_permissions')->where('permission_id', $wildcardId)->delete();
        DB::table('admin_permissions')->where('id', $wildcardId)->delete();
    }
    DB::table('admin_users')->whereIn('id', array_merge([$adminId], $temp['admin_users']))->delete();
    if ($temp['users']) {
        DB::table('users')->whereIn('id', $temp['users'])->delete();
    }
    echo json_encode(['uri' => $uri, 'finished' => $GLOBALS['__probe_finished'] ?? false, 'status' => $GLOBALS['__probe_status'] ?? null, 'printed' => $printed]);
});

$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$request = Request::create('https://localhost' . $uri, 'GET', [], [], [], ['HTTPS' => 'on', 'HTTP_HOST' => 'localhost']);
$request->setLaravelSession($app['session.store']);
$app['auth']->guard('admin')->setUser(\App\Models\Admin::find($adminId));
\Illuminate\Support\Facades\Cache::put('host_agency', 1);

$response = $kernel->handle($request);
$GLOBALS['__probe_status'] = $response->getStatusCode();
$GLOBALS['__probe_finished'] = true;
echo substr((string) $response->getContent(), 0, 300);
