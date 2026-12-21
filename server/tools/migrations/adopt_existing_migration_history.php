<?php


declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;

/**
 * A previous schema-dump import may have left an existing database with a
 * newly-created but empty migrations table. Replaying every historical
 * migration against live tables can alter or delete data. In that case only,
 * record the current migration filenames as already applied (metadata only);
 * the new guarded runtime-repair migration remains pending and is then run by
 * the normal artisan migrate command.
 */

require dirname(__DIR__, 2) . '/vendor/autoload.php';

$app = require dirname(__DIR__, 2) . '/bootstrap/app.php';
$kernel = $app->make(\Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

if (! Schema::hasTable('migrations')) {
    Schema::create('migrations', function (Blueprint $table): void {
        $table->increments('id');
        $table->string('migration');
        $table->integer('batch');
    });
}

if (DB::table('migrations')->exists()) {
    throw new RuntimeException('Migration history is not empty; refusing baseline adoption.');
}

$files = array_merge(
    glob(base_path('database/migrations/*.php')) ?: [],
    glob(base_path('Modules/*/Database/Migrations/*.php')) ?: [],
    glob(base_path('Modules/*/Database/Replays/*.php')) ?: [],
);

$names = [];
foreach ($files as $file) {
    $name = basename($file, '.php');
    if ($name === '2026_12_04_000001_repair_missing_runtime_tables') {
        continue;
    }
    $names[$name] = ['migration' => $name, 'batch' => 0];
}

foreach (array_chunk(array_values($names), 500) as $chunk) {
    DB::table('migrations')->insert($chunk);
}

fwrite(STDOUT, '[startup] Adopted existing schema migration ledger without executing historical migrations: ' . count($names) . " names recorded.\n");
