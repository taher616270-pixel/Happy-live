<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\AgencyApp\Support\Roles\UserRoles;

/**
 * users.type_user and is_host are labels of a user's roles (owner 11-14; UserRoles), and every old writer of type_user overwrote the
 * other roles: on Meow Live and the clients a charge agency's owner was left 0 or 2, a host agency label stayed on users who own none
 * (roles counts of 11-14). This writes every user's label from his roles, once, through the one writer (UserRoles::sync).
 *
 * Dry run by default: prints how many users would change, from which label to which, and writes nothing unless --apply is given. Run on
 * a client's database only by the coordinator, with the owner's word, once the readers still on the number read the roles.
 */
final class SyncRoleLabels extends Command
{
    protected $signature = 'agencies:sync-role-labels
        {--apply : Write the labels. Without it only the plan is printed.}
        {--chunk=500 : Users read per chunk.}';

    protected $description = 'Write users.type_user and is_host from each user\'s roles (host, host agency owner, charge agency owner, BD).';

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');
        $chunk = max(1, (int) $this->option('chunk'));
        $moves = [];
        $changed = 0;

        DB::table('users')->select('id')->orderBy('id')->chunkById($chunk, function ($rows) use ($apply, &$moves, &$changed) {
            $ids = $rows->pluck('id')->map(fn ($id) => (int) $id)->all();
            $stored = DB::table('users')->whereIn('id', $ids)->get(['id', 'type_user', 'is_host'])->keyBy('id');
            $differ = [];
            foreach (UserRoles::forIds($ids) as $id => $roles) {
                $was = $stored[$id] ?? null;
                $from = $was?->type_user === null ? 'null' : (string) (int) $was->type_user;
                $to = (string) $roles->legacyTypeUser();
                $isHost = $roles->host() ? 1 : 0;
                if ($from !== $to || (int) ($was?->is_host ?? -1) !== $isHost) {
                    $move = $from . ' -> ' . $to . ($isHost ? ' (host)' : '');
                    $moves[$move] = ($moves[$move] ?? 0) + 1;
                    $differ[] = $id;
                }
            }
            $changed += count($differ);
            if ($apply && $differ !== []) {
                UserRoles::sync($differ);
            }
        });

        ksort($moves);
        foreach ($moves as $move => $count) {
            $this->line("  type_user {$move}: {$count}");
        }
        $this->info(($apply ? 'Written' : 'Dry run (pass --apply to write)') . ": {$changed} user(s) " . ($apply ? 'now carry' : 'would carry') . ' the label of their roles.');

        return self::SUCCESS;
    }
}
