<?php

namespace Modules\Moment\Database\Seeders;

use App\Helpers\Common;
use Modules\Moment\Entities\MomentGallery;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Deletes moment_galleries rows whose image file is gone from storage.
 *
 * Two things about this were wrong and are worth stating, because both are the
 * kind of mistake that only shows up as data loss:
 *
 * It resolved the disk with config('filesystems.default'). That was written
 * when the default was GCS - the docblock still said "does not exist in Google
 * Cloud Storage" - but GCS was removed on 2026-08-27, so the default is now
 * 'local', whose root is storage/app while published media lives in
 * storage/app/public. Every single row would have failed the existence check
 * and been deleted. It resolves through Common::webDisk() now, the same helper
 * every upload path uses.
 *
 * And a cleanup that decides what to delete by asking the filesystem should not
 * trust a unanimous answer. If nearly everything looks orphaned, the likely
 * explanation is that the question was asked of the wrong disk - exactly what
 * happened here - not that the media is genuinely gone. So it stops and says so
 * instead of proceeding.
 */
class DeleteOrphanedMomentGalleriesSeeder extends Seeder
{
    /** Above this share of rows missing, assume a misconfiguration rather than orphans. */
    private const REFUSE_ABOVE_RATIO = 0.20;

    /** Below this many rows the ratio means little, so the guard does not apply. */
    private const RATIO_APPLIES_FROM = 10;

    public function run(): void
    {
        $disk = Storage::disk(Common::webDisk());

        $total = MomentGallery::query()->count();

        if ($total === 0) {
            $this->command->info('moment_galleries is empty, nothing to check.');
            return;
        }

        // Survey first, delete second. The whole point of the guard is to know
        // the scale of the deletion before any of it happens.
        $orphans = [];
        $empties = [];

        MomentGallery::query()
            ->select(['id', 'image', 'moment_id'])
            ->chunkById(100, function ($galleries) use ($disk, &$orphans, &$empties) {
                foreach ($galleries as $gallery) {
                    if (empty($gallery->image)) {
                        $empties[] = $gallery->id;
                        continue;
                    }

                    if (! $disk->exists($gallery->image)) {
                        $orphans[] = $gallery->id;
                    }
                }
            });

        $doomed = count($orphans) + count($empties);
        $ratio  = $doomed / $total;

        $this->command->info(sprintf(
            'Surveyed %d rows on disk "%s": %d missing file, %d empty path (%.1f%%).',
            $total, Common::webDisk(), count($orphans), count($empties), $ratio * 100
        ));

        if ($total >= self::RATIO_APPLIES_FROM && $ratio > self::REFUSE_ABOVE_RATIO) {
            $this->command->error(sprintf(
                'Refusing to delete %d of %d rows (%.1f%%). A share that large points at the '
                . 'wrong disk or a missing storage:link, not at orphaned media. Confirm that '
                . 'disk "%s" is where these images actually live, then run this again.',
                $doomed, $total, $ratio * 100, Common::webDisk()
            ));

            Log::warning('DeleteOrphanedMomentGalleriesSeeder refused', [
                'total' => $total, 'would_delete' => $doomed, 'disk' => Common::webDisk(),
            ]);

            return;
        }

        MomentGallery::query()->whereIn('id', array_merge($orphans, $empties))->delete();

        $this->command->info("Deleted {$doomed} of {$total} rows.");
        Log::info('DeleteOrphanedMomentGalleriesSeeder', [
            'total' => $total, 'deleted' => $doomed, 'disk' => Common::webDisk(),
        ]);
    }
}
