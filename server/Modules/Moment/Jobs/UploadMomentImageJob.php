<?php

namespace Modules\Moment\Jobs;

use App\Helpers\Common;
use Modules\Moment\Entities\MomentGallery;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\UploadedFile;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Modules\Moment\Entities\Moment;

class UploadMomentImageJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 5;
    public $backoff = [1, 1, 1, 1, 1];
    
    protected $momentId;
    protected $filePath;

    public function __construct($momentId, $filePath)
    {
        $this->momentId = $momentId;
        $this->filePath = $filePath;
    }

    /**
     * @throws \Exception
     */
    public function handle()
    {

        $moment = Moment::find($this->momentId);

        if (!$moment) {
            return;
        }

        $fullPath = storage_path('app/' . $this->filePath);

        if (!file_exists($fullPath)) {
            throw new \Exception("Temp file not found: {$fullPath}");
        }

        $size = @getimagesize($fullPath) ?: [null, null];

        $file = new UploadedFile($fullPath, basename($fullPath), null, null, true);

        $path = Common::upload('moments', $file);

        // Verify on the disk the upload actually wrote to. Common::upload()
        // targets Common::webDisk() — 'public', the web-served disk on a
        // white-label install whose default disk ('local') has no public URL.
        // Checking config('filesystems.default') there looked one directory up
        // from where the file landed, so every moment upload threw, the job
        // exhausted its retries, and the post appeared with no media even
        // though the API had already answered "published" (a client, 2026-08-24).
        if (!Storage::disk(Common::webDisk())->exists($path)) {
            throw new \Exception("File not found on disk after upload: {$path}");
        }

        MomentGallery::create([
            'moment_id' => $moment->id,
            'image' => $path,
            'width' => $size[0] ?: null,
            'height' => $size[1] ?: null,
        ]);

        @unlink($fullPath);
    }

    public function failed(\Throwable $exception)
    {
        Log::error('UploadMomentImageJob failed permanently', [
            'moment_id' => $this->momentId,
            'file' => $this->filePath,
            'attempts' => $this->attempts(),
            'error' => $exception->getMessage(),
        ]);

        $fullPath = storage_path('app/' . $this->filePath);
        if (file_exists($fullPath)) {
            @unlink($fullPath);
        }

        // Deliberately keep the moment: a failed image upload must never
        // destroy the user's post (text stays, image can be retried/re-added).
        // Deleting here silently erased owner posts on infra failures.
    }
}
