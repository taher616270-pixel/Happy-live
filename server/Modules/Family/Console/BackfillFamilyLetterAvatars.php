<?php

namespace Modules\Family\Console;

use App\Console\Commands\BackfillLetterAvatars;
use Modules\Family\Entities\Family;
use App\Services\LetterAvatarService;

/**
 * The families' half of letter-avatar:backfill. Same rules: only families with no picture (or, under
 * --repair-missing, whose file is gone), idempotent, chunked; the generic helpers are the base command's.
 */
class BackfillFamilyLetterAvatars extends BackfillLetterAvatars
{
    protected $signature = 'family:letter-avatar-backfill
        {--chunk=200 : Rows per chunk}
        {--limit=0 : Stop after N generations (0 = no limit)}
        {--repair-missing : Also regenerate when the stored path points at a file that no longer exists}
        {--dry-run : Report what would change without writing}';

    protected $description = 'Generate stored letter avatars for families with an empty image';

    public function handle(LetterAvatarService $service): int
    {
        $this->limit = max(0, (int) $this->option('limit'));
        $this->dry = (bool) $this->option('dry-run');
        $this->repairMissing = (bool) $this->option('repair-missing');

        $this->backfillFamilies($service, max(1, (int) $this->option('chunk')));

        $this->info(($this->dry ? '[dry-run] ' : '') . "Done. Generated: {$this->generated}");

        return self::SUCCESS;
    }

    private function backfillFamilies(LetterAvatarService $service, int $chunk): void
    {
        Family::query()
            ->when(! $this->repairMissing, fn ($q) => $q->where(fn ($w) => $w->whereNull('image')->orWhere('image', '')))
            ->orderBy('id')
            ->chunkById($chunk, function ($families) use ($service) {
                foreach ($families as $family) {
                    if ($this->reachedLimit()) {
                        return false;
                    }
                    if (! $this->needsAvatar($family->image)) {
                        continue;
                    }
                    $this->persist(
                        fn ($path) => $family->update(['image' => $path]),
                        $service,
                        'families',
                        $family->name,
                        $family->id,
                        "family#{$family->id}"
                    );
                }

                return true;
            });
    }
}
