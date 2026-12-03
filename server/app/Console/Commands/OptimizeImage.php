<?php

namespace App\Console\Commands;

use App\Helpers\Common;
use App\Jobs\OptimizeMediaJob;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class OptimizeImage extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'image:optimize
                            {--type=all : Type to optimize: all, profiles}
                            {--batch=100 : Batch size for chunking}
                            {--skip-webp : Skip images already in WebP format}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Optimize all existing user profile avatars from Google Cloud Storage';

    protected int $dispatched = 0;
    protected int $skipped = 0;
    protected int $errors = 0;

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $type     = $this->option('type');
        $batch    = (int) $this->option('batch');
        $skipWebp = $this->option('skip-webp');

        // Common::webDisk(), not config('filesystems.default') directly: media
        // lives on the 'public' disk on every local-disk deployment (the
        // default 'local' disk is the private storage/app root and has no
        // `url`). See MediaUploader::upload() for the same rule.
        $disk = $this->disk();

        $this->info('🚀 Starting image optimization from Google Cloud Storage...');
        $this->info("   Type: {$type} | Batch: {$batch} | Skip WebP: " . ($skipWebp ? 'Yes' : 'No'));
        $this->newLine();

        if (in_array($type, ['all', 'profiles'])) {
            $this->optimizeProfiles($disk, $batch, $skipWebp);
        }

        $this->newLine();
        $this->info('═══════════════════════════════════════════');
        $this->info("✅ Finished! Dispatched: {$this->dispatched} | Skipped: {$this->skipped} | Errors: {$this->errors}");
        $this->info('═══════════════════════════════════════════');

        return self::SUCCESS;
    }

    protected function disk()
    {
        return Storage::disk(Common::webDisk());
    }

    /**
     * Optimize all user profile avatars from storage
     */
    private function optimizeProfiles($disk, int $batch, bool $skipWebp): void
    {
        $this->info('👤 Processing user profile avatars...');

        $avatarModel = \App\Admin\Support\PanelSlots::get('user_avatar.model', 'model')['model'] ?? null;
        if ($avatarModel === null) {
            $this->info('No user pictures on this server: nothing to optimize.');

            return;
        }
        $profileModel = new $avatarModel;

        $query = $profileModel->newQuery()
            ->whereNotNull('avatar')
            ->where('avatar', '!=', '');

        $total = $query->count();
        $this->info("   Found {$total} profiles with avatars");

        if ($total === 0) {
            return;
        }

        $bar = $this->output->createProgressBar($total);
        $bar->start();

        $query->select(['id', 'avatar'])
            ->chunkById($batch, function ($profiles) use ($disk, $skipWebp, $bar, $profileModel) {
                foreach ($profiles as $profile) {
                    $this->processImage(
                        disk: $disk,
                        path: $profile->avatar,
                        folder: 'avatars',
                        context: 'avatar',
                        modelClass: $profileModel::class,
                        modelId: $profile->id,
                        column: 'avatar',
                        skipWebp: $skipWebp,
                        label: "Profile #{$profile->id}",
                    );
                    $bar->advance();
                }
            });

        $bar->finish();
        $this->newLine(2);
    }

    /**
     * Process a single image: validate → dispatch OptimizeMediaJob to queue
     * The job will download from storage, optimize, convert to WebP, and re-upload
     */
    protected function processImage(
        mixed   $disk,
        ?string $path,
        string  $folder,
        string  $context,
        string  $modelClass,
        int     $modelId,
        string  $column,
        bool    $skipWebp,
        string  $label,
    ): void {
        try {
            // Skip empty paths
            if (empty($path)) {
                $this->skipped++;
                return;
            }

            // Skip already optimized WebP files if requested
            if ($skipWebp && str_ends_with(strtolower($path), '.webp')) {
                $this->skipped++;
                return;
            }

            // Skip if file doesn't exist in storage
            if (!$disk->exists($path)) {
                $this->skipped++;
                return;
            }

            // Dispatch the optimization job to queue
            // The job downloads from storage → optimizes → converts to WebP → re-uploads → updates model
            OptimizeMediaJob::dispatch(
                storagePath: $path,
                folder: $folder,
                context: $context,
                modelClass: $modelClass,
                modelId: $modelId,
                column: $column,
            )->onQueue('optimization-images');

            $this->dispatched++;
        } catch (\Throwable $e) {
            $this->errors++;
            Log::error("OptimizeImage command failed for {$label}", \App\Support\FailureForLog::of($e));
        }
    }
}
