<?php

declare(strict_types=1);

namespace Modules\Chat\Tests\Support;

use Illuminate\Support\Facades\DB;

trait OneScratchDatabasePerClass
{
    private static array $scratchOfClass = [];

    public static function cleansItsOwnCommittedRows(): bool
    {
        return true;
    }

    protected function openScratchOnce(string $prefix, callable $build): void
    {
        $connection = $prefix . '_scratch';
        $fresh = ! isset(self::$scratchOfClass[static::class]);
        if ($fresh) {
            self::$scratchOfClass[static::class] = 'appgo_' . $prefix . '_scratch_' . bin2hex(random_bytes(4));
            DB::statement('CREATE DATABASE `' . self::$scratchOfClass[static::class] . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        }

        $base = config('database.connections.' . config('database.default'));
        config([
            'database.connections.' . $connection => array_merge($base, ['database' => self::$scratchOfClass[static::class]]),
            'database.default' => $connection,
        ]);
        DB::purge($connection);

        if ($fresh) {
            $build();

            return;
        }

        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        foreach (DB::select("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'") as $row) {
            $table = (string) array_values((array) $row)[0];
            if (DB::table($table)->exists()) {
                DB::statement('TRUNCATE TABLE `' . $table . '`');
            }
        }
        DB::statement('SET FOREIGN_KEY_CHECKS=1');
    }

    public static function tearDownAfterClass(): void
    {
        $name = self::$scratchOfClass[static::class] ?? null;
        unset(self::$scratchOfClass[static::class]);
        if ($name !== null) {
            try {
                $pdo = new \PDO(
                    'mysql:host=' . (getenv('DB_HOST') ?: '127.0.0.1') . ';port=' . (getenv('DB_PORT') ?: '3306'),
                    getenv('DB_USERNAME') ?: 'root',
                    getenv('DB_PASSWORD') ?: '',
                    [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]
                );
                $pdo->exec('DROP DATABASE IF EXISTS `' . $name . '`');
            } catch (\Throwable) {
            }
        }

        parent::tearDownAfterClass();
    }
}
