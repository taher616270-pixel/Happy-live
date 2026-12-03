<?php

namespace App\Jobs;

use App\Support\I18n\Sheet\SheetRejected;
use App\Support\I18n\Sheet\TranslationSheet;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Filesystem\Factory;

/**
 * I18N-6: applies an uploaded translation sheet in the background and leaves a JSON report next to it. The payload carries only a
 * path and three scalars - never a text - so nothing the sheet held ends up in the queue or in failed_jobs. It runs on the dedicated
 * 'i18n' queue with an explicit timeout and a single try (deploy: a worker must listen to --queue=i18n, see the card).
 */
class ImportTranslationSheetJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    /** the queue the languages workers listen on; a big sheet must not sit in front of notifications on 'default' */
    public const QUEUE = 'i18n';

    public int $tries = 1;

    /** the i18n worker runs with --timeout=240 and retry_after=300 */
    public int $timeout = 240;

    /** @param string $storedPath a path on the local disk, written by the upload screen */
    public function __construct(
        public readonly string $storedPath,
        public readonly string $language,
        public readonly string $scope,
        public readonly ?int $userId = null,
        public readonly int $offset = 0,
    ) {
        $this->onQueue(self::QUEUE);
        // the path is read AND deleted: only a file the upload screen put in the sheets folder can be named here
        if (preg_match('#^i18n-sheets/[A-Za-z0-9_-]+\.(xlsx|csv)$#', $storedPath) !== 1) {
            throw new \InvalidArgumentException('Not an uploaded sheet path.');
        }
    }

    /** a pass starts no new chunk after this long; the worker allows 240 seconds */
    public const BUDGET_SECONDS = 150;

    /**
     * The sheet is a private, short-lived file (not media), so it is read and removed through the injected filesystem on the local
     * disk rather than through Uploads, which is for files that are published.
     *
     * A big sheet does not fit in one worker pass, so a pass stops between chunks and hands the rest to a new job with the offset. The
     * report on disk is the running total across passes, and the upload is deleted only when the last pass has finished.
     */
    public function handle(Factory $files): void
    {
        $disk = $files->disk('local');
        $reportPath = $this->storedPath . '.report.json';
        $report = null;
        $finished = false;

        try {
            $pass = TranslationSheet::import($disk->path($this->storedPath), $this->language, $this->scope, false, $this->userId, $this->offset, self::BUDGET_SECONDS);
            $before = $this->offset > 0 && $disk->exists($reportPath) ? (json_decode((string) $disk->get($reportPath), true) ?: null) : null;
            $report = $before === null ? $pass : TranslationSheet::mergeReports($before, $pass);
            $finished = $pass['next_offset'] === null;
            $report['in_progress'] = ! $finished;
        } catch (SheetRejected $e) {
            // a refusal is final: the file is not a sheet we will ever read, nothing to keep
            $report = ['error' => $e->getMessage()];
            $finished = true;
        } finally {
            $disk->put($reportPath, json_encode($report ?? ['error' => __('The import failed; the uploaded sheet was kept.')], JSON_UNESCAPED_UNICODE));
            // any other failure (a database hiccup, a killed worker) leaves the upload where it is: deleting it would lose the translators work
            if ($finished) {
                $disk->delete($this->storedPath);
            }
        }

        if (! $finished && isset($pass) && $pass['next_offset'] !== null) {
            static::dispatch($this->storedPath, $this->language, $this->scope, $this->userId, $pass['next_offset'])->delay(now()->addSeconds(10));
        }
    }
}
