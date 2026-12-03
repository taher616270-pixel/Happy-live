<?php

namespace Modules\VoiceRooms\Console;

use App\Console\Commands\OptimizeImage;
use Modules\VoiceRooms\Entities\Room;

/**
 * The rooms' half of image:optimize (it used to be `--type=rooms` there): queue the optimization of every room cover.
 * The generic per-image work (checks, OptimizeMediaJob dispatch, counters) is the base command's.
 */
class OptimizeRoomImage extends OptimizeImage
{
    protected $signature = 'rooms:optimize-image
                            {--batch=100 : Batch size for chunking}
                            {--skip-webp : Skip images already in WebP format}';

    protected $description = 'Optimize all existing room covers from Google Cloud Storage';

    public function handle(): int
    {
        $batch = (int) $this->option('batch');
        $skipWebp = $this->option('skip-webp');

        $disk = $this->disk();

        $this->info('Starting room cover optimization...');
        $this->info("   Batch: {$batch} | Skip WebP: " . ($skipWebp ? 'Yes' : 'No'));
        $this->newLine();

        $this->optimizeRoomCovers($disk, $batch, $skipWebp);

        $this->newLine();
        $this->info("Finished. Dispatched: {$this->dispatched} | Skipped: {$this->skipped} | Errors: {$this->errors}");

        return self::SUCCESS;
    }

    /**
     * Optimize all room covers from storage
     */
    private function optimizeRoomCovers($disk, int $batch, bool $skipWebp): void
    {
        $this->info('🏠 Processing room covers...');

        $query = Room::query()
            ->whereNotNull('room_cover')
            ->where('room_cover', '!=', '');

        $total = $query->count();
        $this->info("   Found {$total} rooms with covers");

        if ($total === 0) {
            return;
        }

        $bar = $this->output->createProgressBar($total);
        $bar->start();

        $query->select(['id', 'room_cover'])
            ->chunkById($batch, function ($rooms) use ($disk, $skipWebp, $bar) {
                foreach ($rooms as $room) {
                    $this->processImage(
                        disk: $disk,
                        path: $room->room_cover,
                        folder: 'rooms',
                        context: 'room',
                        modelClass: Room::class,
                        modelId: $room->id,
                        column: 'room_cover',
                        skipWebp: $skipWebp,
                        label: "Room #{$room->id}",
                    );
                    $bar->advance();
                }
            });

        $bar->finish();
        $this->newLine(2);
    }
}
