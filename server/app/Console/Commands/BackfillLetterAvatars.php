<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\LetterAvatarService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * One-off / repeatable backfill: generate and store letter avatars for existing
 * entities whose photo field is empty. Idempotent — already-set photos are
 * skipped, so it is safe to re-run. Processes in chunks to stay light.
 *
 * --repair-missing widens "has no photo" to include a path whose file is gone.
 * Uploads made while Common::upload() wrote to the wrong disk left rows
 * pointing at files that never landed, and because the column was not empty
 * the backfill skipped them — the admin dashboard then 404'd on every one
 * The rule is "no picture means a letter avatar", and a
 * path with nothing behind it is no picture.
 */
class BackfillLetterAvatars extends Command
{
    protected $signature = 'letter-avatar:backfill
        {--entity=all : Which entity to backfill: all|user}
        {--chunk=200 : Rows per chunk}
        {--limit=0 : Stop after N generations (0 = no limit)}
        {--repair-missing : Also regenerate when the stored path points at a file that no longer exists}
        {--dry-run : Report what would change without writing}';

    protected $description = 'Generate stored letter avatars for entities with an empty photo field';

    protected int $generated = 0;
    protected int $limit = 0;
    protected bool $dry = false;
    protected bool $repairMissing = false;

    public function handle(LetterAvatarService $service): int
    {
        $entity = (string) $this->option('entity');
        $chunk = max(1, (int) $this->option('chunk'));
        $this->limit = max(0, (int) $this->option('limit'));
        $this->dry = (bool) $this->option('dry-run');
        $this->repairMissing = (bool) $this->option('repair-missing');

        $targets = $entity === 'all'
            ? ['user']
            : [$entity];

        foreach ($targets as $t) {
            if ($this->reachedLimit()) {
                break;
            }

            match ($t) {
                'user' => $this->backfillUsers($service, $chunk),
                default => $this->error("Unknown entity: {$t}"),
            };
        }

        $this->info(($this->dry ? '[dry-run] ' : '') . "Done. Generated: {$this->generated}");

        return self::SUCCESS;
    }

    /**
     * A stored path with no file behind it counts as "no photo" under
     * --repair-missing. Checked on the disk uploads actually write to.
     */
    private function isMissingOnDisk(?string $path): bool
    {
        if (! $this->repairMissing) {
            return false;
        }

        $path = trim((string) $path);
        if ($path === '' || \Illuminate\Support\Str::startsWith($path, ['http://', 'https://'])) {
            return false;
        }

        return ! \Illuminate\Support\Facades\Storage::disk(\App\Helpers\Common::webDisk())->exists($path);
    }

    /** Empty column, or a path whose file is gone under --repair-missing. */
    protected function needsAvatar(?string $path): bool
    {
        return trim((string) $path) === '' || $this->isMissingOnDisk($path);
    }

    protected function reachedLimit(): bool
    {
        return $this->limit > 0 && $this->generated >= $this->limit;
    }

    private function backfillUsers(LetterAvatarService $service, int $chunk): void
    {
        $excluded = config('letter_avatar.excluded_user_ids', []);

        // Profiles with no avatar whose user has a name.
        // the model that holds the users' pictures (user_id, avatar) is a feature's: without one nobody has a picture to fill
        $avatarModel = \App\Admin\Support\PanelSlots::get('user_avatar.model', 'model')['model'] ?? null;
        if ($avatarModel === null) {
            return;
        }

        (new $avatarModel)->newQuery()
            ->when(! $this->repairMissing, fn($q) => $q->where(fn($w) => $w->whereNull('avatar')->orWhere('avatar', '')))
            ->orderBy('id')
            ->chunkById($chunk, function ($profiles) use ($service, $excluded) {
                $userIds = $profiles->pluck('user_id')->filter()->all();
                $names = User::whereIn('id', $userIds)->pluck('name', 'id');

                foreach ($profiles as $profile) {
                    if ($this->reachedLimit()) {
                        return false;
                    }
                    if (in_array((int) $profile->user_id, $excluded, true)) {
                        continue;
                    }

                    if (! $this->needsAvatar($profile->avatar)) {
                        continue;
                    }

                    $name = trim((string) ($names[$profile->user_id] ?? ''));
                    if ($name === '') {
                        continue;
                    }

                    $this->persist(
                        fn($path) => $profile->update(['avatar' => $path]),
                        $service,
                        'avatars',
                        $name,
                        $profile->user_id,
                        "user#{$profile->user_id}"
                    );
                }

                return true;
            });
    }

    protected function persist(callable $save, LetterAvatarService $service, string $folder, ?string $name, int|string $seed, string $label): void
    {
        if ($this->dry) {
            $this->line("[dry-run] would generate {$label} ({$folder}) name=" . trim((string) $name));
            $this->generated++;
            return;
        }

        $path = $service->generate($folder, $name, $seed);
        if ($path) {
            $save($path);
            $this->generated++;
            if ($this->generated % 50 === 0) {
                $this->info("Generated {$this->generated}...");
            }
        } else {
            $this->warn("Failed to generate for {$label}");
        }
    }
}
