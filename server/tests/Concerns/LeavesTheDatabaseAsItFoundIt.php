<?php

namespace Tests\Concerns;

use Illuminate\Support\Facades\DB;

/**
 * For a test class that COMMITS (a second PDO handle, a seeder that implicitly commits, a race worker): no transaction trait can take its
 * rows back, and on a database that is reused they pile up - 29 users, their profiles, a role and a permission per run, or, worse, a seeded row the test deleted for its own purpose (admin_users id 1).
 *
 * The class calls rememberTheDatabase() in setUp(). The first call keeps every table as it stands; when the class ends, each table whose
 * checksum moved is put back row for row, and the class fails if a single table still differs. What the test needs is committed data,
 * what it leaves behind is not.
 */
trait LeavesTheDatabaseAsItFoundIt
{
    /** @var ?array{class: string, conn: array<string, mixed>, rows: array<string, list<array<string, mixed>>>, checksums: array<string, ?string>} */
    private static ?array $found = null;

    /** @var list<string> the tables that differed when the class ended, before the restore */
    private static array $leaked = [];

    /** what leaksAreErrors() classes fail with: the class, the tables and the rows themselves (no text that could be a secret) */
    private static string $leakReport = '';

    protected function rememberTheDatabase(): void
    {
        if (self::$found !== null) {
            return;
        }

        $conn = config('database.connections.mysql');
        self::refuseAForeignDatabase($conn);
        $pdo = self::openOwnConnection($conn);
        $rows = [];
        foreach (self::tablesOf($pdo, $conn['database']) as $table) {
            try {
                $rows[$table] = $pdo->query('SELECT * FROM `' . $table . '`')->fetchAll(\PDO::FETCH_ASSOC);
            } catch (\PDOException $e) {
                // a table the data dictionary lists and the engine no longer has (a class that dropped it before this one started): there is nothing of it to keep
                if ($e->getCode() !== '42S02') {
                    throw $e;
                }
            }
        }

        self::$found = ['class' => static::class, 'conn' => $conn, 'rows' => $rows, 'checksums' => self::checksumsOf($pdo, array_keys($rows))];
    }

    public static function tearDownAfterClass(): void
    {
        $differing = self::putTheDatabaseBack();
        $leaked = self::$leaked;
        $report = self::$leakReport;
        parent::tearDownAfterClass();

        // a class that runs inside a transaction commits nothing: whatever it left is a leak of its own, and putting it back must not hide it
        if (static::leaksAreErrors() && $leaked !== []) {
            throw new \RuntimeException($report);
        }
        if ($differing !== []) {
            throw new \RuntimeException('The class ' . static::class . ' left these tables different from how it found them: ' . implode(', ', $differing));
        }
    }

    /** a class that commits on purpose (a second PDO, a race worker) only has its rows taken back; a transactional one fails on a leak */
    protected static function leaksAreErrors(): bool
    {
        return false;
    }

    /** @return list<string> the tables that still differ after the restore (none, unless the restore itself failed) */
    protected static function putTheDatabaseBack(): array
    {
        // the statics live as long as the process: a class that remembered nothing must not answer for the class before it
        self::$leaked = [];
        self::$leakReport = '';
        if (self::$found === null) {
            return [];
        }

        $found = self::$found;
        self::$found = null;
        self::refuseAForeignDatabase($found['conn']);
        $pdo = self::openOwnConnection($found['conn']);
        $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
        $now = self::checksumsOf($pdo, array_keys($found['rows']));
        self::$leaked = array_keys(array_diff_assoc($found['checksums'], $now));
        if (self::$leaked !== [] && static::leaksAreErrors()) {
            self::$leakReport = self::reportOfTheLeak($pdo, $found, self::$leaked);
        }

        foreach ($found['rows'] as $table => $rows) {
            if ($now[$table] === $found['checksums'][$table]) {
                continue;
            }
            $pdo->exec('DELETE FROM `' . $table . '`');
            self::insertAll($pdo, $table, $rows, $found['conn']['database']);
        }

        $pdo->exec('SET FOREIGN_KEY_CHECKS=1');

        return array_keys(array_diff_assoc($found['checksums'], self::checksumsOf($pdo, array_keys($found['rows']))));
    }

    /**
     * The class that leaked, the tables, and the rows that came or went, read before they are taken back. At most 20 rows a side for each table.
     *
     * @param array{class: string, rows: array<string, list<array<string, mixed>>>} $found
     * @param list<string> $tables
     */
    private static function reportOfTheLeak(\PDO $pdo, array $found, array $tables): string
    {
        $out = 'The class ' . static::class . ' leaked rows into: ' . implode(', ', $tables);
        if ($found['class'] !== static::class) {
            $out .= "\n(the database was remembered by {$found['class']}, which never put it back: the rows can be of that class or of any class since)";
        }
        foreach ($tables as $table) {
            try {
                $now = $pdo->query('SELECT * FROM `' . $table . '`')->fetchAll(\PDO::FETCH_ASSOC);
            } catch (\PDOException $e) {
                $out .= "\n{$table}: cannot be read any more (SQLSTATE {$e->getCode()})";

                continue;
            }
            $added = self::rowsOnlyIn($now, $found['rows'][$table]);
            $gone = self::rowsOnlyIn($found['rows'][$table], $now);
            $out .= "\n{$table}: " . count($added) . ' added, ' . count($gone) . ' gone (a changed row is one of each)';
            foreach (['+' => $added, '-' => $gone] as $sign => $rows) {
                foreach (array_slice($rows, 0, 20) as $row) {
                    $out .= "\n  {$sign} " . self::rowWithoutSecrets($row);
                }
                if (count($rows) > 20) {
                    $out .= "\n  {$sign} ... and " . (count($rows) - 20) . ' more';
                }
            }
        }

        return $out;
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @param list<array<string, mixed>> $others
     * @return list<array<string, mixed>>
     */
    private static function rowsOnlyIn(array $rows, array $others): array
    {
        $seen = array_count_values(array_map('serialize', $others));

        return array_values(array_filter($rows, function (array $row) use (&$seen): bool {
            $key = serialize($row);
            if (($seen[$key] ?? 0) === 0) {
                return true;
            }
            $seen[$key]--;

            return false;
        }));
    }

    /**
     * The message ends in a CI log, so a value is shown only when it cannot be a secret: a number, a date, a lower-case word (a status, a type) or a class
     * name, and never in a column whose name says password, token, phone and the like. Any other text is its length only. A null column is left out.
     *
     * @param array<string, mixed> $row
     */
    private static function rowWithoutSecrets(array $row): string
    {
        $private = '/pass|pwd|secret|token|credential|private|api_?key|app_?key|hash|salt'
            . '|(?:^|_)(?:sign|signature|otp|pin|code|auth|session|cookie|value|payload|config|data|meta|json|body|headers?|email|phone|mobile|whatsapp|ip|address|iban|card|device)(?:_|$)/i';
        $shown = '/^(?:-?\d{1,20}(?:\.\d+)?|\d{4}-\d\d-\d\d(?: \d\d:\d\d:\d\d(?:\.\d+)?)?|[a-z][a-z_.]{0,47}|[A-Z][A-Za-z]*(?:\\\\[A-Z][A-Za-z]*)+)$/D';
        $out = [];
        foreach ($row as $column => $value) {
            if ($value === null) {
                continue;
            }
            $value = (string) $value;
            $out[] = $column . '=' . match (true) {
                preg_match($private, $column) === 1 => '(hidden)',
                preg_match($shown, $value) === 1 => $value,
                default => '(text, ' . strlen($value) . ' bytes)',
            };
        }

        return implode(', ', $out);
    }

    /**
     * This trait DELETEs and INSERTs whole tables. tests/bootstrap.php only refuses a database that is the application's own (.env) or empty,
     * so any other database would pass it: the restore itself must only ever touch a database named appgo_test[_<suffix>] or appgo_suite[_<suffix>]. A real exception, not
     * an assert(): asserts are switched off by zend.assertions=-1.
     *
     * @param array<string, mixed> $conn
     */
    private static function refuseAForeignDatabase(array $conn): void
    {
        $database = (string) ($conn['database'] ?? '');

        // appgo_test[_<suffix>] (the checkout's own) or appgo_suite[_<suffix>] (the scratch install tools/suites/run.php fills): a fixed name, never a free-form one
        if (preg_match('/^appgo_(?:test|suite)(?:_[a-z0-9]{1,20})?$/D', $database) !== 1) {
            throw new \RuntimeException("Refusing to remember or restore the database [{$database}]: LeavesTheDatabaseAsItFoundIt deletes and re-inserts whole tables and only works on a test database named appgo_test[_<suffix>] or appgo_suite[_<suffix>].");
        }
    }

    private static function openOwnConnection(array $conn): \PDO
    {
        $dsn = isset($conn['unix_socket']) && $conn['unix_socket'] !== ''
            ? 'mysql:unix_socket=' . $conn['unix_socket'] . ';dbname=' . $conn['database']
            : 'mysql:host=' . $conn['host'] . ';port=' . ($conn['port'] ?? 3306) . ';dbname=' . $conn['database'];

        return new \PDO($dsn . ';charset=' . ($conn['charset'] ?? 'utf8mb4'), $conn['username'], $conn['password'], [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);
    }

    /** @return list<string> */
    private static function tablesOf(\PDO $pdo, string $database): array
    {
        $statement = $pdo->prepare("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = 'BASE TABLE' ORDER BY TABLE_NAME");
        $statement->execute([$database]);

        return $statement->fetchAll(\PDO::FETCH_COLUMN);
    }

    /** @return array<string, ?string> */
    private static function checksumsOf(\PDO $pdo, array $tables): array
    {
        $out = [];
        foreach (array_chunk($tables, 100) as $chunk) {
            $list = implode(', ', array_map(fn ($t) => '`' . $t . '`', $chunk));
            foreach ($pdo->query('CHECKSUM TABLE ' . $list)->fetchAll(\PDO::FETCH_ASSOC) as $row) {
                $out[substr((string) strrchr($row['Table'], '.'), 1)] = $row['Checksum'] === null ? null : (string) $row['Checksum'];
            }
        }

        return $out;
    }

    private static function insertAll(\PDO $pdo, string $table, array $rows, string $database): void
    {
        if ($rows === []) {
            return;
        }

        $generated = $pdo->prepare("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND (EXTRA LIKE '%VIRTUAL GENERATED%' OR EXTRA LIKE '%STORED GENERATED%')");
        $generated->execute([$database, $table]);
        $skip = array_flip($generated->fetchAll(\PDO::FETCH_COLUMN));

        $columns = array_values(array_filter(array_keys($rows[0]), fn ($c) => ! isset($skip[$c])));
        $sql = 'INSERT INTO `' . $table . '` (' . implode(', ', array_map(fn ($c) => '`' . $c . '`', $columns)) . ') VALUES (' . implode(', ', array_fill(0, count($columns), '?')) . ')';
        $statement = $pdo->prepare($sql);
        foreach ($rows as $row) {
            $statement->execute(array_map(fn ($c) => $row[$c], $columns));
        }
    }
}
