<?php

namespace Modules\AgencyApp\Console;

use App\Console\Commands\BackfillLetterAvatars;
use App\Services\LetterAvatarService;
use Illuminate\Support\Facades\DB;

/**
 * The agencies' half of letter-avatar:backfill (it used to be `--entity=agency` there). Same rules: only agencies with no picture
 * (or, under --repair-missing, whose file is gone), idempotent, chunked; the generic helpers are the base command's.
 */
class BackfillAgencyLetterAvatars extends BackfillLetterAvatars
{
    protected $signature = 'agency:letter-avatar-backfill
        {--chunk=200 : Rows per chunk}
        {--limit=0 : Stop after N generations (0 = no limit)}
        {--repair-missing : Also regenerate when the stored path points at a file that no longer exists}
        {--dry-run : Report what would change without writing}';

    protected $description = 'Generate stored letter avatars for agencies with an empty photo';

    public function handle(LetterAvatarService $service): int
    {
        $this->limit = max(0, (int) $this->option('limit'));
        $this->dry = (bool) $this->option('dry-run');
        $this->repairMissing = (bool) $this->option('repair-missing');

        $this->backfillAgencies($service, max(1, (int) $this->option('chunk')));

        $this->info(($this->dry ? '[dry-run] ' : '') . "Done. Generated: {$this->generated}");

        return self::SUCCESS;
    }

    private function backfillAgencies(LetterAvatarService $service, int $chunk): void
    {
        DB::table('agencies')
            ->whereNull('deleted_at')
            ->when(! $this->repairMissing, fn ($q) => $q->where(fn ($w) => $w->whereNull('img')->orWhere('img', '')))
            ->orderBy('id')
            ->chunkById($chunk, function ($agencies) use ($service) {
                foreach ($agencies as $agency) {
                    if ($this->reachedLimit()) {
                        return false;
                    }
                    if (! $this->needsAvatar($agency->img)) {
                        continue;
                    }
                    $this->persist(
                        fn ($path) => DB::table('agencies')->where('id', $agency->id)->update(['img' => $path]),
                        $service,
                        'agency',
                        $agency->name,
                        $agency->id,
                        "agency#{$agency->id}"
                    );
                }

                return true;
            });
    }
}
