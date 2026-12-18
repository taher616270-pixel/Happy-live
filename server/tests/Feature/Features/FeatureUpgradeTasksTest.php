<?php

declare(strict_types=1);

namespace Tests\Feature\Features;

use App\Features\FeatureInstaller;
use App\Features\FeatureValidator;
use App\Features\FirstPartyCatalogue;
use App\Features\OctaneReloader;
use App\Features\UpgradeTaskFailed;
use App\Features\UpgradeTasks;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\TestCase;

/**
 * slots.data.upgrade_tasks: a feature names classes that run ONCE after its migrations, in feature:install and in feature:upgrade --apply; the
 * base records each in feature_upgrade_tasks when it returns, and never runs it again; a task that throws stops the run and is not recorded.
 * The module lives in a throw-away folder; its task counts its runs in a static (a task that is not run again leaves the count where it was).
 */
final class FeatureUpgradeTasksTest extends TestCase
{
    private const TASK = 'Modules\\Jtut\\Database\\UpgradeTasks\\CountsItsRuns';

    private const SECOND = 'Modules\\Jtut\\Database\\UpgradeTasks\\SecondTask';

    private const WRITES_NEXT = 'Modules\\Jtut\\Database\\UpgradeTasks\\WritesTheNextOne';

    private const ITSELF = 'Modules\\Jtut\\Database\\UpgradeTasks\\RecordsItself';

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = sys_get_temp_dir() . '/upgrade-tasks-' . bin2hex(random_bytes(5));
        mkdir($this->root . '/Modules/Jtut/Database/UpgradeTasks', 0777, true);
        file_put_contents($this->root . '/modules_statuses.json', '{}');
        config(['modules.activators.file.statuses-file' => $this->root . '/modules_statuses.json']);
        $this->app->instance(OctaneReloader::class, new class() extends OctaneReloader {
            protected function running(): bool
            {
                return false;
            }
        });
        DB::table('feature_upgrade_tasks')->where('feature_slug', 'jtut')->delete();

        $file = $this->root . '/Modules/Jtut/Database/UpgradeTasks/CountsItsRuns.php';
        file_put_contents($file, <<<'PHP'
<?php

namespace Modules\Jtut\Database\UpgradeTasks;

use App\Contracts\FeatureUpgradeTask;

final class CountsItsRuns implements FeatureUpgradeTask
{
    public static int $runs = 0;

    public static bool $fails = false;

    public function run(): int
    {
        if (self::$fails) {
            throw new \RuntimeException('the registry is not ready');
        }
        self::$runs++;

        return 7;
    }
}
PHP);
        if (! class_exists(self::TASK, false)) {
            require $file;
        }
        $this->task()::$runs = 0;
        $this->task()::$fails = false;

        $this->makeTask('SecondTask', "public static int \$runs = 0;\n    public static bool \$fails = false;\n    public function run(): int\n    {\n        if (self::\$fails) {\n            throw new \\RuntimeException('the second one is not ready');\n        }\n        self::\$runs++;\n\n        return 3;\n    }");
        // as if another server finished the next task while this one was busy with this one
        $this->makeTask('WritesTheNextOne', "public static int \$runs = 0;\n    public function run(): int\n    {\n        self::\$runs++;\n        \\Illuminate\\Support\\Facades\\DB::table('feature_upgrade_tasks')->insert(['feature_slug' => 'jtut', 'task' => '" . self::SECOND . "', 'result' => 9, 'ran_at' => now()]);\n\n        return 1;\n    }");
        // as if a run that did not wait for the lock recorded this very task first
        $this->makeTask('RecordsItself', "public static int \$runs = 0;\n    public function run(): int\n    {\n        self::\$runs++;\n        \\Illuminate\\Support\\Facades\\DB::table('feature_upgrade_tasks')->insert(['feature_slug' => 'jtut', 'task' => '" . self::ITSELF . "', 'result' => 9, 'ran_at' => now()]);\n\n        return 5;\n    }");
        foreach ([self::SECOND, self::WRITES_NEXT, self::ITSELF] as $class) {
            $class::$runs = 0;
        }
        $second = self::SECOND;
        $second::$fails = false;
    }

    private function makeTask(string $name, string $body): void
    {
        $file = $this->root . "/Modules/Jtut/Database/UpgradeTasks/{$name}.php";
        file_put_contents($file, "<?php\n\nnamespace Modules\\Jtut\\Database\\UpgradeTasks;\n\nuse App\\Contracts\\FeatureUpgradeTask;\n\nfinal class {$name} implements FeatureUpgradeTask\n{\n    {$body}\n}\n");
        if (! class_exists('Modules\\Jtut\\Database\\UpgradeTasks\\' . $name, false)) {
            require $file;
        }
    }

    protected function tearDown(): void
    {
        DB::table('feature_upgrade_tasks')->where('feature_slug', 'jtut')->delete();
        DB::table('app_features')->where('slug', 'jtut')->delete();
        $this->rm($this->root);
        parent::tearDown();
    }

    /** @return class-string */
    private function task(): string
    {
        return self::TASK;
    }

    private function rm(string $p): void
    {
        if (is_dir($p)) {
            foreach (scandir($p) as $f) {
                if ($f !== '.' && $f !== '..') {
                    $this->rm($p . '/' . $f);
                }
            }
            @rmdir($p);
        } elseif (is_file($p)) {
            @unlink($p);
        }
    }

    private function installer(): FeatureInstaller
    {
        $catalogue = new FirstPartyCatalogue(['jtut' => ['module' => null, 'sha256' => null], 'jtuu' => ['module' => null, 'sha256' => null]]);
        foreach (['jtut' => 'Jtut', 'jtuu' => 'Jtuu'] as $slug => $dir) {
            if (is_dir($this->root . '/Modules/' . $dir)) {
                $catalogue = $catalogue->with($slug, $dir, FirstPartyCatalogue::contentHash($this->root . '/Modules/' . $dir));
            }
        }

        return new FeatureInstaller($this->root . '/Modules', $this->root . '/modules_statuses.json', null, $catalogue);
    }

    /** a second feature with no task, to see that the failure of the first does not stop it */
    private function writeOther(string $version): void
    {
        @mkdir($this->root . '/Modules/Jtuu', 0777, true);
        $m = $this->manifest($version, []);
        $m['slug'] = 'jtuu';
        $m['name'] = ['key' => 'jtuu::feature.name'];
        $m['description'] = ['key' => 'jtuu::feature.description'];
        unset($m['slots']);
        file_put_contents($this->root . '/Modules/Jtuu/feature.json', json_encode($m));
        \Tests\Support\FeatureFixture::complete($this->root . '/Modules/Jtuu');
    }

    private function manifest(string $version, array $tasks): array
    {
        return [
            'contract' => '2.1', 'slug' => 'jtut', 'kind' => 'feature', 'version' => $version,
            'name' => ['key' => 'jtut::feature.name'], 'description' => ['key' => 'jtut::feature.description'],
            'slots' => ['data' => ['upgrade_tasks' => $tasks]],
        ];
    }

    private function write(string $version, array $tasks): void
    {
        file_put_contents($this->root . '/Modules/Jtut/feature.json', json_encode($this->manifest($version, $tasks)));
        \Tests\Support\FeatureFixture::complete($this->root . '/Modules/Jtut');
        $this->app->bind(FeatureInstaller::class, fn ($app, array $params) => $this->installer());
    }

    private function install(): array
    {
        $plan = $this->installer()->plan('jtut');
        $this->assertSame([], $plan['errors'], json_encode($plan['errors']));

        return $this->installer()->apply($plan);
    }

    private function upgrade(bool $apply = true): array
    {
        $exit = Artisan::call('feature:upgrade', ['--all' => true] + ($apply ? ['--apply' => true] : []), $out = new BufferedOutput());

        return [$exit, $out->fetch()];
    }

    private function ledger(): int
    {
        return DB::table('feature_upgrade_tasks')->where('feature_slug', 'jtut')->count();
    }

    public function test_an_install_runs_the_task_once_and_records_it(): void
    {
        $this->write('1.0.0', [self::TASK]);

        $done = $this->install();

        $this->assertSame(1, $this->task()::$runs);
        $this->assertSame([self::TASK => 7], $done['upgrade_tasks']);
        $this->assertSame(1, $this->ledger());
        $this->assertSame(7, (int) DB::table('feature_upgrade_tasks')->where('feature_slug', 'jtut')->value('result'));
    }

    public function test_an_upgrade_after_the_install_does_not_run_it_again(): void
    {
        $this->write('1.0.0', [self::TASK]);
        $this->install();

        [$exit, $text] = $this->upgrade();
        $this->assertSame(0, $exit, $text);
        [$exit, $text] = $this->upgrade();
        $this->assertSame(0, $exit, $text);

        $this->assertSame(1, $this->task()::$runs, 'a recorded task ran again');
        $this->assertSame(1, $this->ledger());
        $this->assertStringNotContainsString('  ran  ', $text);
    }

    public function test_a_task_a_new_version_declares_runs_once_in_the_upgrade(): void
    {
        $this->write('1.0.0', []);
        $this->install();
        $this->assertSame(0, $this->task()::$runs);

        $this->write('1.1.0', [self::TASK]);
        [$exit, $text] = $this->upgrade();

        $this->assertSame(0, $exit, $text);
        $this->assertStringContainsString('jtut  ran  ' . self::TASK . '  (7)', $text);
        $this->assertSame(1, $this->task()::$runs);
        $this->assertSame(1, $this->ledger());

        $this->upgrade();
        $this->assertSame(1, $this->task()::$runs, 'the second upgrade ran it again');
    }

    public function test_the_dry_run_names_the_task_and_runs_nothing(): void
    {
        $this->write('1.0.0', []);
        $this->install();
        $this->write('1.1.0', [self::TASK]);

        [$exit, $text] = $this->upgrade(false);

        $this->assertSame(0, $exit, $text);
        $this->assertStringContainsString('jtut  would run  ' . self::TASK, $text);
        $this->assertSame(0, $this->task()::$runs);
        $this->assertSame(0, $this->ledger());
    }

    public function test_the_dry_run_before_the_ledger_table_exists_names_every_declared_task_instead_of_failing(): void
    {
        $this->write('1.0.0', []);
        $this->install();
        $this->write('1.1.0', [self::TASK, self::SECOND]);
        // an upgrade checked before `migrate` ran: the table of the ledger is not there yet
        Schema::rename('feature_upgrade_tasks', 'feature_upgrade_tasks_jt_away');

        try {
            [$exit, $text] = $this->upgrade(false);
        } finally {
            Schema::rename('feature_upgrade_tasks_jt_away', 'feature_upgrade_tasks');
        }

        $this->assertSame(0, $exit, $text);
        $this->assertStringContainsString('jtut  would run  ' . self::TASK, $text);
        $this->assertStringContainsString('jtut  would run  ' . self::SECOND, $text);
        $this->assertSame(0, $this->task()::$runs);
    }

    public function test_a_failing_task_stops_its_feature_only_is_not_recorded_and_runs_again_when_the_cause_is_gone(): void
    {
        $this->write('1.0.0', []);
        $this->writeOther('1.0.0');
        $this->installer()->apply($this->installer()->plan('jtut'));
        $this->installer()->apply($this->installer()->plan('jtuu'));
        $this->write('1.1.0', [self::TASK]);
        $this->writeOther('1.1.0');
        $this->task()::$fails = true;
        $versions = fn () => \App\Features\InstalledVersions::besideStatuses($this->root . '/modules_statuses.json')->all();

        [$exit, $text] = $this->upgrade();

        $this->assertSame(1, $exit, $text);
        $this->assertStringContainsString('jtut failed and was not recorded: the registry is not ready', str_replace(self::TASK . ' of ', '', $text));
        $this->assertStringContainsString('Not upgraded: jtut.', $text);
        $this->assertSame(0, $this->ledger(), 'a failed task was recorded');
        $this->assertSame('1.0.0', $versions()['jtut'] ?? null, 'the version moved on past a failed task');
        $this->assertSame('1.1.0', $versions()['jtuu'] ?? null, 'the failure of the first feature stopped the second');

        $this->task()::$fails = false;
        [$exit, $text] = $this->upgrade();

        $this->assertSame(0, $exit, $text);
        $this->assertSame(1, $this->task()::$runs);
        $this->assertSame(1, $this->ledger());
    }

    public function test_a_failing_task_stops_the_install_before_the_module_is_switched_on(): void
    {
        $this->write('1.0.0', [self::TASK]);
        $this->task()::$fails = true;

        try {
            $this->install();
            $this->fail('the install went on past a failing task');
        } catch (UpgradeTaskFailed $e) {
            $this->assertStringContainsString('the registry is not ready', $e->getMessage());
        }

        $this->assertSame(0, $this->ledger());
        $this->assertSame([], $this->installer()->installed('jtut'), 'the module was switched on');
        $statuses = json_decode((string) file_get_contents($this->root . '/modules_statuses.json'), true);
        $this->assertNotTrue($statuses['Jtut'] ?? false, 'modules_statuses.json shows the module enabled while its task failed');
        $this->assertSame(0, DB::table('app_features')->where('slug', 'jtut')->count(), 'the switch row was created before the task ran');

        // and the task runs BEFORE the module is switched on: seen from inside the task
        $this->task()::$fails = false;
        $file = $this->root . '/modules_statuses.json';
        $this->makeTask('SeesTheStatuses', "public static ?array \$seen = null;\n    public function run(): int\n    {\n        self::\$seen = json_decode((string) file_get_contents('" . str_replace('\\', '/', $file) . "'), true);\n\n        return 1;\n    }");
        $this->write('1.0.0', ['Modules\\Jtut\\Database\\UpgradeTasks\\SeesTheStatuses']);
        $this->install();
        $class = 'Modules\\Jtut\\Database\\UpgradeTasks\\SeesTheStatuses';
        $this->assertNotTrue($class::$seen['Jtut'] ?? false, 'the module was already enabled when its task ran');
        $this->assertTrue(json_decode((string) file_get_contents($file), true)['Jtut'], 'and it is enabled once the install is done');
    }

    public function test_two_tasks_in_a_row_the_first_is_recorded_when_the_second_fails_and_the_rerun_runs_only_the_second(): void
    {
        $this->write('1.0.0', []);
        $this->install();
        $this->write('1.1.0', [self::TASK, self::SECOND]);
        $second = self::SECOND;
        $second::$fails = true;

        [$exit, $text] = $this->upgrade();

        $this->assertSame(1, $exit, $text);
        $this->assertSame(1, $this->task()::$runs, 'the first task ran');
        $this->assertSame([self::TASK], DB::table('feature_upgrade_tasks')->where('feature_slug', 'jtut')->pluck('task')->all(), 'only the first is recorded');

        $second::$fails = false;
        [$exit, $text] = $this->upgrade();

        $this->assertSame(0, $exit, $text);
        $this->assertSame(1, $this->task()::$runs, 'the first ran again');
        $this->assertSame(1, $second::$runs);
        $this->assertSame(2, $this->ledger());
    }

    public function test_another_run_holding_the_lock_of_the_feature_stops_this_one_before_it_runs_anything(): void
    {
        $this->write('1.0.0', []);
        $this->install();
        $this->write('1.1.0', [self::TASK]);
        config(['app.feature_upgrade_lock_wait' => 1]);
        config(['database.connections.upgrade_lock_other' => config('database.connections.' . config('database.default'))]);
        $other = DB::connection('upgrade_lock_other');
        $lock = UpgradeTasks::lockName('jtut');
        $this->assertSame(1, (int) $other->selectOne('SELECT /*+ MAX_EXECUTION_TIME(10000) */ GET_LOCK(?, 0) AS got', [$lock])->got);

        try {
            [$exit, $text] = $this->upgrade();
            $this->assertSame(1, $exit, $text);
            $this->assertStringContainsString('another run holds the lock', $text);
            $this->assertSame(0, $this->task()::$runs, 'it ran while another run held the lock');
            $this->assertSame(0, $this->ledger());
        } finally {
            $other->selectOne('SELECT /*+ MAX_EXECUTION_TIME(10000) */ RELEASE_LOCK(?) AS released', [$lock]);
        }

        [$exit, $text] = $this->upgrade();
        $this->assertSame(0, $exit, $text);
        $this->assertSame(1, $this->task()::$runs);
        $this->assertSame(1, $this->ledger());
        $this->assertSame(1, (int) DB::selectOne('SELECT /*+ MAX_EXECUTION_TIME(10000) */ IS_FREE_LOCK(?) AS free', [$lock])->free, 'the lock was not released');
        DB::purge('upgrade_lock_other');
    }

    /**
     * 12-12: GET_LOCK names are global to the MySQL server. With one name per feature, the same feature upgraded in ANOTHER database of the same server
     * (another client, or another CI run on the shared CI MySQL) made this run stop with "another run holds the lock" (a run failed so,
     * while another run held feature_upgrade:jtut at the same second). A lock held for the same feature in another database must not stop this one.
     */
    public function test_the_same_feature_locked_in_another_database_does_not_stop_this_one(): void
    {
        $this->write('1.0.0', []);
        $this->install();
        $this->write('1.1.0', [self::TASK]);
        config(['app.feature_upgrade_lock_wait' => 1]);
        config(['database.connections.upgrade_lock_other' => config('database.connections.' . config('database.default'))]);
        $other = DB::connection('upgrade_lock_other');
        $elsewhere = UpgradeTasks::lockName('jtut', 'appgo_another_client_db');
        $this->assertSame(1, (int) $other->selectOne('SELECT /*+ MAX_EXECUTION_TIME(10000) */ GET_LOCK(?, 0) AS got', [$elsewhere])->got);

        try {
            [$exit, $text] = $this->upgrade();
            $this->assertSame(0, $exit, $text);
            $this->assertSame(1, $this->task()::$runs);
            $this->assertSame(1, $this->ledger());
        } finally {
            $other->selectOne('SELECT /*+ MAX_EXECUTION_TIME(10000) */ RELEASE_LOCK(?) AS released', [$elsewhere]);
            DB::purge('upgrade_lock_other');
        }
    }

    public function test_the_lock_name_holds_the_database_and_never_passes_64_characters(): void
    {
        $this->assertSame('feature_upgrade:db1:jtut', UpgradeTasks::lockName('jtut', 'db1'));
        $this->assertNotSame(UpgradeTasks::lockName('jtut', 'db1'), UpgradeTasks::lockName('jtut', 'db2'));
        $long = UpgradeTasks::lockName(str_repeat('s', 60), 'appgo_test_fxs1');
        $this->assertLessThanOrEqual(64, strlen($long));
        $this->assertNotSame($long, UpgradeTasks::lockName(str_repeat('s', 60), 'appgo_test_fxs2'));
    }

    public function test_a_task_another_run_recorded_while_this_one_was_busy_is_not_run(): void
    {
        $this->write('1.0.0', []);
        $this->install();
        $this->write('1.1.0', [self::WRITES_NEXT, self::SECOND]);

        [$exit, $text] = $this->upgrade();

        $this->assertSame(0, $exit, $text);
        $second = self::SECOND;
        $writes = self::WRITES_NEXT;
        $this->assertSame(1, $writes::$runs);
        $this->assertSame(0, $second::$runs, 'the task recorded by the other run was run again');
        $this->assertSame(2, $this->ledger());
    }

    public function test_a_duplicate_ledger_row_at_the_end_counts_as_done_not_as_a_failure(): void
    {
        $this->write('1.0.0', []);
        $this->install();
        $this->write('1.1.0', [self::ITSELF]);

        [$exit, $text] = $this->upgrade();

        $this->assertSame(0, $exit, $text);
        $this->assertStringContainsString('jtut  ran  ' . self::ITSELF . '  (5)', $text);
        $this->assertSame(1, $this->ledger());
    }

    public function test_the_install_dry_run_names_the_tasks_it_will_run_and_runs_none(): void
    {
        $this->write('1.0.0', [self::TASK, self::SECOND]);

        $exit = Artisan::call('feature:install', ['feature' => 'jtut'], $out = new BufferedOutput());
        $text = $out->fetch();

        $this->assertSame(0, $exit, $text);
        $this->assertStringContainsString('would run upgrade task ' . self::TASK, $text);
        $this->assertStringContainsString('would run upgrade task ' . self::SECOND, $text);
        $this->assertSame(0, $this->task()::$runs);
        $this->assertSame(0, $this->ledger());
    }

    public function test_the_validator_wants_the_features_own_task_class_with_its_file_and_the_contract(): void
    {
        $this->write('1.0.0', []);
        $dir = $this->root . '/Modules/Jtut';
        $codes = function (array $tasks) use ($dir): array {
            $v = (new FeatureValidator($dir, FirstPartyCatalogue::none(), false))->validate($this->manifest('1.0.0', $tasks));

            return array_values(array_unique(array_filter(array_column($v, 'code'), fn ($c) => str_starts_with($c, 'upgrade_task'))));
        };
        file_put_contents($dir . '/Database/UpgradeTasks/NotATask.php', "<?php\n\nnamespace Modules\\Jtut\\Database\\UpgradeTasks;\n\nfinal class NotATask\n{\n}\n");
        if (! class_exists('Modules\Jtut\Database\UpgradeTasks\NotATask', false)) {
            require $dir . '/Database/UpgradeTasks/NotATask.php';
        }

        $this->assertSame([], $codes([self::TASK]));
        $this->assertSame(['upgrade_task_not_own'], $codes(['Modules\\Other\\Database\\UpgradeTasks\\CountsItsRuns']));
        $this->assertSame(['upgrade_task_not_own'], $codes(['App\\Anything']));
        $this->assertSame(['upgrade_task_file_missing'], $codes(['Modules\\Jtut\\Database\\UpgradeTasks\\Nothing']));
        $this->assertSame(['upgrade_task_not_a_task'], $codes(['Modules\\Jtut\\Database\\UpgradeTasks\\NotATask']));
        $this->assertSame(['upgrade_tasks_shape'], array_values(array_filter(
            array_column((new FeatureValidator($dir, FirstPartyCatalogue::none(), false))->validate($this->manifest('1.0.0', ['a' => 'b'])), 'code'),
            fn ($c) => $c === 'upgrade_tasks_shape'
        )));
    }
}
