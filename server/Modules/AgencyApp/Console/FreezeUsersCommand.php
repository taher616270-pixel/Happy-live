<?php

namespace Modules\AgencyApp\Console;

use DB;
use Illuminate\Console\Command;

class FreezeUsersCommand extends Command
{
    protected $signature = 'users:freeze-unfinished';
    protected $description = 'Freeze users with unfinished salary records every 10 minutes';

    /**
     * BOTH SIDES OF THE PAIR MUST BE THE SAME KIND OF ROW
     * (voice-room/meow-live-backend#154).
     *
     * This command's whole signal is "one open and one closed row for the same
     * host, month and agency" - which used to mean one thing, because every row
     * came from the tiered engine. The unit system adds a second kind: a
     * permanently open row with period_type = 'unit'. A switch to it therefore
     * hands EVERY active host exactly the pair this query looks for - the
     * tiered row the boundary closed, and the unit row their first gift opened -
     * so earnings_transfer_enabled is raised for all of them and ChargeController answers
     * 407 "Transfer salary has been disabled" within ten minutes of the flip.
     *
     * Excluded rather than matched on both sides: the unit engine has no
     * open/closed pair of its own to detect, so the row simply is not this
     * command's business.
     */
    public function handle()
    {
        $userIds = DB::table('user_target_earnings as a')
            ->join('user_target_earnings as b', function ($join) {
                $join->on('a.user_id', '=', 'b.user_id')
                    ->on('a.month', '=', 'b.month')
                    ->on('a.year', '=', 'b.year')
                    ->on('a.user_agency_id', '=', 'b.user_agency_id')
                    ->whereRaw('a.id <> b.id');
            })
            ->where('a.period_type', '!=', 'unit')
            ->where('b.period_type', '!=', 'unit')
            ->where('a.is_finished', 0)
            ->where('b.is_finished', 1)
            ->select('a.user_id', DB::raw('SUM(a.cut_amount + b.cut_amount) as total_cut_amount'))
            ->groupBy('a.user_id')
            ->pluck('a.user_id');


        if ($userIds->isNotEmpty()) {
            DB::table('users')
                ->whereIn('id', $userIds)
                ->update(['earnings_transfer_enabled' => 1]);

//            $this->info('Set earnings_transfer_enabled=1 for these users: ' . $userIds->implode(', '));
        } else {
//            $this->info('No users matched the criteria.');
        }
        return 0;
    }
}
