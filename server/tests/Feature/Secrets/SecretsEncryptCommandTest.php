<?php

namespace Tests\Feature\Secrets;

use App\Console\Commands\SecretsEncryptCommand;
use App\Models\Setting;
use App\Support\Secrets\SecretKeys;
use App\Support\Secrets\SecretVault;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** secrets:encrypt: a dry run writes nothing; --apply needs --expect and --db; every row is round-tripped, compared-and-swapped and logged for undo. */
class SecretsEncryptCommandTest extends TestCase
{
    use DatabaseTransactions;

    private string $db;

    protected function setUp(): void
    {
        parent::setUp();
        SecretVault::flush();
        SecretKeys::flush();
        config(['secrets.key' => base64_encode(random_bytes(32)), 'secrets.encrypt_on_write' => false]);
        SecretKeys::declare('qa_cmd', ['qa_cmd_a', 'qa_cmd_b', 'qa_cmd_c']);
        $this->db = (string) DB::connection()->getDatabaseName();
        $this->removeUndo();
        Cache::flush();
    }

    protected function tearDown(): void
    {
        $this->removeUndo();
        SecretVault::flush();
        SecretKeys::flush();
        Cache::flush();
        parent::tearDown();
    }

    private function undoPath(): string
    {
        return storage_path('app/secrets-undo/secrets-undo-' . preg_replace('/[^A-Za-z0-9_.-]/', '_', $this->db) . '.jsonl');
    }

    private function removeUndo(): void
    {
        if (isset($this->db) && is_file($this->undoPath())) {
            unlink($this->undoPath());
        }
    }

    private function row(string $key, ?string $value): int
    {
        return (int) DB::table('settings')->insertGetId(['key' => $key, 'value' => $value, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function raw(string $key): ?string
    {
        return DB::table('settings')->where('key', $key)->value('value');
    }

    private function exec(array $options = []): array
    {
        $code = Artisan::call('secrets:encrypt', $options);

        return [$code, Artisan::output()];
    }

    private function apply(int $expect, array $more = []): array
    {
        return $this->exec(['--apply' => true, '--expect' => (string) $expect, '--db' => $this->db] + $more);
    }

    public function test_a_dry_run_counts_and_writes_nothing(): void
    {
        $this->row('qa_cmd_a', 'plain-a');
        $this->row('qa_cmd_b', '');

        [$code, $out] = $this->exec();

        $this->assertSame(0, $code);
        $this->assertStringContainsString('Dry run (nothing written)', $out);
        $this->assertStringContainsString('plain=1', $out);
        $this->assertSame('plain-a', $this->raw('qa_cmd_a'));
        $this->assertFileDoesNotExist($this->undoPath());
        $this->assertStringNotContainsString('plain-a', $out, 'no value is ever printed');
    }

    public function test_apply_encrypts_every_plain_row_and_skips_the_empty_and_unrelated(): void
    {
        $this->row('qa_cmd_a', 'plain-a');
        $this->row('qa_cmd_b', 'plain-b');
        $this->row('qa_cmd_c', null);
        $this->row('qa_cmd_not_declared', 'visible');

        [$code, $out] = $this->apply(2);

        $this->assertSame(0, $code, $out);
        foreach (['qa_cmd_a' => 'plain-a', 'qa_cmd_b' => 'plain-b'] as $key => $secret) {
            $this->assertStringStartsWith('enc:v1:', (string) $this->raw($key));
            $this->assertSame($secret, SecretVault::decrypt($key, (string) $this->raw($key)));
            $this->assertStringNotContainsString($secret, $out);
        }
        $this->assertNull($this->raw('qa_cmd_c'));
        $this->assertSame('visible', $this->raw('qa_cmd_not_declared'));
        $this->assertSame('plain-a', Setting::where('key', 'qa_cmd_a')->first()->value, 'the code reads what was encrypted');
    }

    public function test_the_undo_log_is_written_first_private_and_holds_the_envelope_not_the_original(): void
    {
        $this->row('qa_cmd_a', 'plain-a');

        $this->apply(1);

        $this->assertFileExists($this->undoPath());
        $line = json_decode((string) file($this->undoPath())[0], true);
        $this->assertSame('qa_cmd_a', $line['key']);
        $this->assertArrayNotHasKey('value', $line, 'the log holds no clear value');
        $this->assertSame('plain-a', SecretVault::decrypt('qa_cmd_a', $line['envelope']), 'what the envelope opens to is the original');
        if (DIRECTORY_SEPARATOR === '/') {
            $this->assertSame('0600', substr(sprintf('%o', fileperms($this->undoPath())), -4));
        }
    }

    public function test_running_it_again_finds_nothing_to_do_and_encrypts_nothing_twice(): void
    {
        $this->row('qa_cmd_a', 'plain-a');
        $this->apply(1);
        $once = $this->raw('qa_cmd_a');

        [$code, $out] = $this->apply(0);

        $this->assertSame(0, $code, $out);
        $this->assertSame($once, $this->raw('qa_cmd_a'), 'an envelope is skipped, not wrapped again');
        $this->assertStringContainsString('already-enc=1', $out);
    }

    public function test_apply_refuses_without_expect_or_with_a_wrong_expect_or_db(): void
    {
        $this->row('qa_cmd_a', 'plain-a');

        [$code] = $this->exec(['--apply' => true, '--db' => $this->db]);
        $this->assertSame(1, $code, 'no --expect');
        [$code] = $this->exec(['--apply' => true, '--expect' => '1']);
        $this->assertSame(1, $code, 'no --db');
        [$code] = $this->exec(['--apply' => true, '--expect' => '1', '--db' => 'some_other_database']);
        $this->assertSame(1, $code, 'the connection is not on that database');
        [$code, $out] = $this->apply(5);
        $this->assertSame(1, $code, $out);

        $this->assertSame('plain-a', $this->raw('qa_cmd_a'), 'nothing was written');
        $this->assertFileDoesNotExist($this->undoPath());
    }

    public function test_an_envelope_that_does_not_open_is_reported_and_left_alone_and_the_exit_is_not_zero(): void
    {
        $this->row('qa_cmd_a', 'plain-a');
        $this->row('qa_cmd_b', SecretVault::encrypt('qa_cmd_b', 'sealed'));
        $b = $this->raw('qa_cmd_b');
        config(['secrets.key' => base64_encode(random_bytes(32))]);
        SecretVault::flush();
        $this->row('qa_cmd_c', 'enc:v1:garbage-that-is-no-envelope');

        [$code, $out] = $this->apply(1);

        $this->assertSame(1, $code, $out);
        $this->assertStringContainsString('unreadable=2', $out);
        $this->assertSame($b, $this->raw('qa_cmd_b'));
        $this->assertSame('enc:v1:garbage-that-is-no-envelope', $this->raw('qa_cmd_c'));
    }

    public function test_a_row_changed_between_the_read_and_the_write_is_not_overwritten(): void
    {
        $id = $this->row('qa_cmd_a', 'plain-a');
        $done = false;
        DB::listen(function ($query) use (&$done, $id): void {
            if (! $done && str_contains($query->sql, 'from `settings`') && str_contains($query->sql, 'order by `id`')) {
                $done = true;
                // somebody saves the key between the read and the write
                DB::table('settings')->where('id', $id)->update(['value' => 'changed-by-someone-else']);
            }
        });

        [$code, $out] = $this->apply(1);

        $this->assertSame(1, $code, $out);
        $this->assertStringContainsString('cas-lost=1', $out);
        $this->assertSame('changed-by-someone-else', $this->raw('qa_cmd_a'), 'the compare-and-swap kept the newer value');
    }

    public function test_an_encrypter_that_does_not_round_trip_writes_nothing_and_fails(): void
    {
        $this->row('qa_cmd_a', 'plain-a');
        Artisan::registerCommand(new class extends SecretsEncryptCommand {
            protected function seal(string $key, string $value): string
            {
                return SecretVault::encrypt($key, $value . ' (a different value)');
            }
        });

        [$code, $out] = $this->apply(1);

        $this->assertSame(1, $code, $out);
        $this->assertSame('plain-a', $this->raw('qa_cmd_a'), 'the envelope did not open to the original: the row was not touched');
    }

    public function test_apply_never_overwrites_an_undo_log_that_is_there(): void
    {
        $this->row('qa_cmd_a', 'plain-a');
        @mkdir(dirname($this->undoPath()), 0700, true);
        file_put_contents($this->undoPath(), "earlier run\n");

        [$code, $out] = $this->apply(1);

        $this->assertSame(1, $code, $out);
        $this->assertSame("earlier run\n", file_get_contents($this->undoPath()));
        $this->assertSame('plain-a', $this->raw('qa_cmd_a'));
    }

    public function test_production_without_a_secrets_key_refuses(): void
    {
        $this->row('qa_cmd_a', 'plain-a');
        config(['secrets.key' => null]);
        SecretVault::flush();
        $this->app['env'] = 'production';

        [$code] = $this->apply(1);

        $this->assertSame(1, $code);
        $this->assertSame('plain-a', $this->raw('qa_cmd_a'));
    }

    public function test_a_second_spelling_of_the_key_is_encrypted_too(): void
    {
        $this->row('qa_cmd_a', 'plain-a');
        DB::table('settings')->insert(['key' => 'QA_CMD_A', 'value' => 'plain-upper', 'created_at' => now(), 'updated_at' => now()]);

        // settings.key is utf8mb4_unicode_ci: the select finds both spellings and reports the other one
        [$code, $out] = $this->exec();

        $this->assertSame(0, $code, $out);
        $this->assertStringContainsString('plain=2', $out);
    }
}
