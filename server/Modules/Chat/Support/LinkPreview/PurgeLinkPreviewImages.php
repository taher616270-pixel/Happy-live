<?php

namespace Modules\Chat\Support\LinkPreview;

use App\Services\Media\MediaFileService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Modules\Chat\Entities\ChatMessage;

class PurgeLinkPreviewImages implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public const GRACE_SECONDS = 2 * 86400;

    public const BUDGET_SECONDS = 120;

    public const CURSOR_KEY = 'chat:link-preview:purge-cursor';

    public int $tries = 1;

    public int $timeout = 300;

    public function __construct(private int $budgetSeconds = self::BUDGET_SECONDS)
    {
    }

    public function handle(): void
    {
        if (! BackfillLinkPreviewImage::done() && ! BackfillLinkPreviewImage::run(microtime(true) + $this->budgetSeconds)) {
            return;
        }

        $disk = Storage::disk(MediaFileService::webDisk());
        $buckets = array_values($disk->directories(PreviewImage::FOLDER));
        sort($buckets);
        if ($buckets === []) {
            return;
        }

        $limit = time() - self::GRACE_SECONDS;
        $deadline = microtime(true) + $this->budgetSeconds;
        $start = ((int) Cache::get(self::CURSOR_KEY, 0)) % count($buckets);

        for ($i = 0; $i < count($buckets); $i++) {
            $at = ($start + $i) % count($buckets);
            $this->sweep($disk, $buckets[$at], $limit);
            Cache::forever(self::CURSOR_KEY, ($at + 1) % count($buckets));
            if (microtime(true) >= $deadline) {
                return;
            }
        }
    }

    private function sweep($disk, string $bucket, int $limit): void
    {
        foreach ($disk->files($bucket) as $path) {
            $name = basename($path);
            if (preg_match('/^([0-9a-f]{40})\.jpg$/', $name, $m) !== 1 || $disk->lastModified($path) > $limit) {
                continue;
            }
            if (! self::referenced($m[1])) {
                $disk->delete($path);
            }
        }
    }

    private static function referenced(string $hash): bool
    {
        return ChatMessage::where('link_preview_image', $hash)
            ->where(fn ($q) => $q->whereNull('user_1_deleted')->orWhereNull('user_2_deleted'))
            ->exists();
    }
}
