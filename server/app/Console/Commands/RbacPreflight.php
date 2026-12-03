<?php

namespace App\Console\Commands;

use App\Admin\Controllers\MainController;
use App\Http\Middleware\EnforceResourcePermission;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use ReflectionMethod;
use RuntimeException;

/**
 * Read-only impact report for EnforceResourcePermission, safe to run against a
 * installed server database.
 *
 * Why it exists: the guard turns "no check at all" into "create-/edit-/delete-
 * is required" on 842 admin write routes. Two things can then break, and only
 * one of them is knowable from the source tree:
 *
 *   - a required slug has no admin_permissions row -> every non-platform-admin
 *     gets 403 and no grant can fix it. Deterministic from the code, so it is
 *     identical on every install.
 *   - a role holds browse-/edit- but not the exact verb slug -> that role loses
 *     screens it uses today. This depends on hand-edited grants, so it can only
 *     be measured on the instance itself. Each install carries its
 *     own edits; guessing here is how a deploy ruins an operator's day.
 *
 * Safety: the command installs a query listener that hard-fails on any
 * statement that is not a read. It writes no rows, warms no cache (grants are
 * read with plain SELECTs rather than Admin::can(), which would populate the
 * permission cache), and runs no migration.
 */
class RbacPreflight extends Command
{
    protected $signature = 'rbac:preflight
                            {--role= : Limit the per-role section to this role slug}
                            {--full : List every affected route instead of a sample}';

    protected $description = 'Read-only report: which admin write screens would start returning 403 under EnforceResourcePermission';

    /** Statements this command is allowed to issue. Anything else aborts the run. */
    private const READ_ONLY_PREFIXES = ['select', 'show', 'describe', 'desc', 'explain'];

    public function handle(): int
    {
        $this->assertReadOnly();

        $this->line('');
        $this->info('RBAC preflight - read-only');
        $this->line(sprintf('  connection : %s (%s)', DB::connection()->getName(), DB::connection()->getDriverName()));
        $this->line(sprintf('  database   : %s', DB::connection()->getDatabaseName()));

        $requirements = $this->collectRequirements();

        $this->line(sprintf('  guarded write routes : %d', count($requirements['routes'])));
        $this->line(sprintf('  distinct slugs       : %d', count($requirements['slugs'])));
        $this->line('');

        $existingSet = array_flip(DB::table('admin_permissions')->pluck('slug')->all());

        $this->reportMissingSlugs($requirements, $existingSet);
        $this->reportUngated($requirements);
        $this->reportRoles($requirements, $existingSet);

        $this->line('');
        $this->info('No rows were written. No cache was touched.');

        return self::SUCCESS;
    }

    /**
     * Hard guard: abort the whole command the moment a non-read statement is
     * issued, whoever issued it. Cheaper to trip than to explain afterwards.
     */
    private function assertReadOnly(): void
    {
        DB::listen(function ($query) {
            $head = strtolower(strtok(ltrim($query->sql), " \t\n("));

            if (! in_array($head, self::READ_ONLY_PREFIXES, true)) {
                throw new RuntimeException(
                    'rbac:preflight is read-only and a write statement was attempted: ' . $query->sql
                );
            }
        });
    }

    /**
     * Every route the guard now covers, with the slug it will demand.
     *
     * Walks the resolved route table and instantiates each controller, because
     * permission_name is assigned in the constructor on some of them and a text
     * search would miss exactly those.
     *
     * @return array{routes: array<int, array<string, string>>, slugs: array<int, string>, ungated: array<int, string>}
     */
    private function collectRequirements(): array
    {
        $routes = [];
        $slugs = [];
        $ungated = [];
        $instances = [];

        foreach (Route::getRoutes() as $route) {
            $action = $route->getAction();

            if (! isset($action['controller']) || ! str_contains($action['controller'], '@')) {
                continue;
            }

            [$class, $method] = explode('@', $action['controller'], 2);

            $prefix = EnforceResourcePermission::ACTION_PERMISSIONS[$method] ?? null;

            if ($prefix === null || ! class_exists($class) || ! is_subclass_of($class, MainController::class)) {
                continue;
            }

            $controller = $instances[$class] ??= app()->make($class);

            if ($controller->skipsResourceGuard($method)) {
                continue;
            }

            $name = trim((string) $controller->permission_name);
            $verbs = implode('|', array_diff($route->methods(), ['HEAD']));

            if ($name === '') {
                $ungated[] = sprintf('%-34s %-8s %s', class_basename($class) . '@' . $method, $verbs, $route->uri());

                continue;
            }

            $slug = $prefix . $name;
            $slugs[$slug] = true;

            $routes[] = [
                'uri'        => $route->uri(),
                'methods'    => $verbs,
                'slug'       => $slug,
                'controller' => class_basename($class),
                'enforced'   => $this->alreadyEnforces($class, $method),
            ];
        }

        ksort($slugs);
        sort($ungated);

        return ['routes' => $routes, 'slugs' => array_keys($slugs), 'ungated' => $ungated];
    }

    private function reportMissingSlugs(array $req, array $existingSet): void
    {
        $new = [];
        $preexisting = [];

        foreach ($req['routes'] as $route) {
            if (isset($existingSet[$route['slug']])) {
                continue;
            }

            if ($route['enforced']) {
                $preexisting[$route['slug']][] = $route;
            } else {
                $new[$route['slug']][] = $route;
            }
        }

        ksort($new);
        ksort($preexisting);

        $this->line('== A1. NEW 403 - slug has no admin_permissions row and nothing checked it before ==');
        $this->line('   This is the regression surface of the guard. Seed these slugs first.');
        $this->line('');
        $this->printSlugGroups($new);

        $this->line('== A2. Already 403 today - slug has no row and the action already checked it ==');
        $this->line('   Pre-existing on this instance; the guard changes nothing here.');
        $this->line('');
        $this->printSlugGroups($preexisting);
    }

    /** @param array<string, array<int, array<string, string>>> $groups */
    private function printSlugGroups(array $groups): void
    {
        if ($groups === []) {
            $this->info('   none.');
            $this->line('');

            return;
        }

        foreach ($groups as $slug => $rows) {
            $this->line(sprintf('   %-44s %d route(s)', $slug, count($rows)));

            foreach ($this->sample($rows) as $row) {
                $this->line(sprintf('       %-8s %-52s %s', $row['methods'], $row['uri'], $row['controller']));
            }
        }

        $this->line('');
        $this->line(sprintf(
            '   TOTAL: %d slug(s) over %d route(s)',
            count($groups),
            array_sum(array_map('count', $groups))
        ));
        $this->line('');
    }

    private function reportUngated(array $req): void
    {
        $this->line('== B. Write routes the guard cannot cover (empty permission_name) ==');
        $this->line('   Unchanged by this work: there is no slug to derive, so the guard steps aside.');
        $this->line('');

        if ($req['ungated'] === []) {
            $this->info('   none.');
            $this->line('');

            return;
        }

        foreach ($req['ungated'] as $line) {
            $this->line('   ' . $line);
        }

        $this->line('');
        $this->line(sprintf('   TOTAL: %d route(s)', count($req['ungated'])));
        $this->line('');
    }

    /**
     * Per-role 200 -> 403 list.
     *
     * Mirrors App\Traits\AdminTraits\HasPermissions::can() exactly: the
     * 'administrator' and 'developer' role slugs short-circuit, so does the '*'
     * permission, and the slug comparison happens in PHP and is therefore
     * case-sensitive (a row differing only in case does NOT satisfy the gate -
     * the show-Thing trap). can() also honours direct admin_user_permissions
     * rows, but those belong to a user, not a role, so a per-role report cannot
     * include them: an admin holding a direct grant may keep a screen listed
     * here.
     */
    private function reportRoles(array $req, array $existingSet): void
    {
        $this->line('== C. Screens that go 200 -> 403 for the first time, per role ==');
        $this->line('');

        $query = DB::table('admin_roles')->orderBy('id');

        if ($slug = $this->option('role')) {
            $query->where('slug', $slug);
        }

        $roles = $query->get(['id', 'slug', 'name']);

        if ($roles->isEmpty()) {
            $this->warn('   no admin_roles rows matched - nothing to measure on this instance.');
            $this->line('');

            return;
        }

        foreach ($roles as $role) {
            $held = DB::table('admin_role_permissions as rp')
                ->join('admin_permissions as p', 'p.id', '=', 'rp.permission_id')
                ->where('rp.role_id', $role->id)
                ->pluck('p.slug')
                ->all();

            $heldSet = array_flip($held);
            $label = sprintf('%s (id %d, %d permission(s))', $role->slug ?: '(no slug)', $role->id, count($held));

            if (in_array($role->slug, ['administrator', 'developer'], true) || isset($heldSet['*'])) {
                $this->line(sprintf('   %-54s bypass (platform admin)', $label));

                continue;
            }

            $lost = [];

            foreach ($req['routes'] as $route) {
                // A route that already enforced this slug was already 403 for
                // this role, so it is not something the guard takes away.
                if ($route['enforced'] || isset($heldSet[$route['slug']])) {
                    continue;
                }

                $lost[$route['slug']][] = $route;
            }

            if ($lost === []) {
                $this->line(sprintf('   %-54s 0 screens lost', $label));

                continue;
            }

            ksort($lost);

            $this->line(sprintf(
                '   %-54s %d slug(s) / %d route(s) lost',
                $label,
                count($lost),
                array_sum(array_map('count', $lost))
            ));

            foreach ($lost as $lostSlug => $rows) {
                $grantable = isset($existingSet[$lostSlug]) ? 'grantable' : 'NO ROW - ungrantable';

                $this->line(sprintf('       %-44s %-22s %d route(s)', $lostSlug, $grantable, count($rows)));

                foreach ($this->sample($rows) as $row) {
                    $this->line(sprintf('           %-8s %s', $row['methods'], $row['uri']));
                }
            }

            $this->line('');
        }

        $this->line('');
    }

    /**
     * Does this action already reach a Permission::check on its own, without
     * the middleware?
     *
     * The answer decides whether a missing slug is a REGRESSION introduced by
     * the guard or a 403 the instance already serves today. Without the split,
     * section A reads as "this deploy breaks all of these", which is wrong and
     * would stall a deploy for no reason.
     *
     * Resolution follows PHP's real method resolution, so a controller that
     * writes `use HasResourceActions;` correctly reports false even though it
     * looks like it inherits MainController's check.
     *
     * @param  array<string, bool>  $seen  recursion guard for parent:: chains
     */
    private function alreadyEnforces(string $class, string $method, array $seen = []): bool
    {
        $key = $class . '::' . $method;

        if (isset($seen[$key]) || ! method_exists($class, $method)) {
            return false;
        }

        $seen[$key] = true;

        $reflection = new ReflectionMethod($class, $method);
        $file = $reflection->getFileName();

        if ($file === false || ! is_readable($file)) {
            return false;
        }

        $source = implode('', array_slice(
            file($file),
            $reflection->getStartLine() - 1,
            $reflection->getEndLine() - $reflection->getStartLine() + 1
        ));

        if (str_contains($source, 'Permission::check')) {
            return true;
        }

        // A thin override that delegates upwards still inherits the gate.
        if (preg_match('/parent::(\w+)\s*\(/', $source, $matches)) {
            $parent = get_parent_class($class);

            if ($parent !== false) {
                return $this->alreadyEnforces($parent, $matches[1], $seen);
            }
        }

        return false;
    }

    /**
     * @param  array<int, array<string, string>>  $rows
     * @return array<int, array<string, string>>
     */
    private function sample(array $rows): array
    {
        return $this->option('full') ? $rows : array_slice($rows, 0, 3);
    }
}
