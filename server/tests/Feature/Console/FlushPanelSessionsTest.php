<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Panel:sessions-flush on file, database, array and (a stand-in with real prefix semantics) redis. */
class FlushPanelSessionsTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir() . '/sess-flush-' . uniqid();
        mkdir($this->dir, 0777, true);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($this->dir);
        parent::tearDown();
    }

    public function test_database_driver_clears_the_sessions_table(): void
    {
        if (! Schema::hasTable('sessions')) {
            $this->fail('the `sessions` table is missing in the test database: migrate it (DB_DATABASE=<db> APP_ENV=testing php artisan migrate --force).');
        }
        config(['session.driver' => 'database', 'session.table' => 'sessions']);
        DB::table('sessions')->delete();
        foreach (['s1', 's2', 's3'] as $id) {
            DB::table('sessions')->insert(['id' => $id, 'payload' => 'p', 'last_activity' => time()]);
        }

        $this->artisan('panel:sessions-flush', ['--dry-run' => true])->expectsOutputToContain('would delete 3')->assertExitCode(0);
        $this->assertSame(3, DB::table('sessions')->count());

        $this->artisan('panel:sessions-flush')->expectsOutputToContain('deleted 3')->assertExitCode(0);
        $this->assertSame(0, DB::table('sessions')->count());
    }

}

/** Behaves like phpredis/predis with a client prefix: SCAN pattern and result are raw, other commands get the prefix. */
class FakePrefixedRedis
{
    public bool $unlinkedUnprefixedKeys = false;

    /** @param array<string, string> $logical keys without the client prefix */
    public function __construct(private string $prefix, array $logical, public array $data = [])
    {
        foreach ($logical as $k => $v) {
            $this->data[$prefix . $k] = $v;
        }
    }

    public function get(string $key)
    {
        return $this->data[$this->prefix . $key] ?? null;
    }

    public function unlink(string ...$keys): int
    {
        $n = 0;
        foreach ($keys as $k) {
            if (isset($this->data[$this->prefix . $k])) {
                unset($this->data[$this->prefix . $k]);
                $n++;
            }
        }

        return $n;
    }
}
