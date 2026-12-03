<?php

namespace Modules\Wallet\Tests\Feature\Regression;

use Illuminate\Support\Facades\Route;
use Modules\Wallet\Tests\Support\BalanceWritingControllerMethods as Scanner;
use Tests\TestCase;

/**
 * #629 guard. UsersChargeController::chargeUser() (increment('coin_balance', remaining_diamond * 0.5), no cap, no lock) and
 * CleanupDuplicateOrdersJob's dispatcher sat for months with no route, no schedule, no menu entry and no caller: dead
 * code that writes the coin balance, one `Route::` line away from a live money hole. A public controller method that
 * writes users.coin_balance must be reached: by a route, or by a call from other (non-comment, non-test) code. Delete it, or route
 * it behind the guards the live money paths have.
 *
 * Scans every file under a `Controllers` directory of app/ and Modules/ (comments ignored); the routed set comes from
 * the real route collection (web + api + admin + module routes). "Called" is by NAME (->name, ::name, 'name',
 * 'Class@name') in app/ Modules/ routes/ config/ database/ bootstrap/ outside the declaration: a name shared with an
 * unrelated live method hides a dead one, so give a money method a name nobody else uses.
 */
class ControllerMethodsWithoutRouteDoNotWriteBalanceTest extends TestCase
{
    /** Reached some way a name search cannot see (dynamic dispatch). Empty on purpose: every entry needs a reason next to it. */
    private const REACHED_DYNAMICALLY = [];

    /** @return array<string, true> lowercase "class@method" of everything a route reaches */
    private function routed(): array
    {
        $set = [];
        foreach (Route::getRoutes() as $route) {
            $controller = $route->getAction('controller');
            if (! is_string($controller)) {
                continue; // closure
            }
            $set[strtolower(str_contains($controller, '@') ? $controller : $controller . '@__invoke')] = true;
        }

        return $set;
    }

    /** @return list<string> */
    private function controllerFiles(): array
    {
        $files = [];
        foreach ([base_path('app'), base_path('Modules')] as $root) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $f) {
                $p = str_replace('\\', '/', $f->getPathname());
                if ($f->isFile() && $f->getExtension() === 'php' && preg_match('#/Controllers/#', $p)) {
                    $files[] = $p;
                }
            }
        }
        sort($files);

        return $files;
    }

    /** @return list<string> */
    private function codeFiles(): array
    {
        $files = [];
        foreach (['app', 'Modules', 'routes', 'config', 'database', 'bootstrap'] as $dir) {
            $root = base_path($dir);
            if (! is_dir($root)) {
                continue;
            }
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $f) {
                if ($f->isFile() && $f->getExtension() === 'php') {
                    $files[] = $f->getPathname();
                }
            }
        }

        return $files;
    }

    public function test_no_unreached_public_controller_method_writes_the_coin_balance(): void
    {
        $routed = $this->routed();
        if (count($routed) <= 500) {
            $this->markTestSkipped('a whole-server property: it reads the routes of every feature, and this server has the wallet alone');
        }
        $this->assertGreaterThan(500, count($routed), 'the route collection must be loaded (web + api + admin + modules)');

        $files = $this->controllerFiles();
        $this->assertGreaterThan(100, count($files), 'controller scan found too few files');

        $candidates = [];
        foreach ($files as $file) {
            foreach (Scanner::inFile($file) as $m) {
                if (! isset($routed[strtolower($m['class'] . '@' . $m['method'])]) && ! in_array($m['class'] . '::' . $m['method'], self::REACHED_DYNAMICALLY, true)) {
                    $candidates[] = $m + ['file' => $file];
                }
            }
        }

        $dead = [];
        if ($candidates) {
            $used = Scanner::usedNames($this->codeFiles());
            foreach ($candidates as $m) {
                if (($used[strtolower($m['method'])] ?? 0) === 0) {
                    $dead[] = $m['class'] . '::' . $m['method'] . '() ' . basename($m['file']) . ':' . $m['line'] . '  [' . $m['hit'] . ']';
                }
            }
        }

        $this->assertSame([], $dead, "public controller methods with no route that write users.coin_balance:\n" . implode("\n", $dead));
    }

    public function test_the_scanner_flags_each_balance_write_shape_and_ignores_comments_private_and_clean_methods(): void
    {
        $src = <<<'PHP'
<?php
namespace Fixture\Http\Controllers;

class DeadMoney
{
    public function incr() { $u = 1; $u->increment('coin_balance', 5); }
    public function decr() { User::where('id', 1)->decrement("coin_balance", 5); }
    public function plus() { $user->coin_balance += 10; }
    public function sql() { DB::statement("UPDATE users SET coin_balance = coin_balance + 5 WHERE id = 1"); }
    public function raw() { User::where('id', 1)->update(['coin_balance' => DB::raw('coin_balance + 5')]); }
    public function viaBraces($x) { $s = "id {$x}"; if ($x) { $y = "{$x}"; } $user->increment('coin_balance', 1); }
    public function clean() { return 1; }
    public function other() { $user->increment('diamond_balance', 5); }
    public function commented() { // $user->increment('coin_balance', 1);
        /* $user->coin_balance -= 5; */ return 1; }
    private function hidden() { $user->increment('coin_balance', 1); }
    protected function guarded() { $user->increment('coin_balance', 1); }
    public static function stat() { $user->increment('coin_balance', 1); }
}
PHP;
        $base = tempnam(sys_get_temp_dir(), 'bwc');
        $path = $base . '.php';
        file_put_contents($path, $src);

        try {
            $names = array_column(Scanner::inFile($path), 'method');
        } finally {
            @unlink($path);
            @unlink($base);
        }

        sort($names);
        $this->assertSame(['decr', 'incr', 'plus', 'raw', 'sql', 'stat', 'viaBraces'], $names);
    }
}
