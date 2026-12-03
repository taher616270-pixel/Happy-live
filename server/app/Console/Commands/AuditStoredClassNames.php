<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Read-only: finds PHP class names stored as data (the morph columns: *_type) whose class no longer exists in the code. A class moved from app/ into a
 * module leaves its old name in rows that already exist (notifications.notifiable_type, personal_access_tokens.tokenable_type ...);
 * the first morphTo on such a row throws class-not-found. Run it on a copy of the database before a rollout; every line it prints needs a data
 * migration that rewrites the value (never an alias of the old class).
 *
 *   php artisan appgo:audit-stored-classes            lists table.column, the value, how many rows
 *   php artisan appgo:audit-stored-classes --json     the same as JSON
 */
class AuditStoredClassNames extends Command
{
    protected $signature = 'appgo:audit-stored-classes {--json : print JSON}';

    protected $description = 'Read-only: stored class names (morph *_type columns) whose class no longer exists';

    public function handle(): int
    {
        // a runaway scan must die by itself: MySQL names the limit max_execution_time (ms), MariaDB max_statement_time (s)
        foreach (['SET SESSION max_execution_time=20000', 'SET SESSION max_statement_time=20'] as $limit) {
            try {
                DB::statement($limit);
            } catch (\Throwable $e) {
                // the other server family
            }
        }

        $columns = DB::select(
            "SELECT TABLE_NAME t, COLUMN_NAME c FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND (COLUMN_NAME LIKE '%\\_type' OR COLUMN_NAME LIKE '%\\_class' OR COLUMN_NAME IN ('model', 'class'))
               AND DATA_TYPE IN ('varchar', 'char', 'text', 'tinytext') AND TABLE_NAME NOT IN ('migrations')"
        );

        $missing = [];
        foreach ($columns as $col) {
            $table = (string) $col->t;
            $column = (string) $col->c;
            $rows = DB::select("SELECT `{$column}` v, COUNT(*) n FROM `{$table}` WHERE `{$column}` LIKE 'App\\\\\\\\%' OR `{$column}` LIKE 'Modules\\\\\\\\%' GROUP BY `{$column}`");
            foreach ($rows as $r) {
                $value = (string) $r->v;
                if (! class_exists($value) && ! interface_exists($value) && ! enum_exists($value)) {
                    $missing[] = ['column' => "{$table}.{$column}", 'value' => $value, 'rows' => (int) $r->n];
                }
            }
        }

        if ($this->option('json')) {
            $this->line(json_encode($missing, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            return $missing === [] ? self::SUCCESS : self::FAILURE;
        }
        if ($missing === []) {
            $this->info('Every stored class name has a class.');

            return self::SUCCESS;
        }
        $this->table(['column', 'value', 'rows'], array_map(fn ($m) => [$m['column'], $m['value'], $m['rows']], $missing));
        $this->error(count($missing) . ' stored class name(s) point at a class that is gone: write a data migration that rewrites each value.');

        return self::FAILURE;
    }
}
