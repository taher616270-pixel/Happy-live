<?php

namespace App\Console\Commands;

use App\Admin\Support\OperationLogMasker;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class MaskOperationLogSecrets extends Command
{
    protected $signature = 'admin:mask-operation-log-secrets
                            {--dry-run : Report what would change without writing}
                            {--chunk=500 : Rows per chunk}';

    protected $description = 'Mask passwords/secrets recorded in existing admin_operation_log rows';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $chunk = max(1, (int) $this->option('chunk'));
        $table = config('admin.database.operation_log_table', 'admin_operation_log');

        $scanned = 0;
        $updated = 0;

        DB::table($table)
            ->select(['id', 'input'])
            ->orderBy('id')
            ->chunkById($chunk, function ($rows) use ($table, $dryRun, &$scanned, &$updated) {
                foreach ($rows as $row) {
                    $scanned++;

                    $input = json_decode($row->input ?? '', true);
                    if (!is_array($input) || $input === []) {
                        continue;
                    }

                    $masked = OperationLogMasker::mask($input);
                    if ($masked === $input) {
                        continue;
                    }

                    $updated++;
                    if (!$dryRun) {
                        DB::table($table)->where('id', $row->id)
                            ->update(['input' => json_encode($masked)]);
                    }
                }
            });

        $verb = $dryRun ? 'would be masked' : 'masked';
        $this->info("Scanned {$scanned} rows; {$updated} {$verb}.");

        return self::SUCCESS;
    }
}