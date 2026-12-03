<?php

namespace App\Console\Commands;

use App\Services\Media\MediaTypeDetector;
use App\Services\Media\MediaTypeResolver;
use App\Support\Media\MediaAuditTargets;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * media:audit-types
 *
 * Walks every "*_type + file column" pair in the panel, downloads each asset's
 * first bytes from storage, re-detects the real type via MediaTypeDetector and
 * reports rows whose stored type contradicts the content. With --fix it also
 * writes the detected value back through Eloquent, after printing a restore
 * backup line (table,id,column,old,new) for every change.
 *
 * Read scope is intentionally partial (first 64KB + moov probe fallback):
 * enough for every signature the detector needs without pulling whole videos.
 */
class AuditMediaTypes extends Command
{
    protected $signature = 'media:audit-types
        {--fix : Write the detected type back for mismatched rows}
        {--table= : Limit to one table (a table a feature registered with MediaAuditTargets, e.g. items|things)}';

    protected $description = 'Audit (and optionally fix) stored media *_type columns against content-based detection.';

    public function handle(): int
    {
        $only = $this->option('table');
        $fix = (bool) $this->option('fix');
        $mismatches = 0;
        $fixed = 0;

        foreach (MediaAuditTargets::all() as $table => $pairs) {
            if ($only && $only !== $table) {
                continue;
            }

            foreach ($pairs as [$fileColumn, $typeColumn, $context, $modelClass]) {
                $modelClass::query()
                    ->whereNotNull($fileColumn)
                    ->where($fileColumn, '!=', '')
                    ->orderBy('id')
                    ->chunkById(50, function ($rows) use ($table, $fileColumn, $typeColumn, $context, $fix, &$mismatches, &$fixed) {
                        foreach ($rows as $row) {
                            $stored = $row->{$typeColumn};
                            $detected = $this->detectRemote($row->{$fileColumn});

                            if ($detected === null) {
                                $this->warn("SKIP {$table}#{$row->id} {$fileColumn}={$row->{$fileColumn}} (unreadable/undetectable)");
                                continue;
                            }

                            $detected = MediaTypeResolver::forContext($detected, $context);

                            // "mp4" stored for an alpha video is historically
                            // intentional in one feature's table (a converter rewrote alpha->mp4);
                            // everywhere else, compare strictly.
                            if ($stored === $detected) {
                                continue;
                            }

                            $mismatches++;
                            // Backup line: enough to restore by hand.
                            $this->line("MISMATCH {$table},{$row->id},{$typeColumn},old={$stored},detected={$detected},file={$row->{$fileColumn}}");

                            if ($fix) {
                                $row->{$typeColumn} = $detected;
                                $row->save();
                                $fixed++;
                                Log::info('media:audit-types fixed row', [
                                    'table' => $table,
                                    'id' => $row->id,
                                    'column' => $typeColumn,
                                    'old' => $stored,
                                    'new' => $detected,
                                ]);
                            }
                        }
                    });
            }
        }

        $this->info("Done. mismatches={$mismatches} fixed={$fixed}");

        return self::SUCCESS;
    }

    private function detectRemote(string $path): ?string
    {
        $disk = Storage::disk('public');

        try {
            $stream = $disk->readStream($path);
        } catch (\Throwable) {
            return null;
        }

        if (!is_resource($stream)) {
            return null;
        }

        try {
            // Remote streams are not always seekable — buffer into a temp stream. The
            // detector's mp4 walk needs the moov box, which can sit at the end
            // of the file, so buffer fully for mp4-looking heads (still bounded:
            // panel assets are <= 50MB by upload rule).
            $head = (string) stream_get_contents($stream, 64 * 1024);
            $isMp4 = strlen($head) > 8 && substr($head, 4, 4) === 'ftyp';

            $tmp = fopen('php://temp/maxmemory:8388608', 'r+b');
            fwrite($tmp, $head);
            if ($isMp4) {
                stream_copy_to_stream($stream, $tmp);
            }
            rewind($tmp);

            return MediaTypeDetector::detectStream($tmp, true);
        } catch (\Throwable) {
            return null;
        } finally {
            if (isset($tmp) && is_resource($tmp)) {
                fclose($tmp);
            }
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }
}