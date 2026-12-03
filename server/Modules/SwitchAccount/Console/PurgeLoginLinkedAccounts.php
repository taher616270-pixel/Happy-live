<?php

namespace Modules\SwitchAccount\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * ONE-OFF (backend#149), run by the operator at rollout, never by a migration or the scheduler.
 *
 * Until #149 every sign-in linked the account with every other account that named the same device token, writing
 * user_accounts rows nobody asked for; from now on only POST /api/add-account links. Those rows still list a stranger
 * (name, uid, levels) in GET /api/my-accounts. The table keeps no record of which path wrote a row, so this finds the
 * rows that add-account cannot have written (it deletes every row of the account being added before it inserts one):
 *
 *   mutual      A->B and B->A both exist
 *   shared      one account is the child of more than one row
 *
 * Everything else is one row in one direction and looks exactly like a real add-account link: counted, never touched,
 * unless the operator adds --include-unprovable.
 *
 *   php artisan switch-account:purge-login-links --dry-run
 *   php artisan switch-account:purge-login-links --apply
 */
class PurgeLoginLinkedAccounts extends Command
{
    protected $signature = 'switch-account:purge-login-links {--dry-run : only count (the default)} {--apply : delete the login-made rows} {--include-unprovable : with --apply, also delete the single rows that cannot be told from add-account links}';

    protected $description = 'One-off #149: find (--dry-run) or delete (--apply) the user_accounts rows that a sign-in wrote, not add-account';

    public function handle(): int
    {
        if ($this->option('apply') && $this->option('dry-run')) {
            $this->error('Choose --dry-run or --apply, not both.');

            return 1;
        }
        if ($this->option('include-unprovable') && ! $this->option('apply')) {
            $this->error('--include-unprovable only means something with --apply.');

            return 1;
        }

        $mutual = DB::table('user_accounts as a')
            ->join('user_accounts as b', function ($j) {
                $j->on('b.parent_user_id', '=', 'a.child_user_id')->on('b.child_user_id', '=', 'a.parent_user_id');
            })
            ->pluck('a.id')->all();

        $shared = DB::table('user_accounts')
            ->whereIn('child_user_id', DB::table('user_accounts')->select('child_user_id')->groupBy('child_user_id')->havingRaw('COUNT(*) > 1'))
            ->pluck('id')->all();

        $loginMade = array_values(array_unique(array_merge($mutual, $shared)));
        $total = (int) DB::table('user_accounts')->count();
        $unprovable = $total - count($loginMade);

        $this->line('user_accounts rows:           ' . $total);
        $this->line('written by a sign-in (mutual): ' . count($mutual));
        $this->line('written by a sign-in (shared child): ' . count($shared));
        $this->line('written by a sign-in (either, distinct): ' . count($loginMade));
        $this->line('single rows that cannot be told apart from add-account: ' . $unprovable);

        if (! $this->option('apply')) {
            $this->info('Dry run: nothing deleted.');

            return 0;
        }

        $victims = $loginMade;
        if ($this->option('include-unprovable')) {
            $victims = DB::table('user_accounts')->pluck('id')->all();
        }

        $deleted = 0;
        foreach (array_chunk($victims, 500) as $ids) {
            $deleted += DB::table('user_accounts')->whereIn('id', $ids)->delete();
        }
        $this->info('Deleted ' . $deleted . ' row(s).');

        return 0;
    }
}
