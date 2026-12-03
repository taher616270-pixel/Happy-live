<?php

namespace App\Console\Commands;

use App\Services\SettingsService;
use App\Support\Secrets\SecretKeys;
use App\Support\Secrets\SecretVault;
use App\Support\SettingsGuard;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Turns the plain-text secrets of the settings table into envelopes (SecretVault). A data script: it is run by hand, once per server, by whoever the
 * owner clears for that server - never by a migration and never by a deploy.
 *
 *   php artisan secrets:encrypt                        counts what it would do and writes nothing (the default)
 *   php artisan secrets:encrypt --apply --expect=N --db=NAME
 *
 * --apply needs --expect (the number of plain rows the dry run counted: any other number stops it before the first write) and --db (the database it
 * is allowed to write to: the connection must be on it). Every row is: written to the undo log (0600, fsync) first, encrypted, opened again and
 * compared with the original, and updated only where the row still holds the value that was read (compare-and-swap). Nothing prints a value, a hash or a
 * piece of one. Exit 0 only when no row is unreadable, no update was lost and the count is the expected one.
 */
class SecretsEncryptCommand extends Command
{
    protected $signature = 'secrets:encrypt
        {--apply : write the envelopes (without it nothing is written)}
        {--dry-run : count only (the default; named so a script can say it)}
        {--expect= : the number of plain-text rows the dry run counted (required with --apply)}
        {--db= : the database name this run may write to (required with --apply)}';

    protected $description = 'Encrypt the plain-text secret settings (dry run unless --apply, with --expect and --db)';

    /** @var array<string, array<string, int>> key => counts */
    private array $counts = [];

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');
        if ($apply && $this->option('dry-run')) {
            $this->error('--apply and --dry-run exclude each other.');

            return self::FAILURE;
        }

        if ($apply && ($refusal = $this->refusal()) !== null) {
            $this->error($refusal);

            return self::FAILURE;
        }

        $this->limitSelect();
        $rows = DB::table('settings')->whereIn('key', SecretKeys::all())->orderBy('id')->get(['id', 'key', 'value']);

        $plain = [];
        foreach ($rows as $row) {
            $key = strtolower((string) $row->key);
            $kind = $this->classify($row->key, $row->value);
            $this->count($key, $kind);
            if ($kind === 'plain') {
                $plain[] = $row;
            }
            if ((string) $row->key !== $key) {
                $this->count($key, 'other-case-spelling');
            }
        }

        $expect = $this->option('expect');
        if ($expect !== null && (int) $expect !== count($plain)) {
            $this->table(['key', 'plain', 'envelope', 'empty', 'unreadable'], $this->summary());
            $this->error('The count is ' . count($plain) . ' plain row(s) and --expect says ' . (int) $expect . ': nothing was written.');

            return self::FAILURE;
        }

        $mismatch = 0;
        if ($apply && $plain !== [] && is_file($this->undoPath())) {
            $this->error('The undo log ' . basename($this->undoPath()) . ' already exists: it is never written over. Move it away (it holds the clear values) after checking what it says. Nothing was written.');

            return self::FAILURE;
        }
        if ($apply) {
            $mismatch = $this->encryptRows($plain);
            $this->forgetCaches($plain);
        }

        $this->table(['key', 'plain', 'envelope', 'empty', 'unreadable', 'encrypted', 'cas-lost', 'other-case'], $this->summary());
        $total = fn (string $c): int => array_sum(array_column($this->counts, $c));
        $this->line(($apply ? 'Applied' : 'Dry run (nothing written)') . ': plain=' . $total('plain') . ' encrypted=' . $total('encrypted') . ' already-enc=' . $total('envelope')
            . ' empty=' . $total('empty') . ' unreadable=' . $total('unreadable') . ' cas-lost=' . $total('cas-lost') . ($apply ? ' read-back-mismatch=' . $mismatch : ''));
        if ($apply) {
            $this->warn('Flush a Redis the cache shares with other applications by hand: the keys of these secrets were forgotten here only.');
        }

        $bad = $total('unreadable') > 0 || $total('cas-lost') > 0 || $mismatch > 0;
        if ($bad) {
            $this->error('Rows are unreadable (an envelope that does not open: not touched), lost to a concurrent change, or did not read back: exit 1.');
        }

        return $bad ? self::FAILURE : self::SUCCESS;
    }

    /** @return ?string why --apply may not start */
    private function refusal(): ?string
    {
        if ($this->option('expect') === null || ! ctype_digit((string) $this->option('expect'))) {
            return '--apply needs --expect=N (the plain-text rows the dry run counted).';
        }
        $db = (string) $this->option('db');
        if ($db === '' || $db !== (string) DB::connection()->getDatabaseName()) {
            return '--apply needs --db=NAME and the connection must be on that database (it is on "' . DB::connection()->getDatabaseName() . '").';
        }
        if (! app()->environment('local', 'testing') && ($undeclared = \App\Support\Secrets\SecretInventory::undeclared()) !== []) {
            return 'These secrets are not declared in slots.data.secrets of their feature.json, so the vault would leave them in the clear: ' . implode(', ', array_keys($undeclared)) . '. Production encrypts only when the list is empty.';
        }
        if (trim((string) config('secrets.key')) === '' && ! config('secrets.derive_from_app_key')) {
            return 'SECRETS_KEY is not set: nothing is encrypted without its own key, in any environment.';
        }

        return null;
    }

    private function classify(string $key, mixed $value): string
    {
        if ($value === null || trim((string) $value) === '' || $value === SettingsGuard::SECRET_PLACEHOLDER) {
            return 'empty';
        }
        if (SecretVault::isEnvelope($value)) {
            return SecretVault::decrypt($key, (string) $value) === null ? 'unreadable' : 'envelope';
        }

        return 'plain';
    }

    /** @param list<object> $plain @return int rows that did not read back as they were */
    private function encryptRows(array $plain): int
    {
        if ($plain === []) {
            return 0;
        }

        $dir = dirname($this->undoPath());
        if (! is_dir($dir)) {
            mkdir($dir, 0700, true);
        }
        $undo = fopen($this->undoPath(), 'xb');
        if ($undo === false) {
            throw new \RuntimeException('The undo log could not be created: nothing was written.');
        }
        @chmod($this->undoPath(), 0600);

        $mismatch = 0;
        try {
            foreach ($plain as $row) {
                $key = strtolower((string) $row->key);
                $old = (string) $row->value;

                $envelope = $this->seal($key, $old);
                $back = SecretVault::decrypt($key, $envelope);
                if ($back === null || ! hash_equals($old, $back)) {
                    $mismatch++;
                    $this->count($key, 'unreadable');
                    $this->error("Row {$row->id} ({$key}): the envelope does not open to the original. Not written; the run stops.");
                    break;
                }

                // the undo line first, on disk, before the row is touched: the envelope that is about to be written (the log never holds a clear value;
                // the original is what that envelope opens to)
                fwrite($undo, json_encode(['id' => $row->id, 'key' => $row->key, 'envelope' => $envelope, 'at' => date('c')], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
                fflush($undo);
                if (function_exists('fsync')) {
                    fsync($undo);
                }

                // compare-and-swap on the exact bytes: the column's collation ignores case and trailing spaces, so "=" would match a value somebody changed
                $query = DB::table('settings')->where('id', $row->id);
                DB::getDriverName() === 'mysql' ? $query->whereRaw('BINARY `value` = BINARY ?', [$old]) : $query->where('value', $old);
                $affected = $query->update(['value' => $envelope]);
                $this->count($key, $affected === 1 ? 'encrypted' : 'cas-lost');
                if ($affected === 1) {
                    $read = $this->readBack((int) $row->id, $key);
                    if ($read === null || ! hash_equals($old, $read)) {
                        $mismatch++;
                    }
                }
            }
        } finally {
            fclose($undo);
        }

        return $mismatch;
    }

    /** the envelope of a value (a seam: a test gives it an encrypter that does not round-trip) */
    protected function seal(string $key, string $value): string
    {
        return SecretVault::encrypt($key, $value);
    }

    private function readBack(int $id, string $key): ?string
    {
        $stored = DB::table('settings')->where('id', $id)->value('value');

        return is_string($stored) ? SecretVault::decrypt($key, $stored) : null;
    }

    /** @param list<object> $plain */
    private function forgetCaches(array $plain): void
    {
        foreach ($plain as $row) {
            SettingsService::forgetSettingCaches((string) $row->key);
        }
        Cache::forget('all_settings');
    }

    private function undoPath(): string
    {
        return storage_path('app/secrets-undo/secrets-undo-' . preg_replace('/[^A-Za-z0-9_.-]/', '_', (string) DB::connection()->getDatabaseName()) . '.jsonl');
    }

    private function count(string $key, string $what): void
    {
        $this->counts[$key] ??= ['plain' => 0, 'envelope' => 0, 'empty' => 0, 'unreadable' => 0, 'encrypted' => 0, 'cas-lost' => 0, 'other-case-spelling' => 0];
        $this->counts[$key][$what] = ($this->counts[$key][$what] ?? 0) + 1;
    }

    /** @return list<array<int, mixed>> */
    private function summary(): array
    {
        $rows = [];
        ksort($this->counts);
        foreach ($this->counts as $key => $c) {
            $rows[] = [$key, $c['plain'], $c['envelope'], $c['empty'], $c['unreadable'], $c['encrypted'], $c['cas-lost'], $c['other-case-spelling']];
        }

        return $rows;
    }

    /** a select on a table that may be large and locked waits ten seconds at most (MySQL max_execution_time, MariaDB max_statement_time) */
    private function limitSelect(): void
    {
        try {
            if (DB::getDriverName() === 'mysql') {
                DB::statement(str_contains((string) DB::selectOne('select version() as v')->v, 'MariaDB') ? 'SET SESSION max_statement_time=10' : 'SET SESSION max_execution_time=10000');
            }
        } catch (\Throwable) {
            // the limit is a courtesy: a server that refuses it still gets the (small) select
        }
    }
}
