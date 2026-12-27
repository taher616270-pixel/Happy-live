<?php

namespace Modules\AgencyApp\Console;

use Modules\Gifts\Support\GiftLedger\GiftLedger;
use Modules\AgencyApp\Entities\RemainingDiamond;
use Carbon\Carbon;
use Illuminate\Console\Command;

/**
 * Diagnostic tool for the ProcessTargetDiamonds double-count bug (fixed in
 * app/Jobs/ProcessTargetDiamonds.php): every time a target completed, the
 * job inserted a synthetic gift_logs row (giftId=0, roomowner_id=0,
 * sender_id=0) holding the diamonds carried past the completed tier, ON TOP
 * of the real gift rows that already summed to that amount — so any direct
 * SUM(giftPrice) for that receiver double-counted the surplus.
 *
 * The same three-column signature (giftId=0, roomowner_id=0, sender_id=0)
 * is ALSO used by a separate, legitimate feature: converting a host's
 * unused "remaining diamonds" into next month's balance
 * (RemainingDiamondUsersCommand::processDiamonds(), and the now-deleted
 * dead twin GiftLogController::increaseMonthlyDiamond()). Those rows are
 * real and must NOT be purged.
 *
 * The two are told apart by a correlated remaining_diamonds row: the
 * legitimate feature always writes one (same user_id, same amount) within
 * seconds of the gift_logs row, in the same request. A candidate with no
 * such correlation is the ProcessTargetDiamonds artifact.
 *
 * This is a heuristic classification for human review, not a certainty.
 * --dry-run is the only supported mode today: it identifies and prints
 * candidates, it deletes nothing. Never run this against a demo/client/
 * production database — meow_qa_test only.
 */
class PurgeSyntheticDiamondRowsCommand extends Command
{
    protected $signature = 'diamonds:purge-synthetic-rows
        {--dry-run : Required today — identify and print candidates, delete nothing}
        {--limit=50 : How many sample purge-candidate rows to print}
        {--correlation-window=300 : Seconds around the gift_logs row to look for a matching remaining_diamonds entry}';

    protected $description = 'Identify synthetic gift_logs rows written by the old ProcessTargetDiamonds double-count bug (report only)';

    public function handle(GiftLedger $ledger): int
    {
        if (!$this->option('dry-run')) {
            $this->error(
                'Refusing to run without --dry-run. Deleting a misclassified row understates a '
                . 'real user\'s diamonds — actual deletion is a separate, explicitly reviewed change.'
            );

            return self::FAILURE;
        }

        $limit = (int) $this->option('limit');
        $window = (int) $this->option('correlation-window');

        // the ledger answers the rows the diamonds migration left with no gift, no room and no sender, by id (it deletes nothing)
        $candidates = collect($ledger->syntheticRows())->map(fn (array $r) => (object) [
            'id' => $r['id'],
            'receiver_id' => $r['receiver_id'],
            'giftPrice' => $r['gift_price'],
            'created_at' => $r['created_at'],
        ]);

        if ($candidates->isEmpty()) {
            $this->info('No candidate rows found (giftId=0, roomowner_id=0, sender_id=0).');

            return self::SUCCESS;
        }

        $receiverIds = $candidates->pluck('receiver_id')->unique()->values()->all();

        $remainingByUser = RemainingDiamond::query()
            ->where('type', 'diamonds')
            ->whereIn('user_id', $receiverIds)
            ->get(['user_id', 'amount', 'created_at'])
            ->groupBy(fn ($r) => (int) $r->user_id);

        $legitimate = collect();
        $synthetic = collect();

        foreach ($candidates as $row) {
            $matches = $remainingByUser->get((int) $row->receiver_id, collect());

            $isCorrelated = $matches->contains(function ($r) use ($row, $window) {
                return (float) $r->amount === (float) $row->giftPrice
                    && abs(Carbon::parse($r->created_at)->diffInSeconds(Carbon::parse($row->created_at))) <= $window;
            });

            $isCorrelated ? $legitimate->push($row) : $synthetic->push($row);
        }

        $this->info("Candidates (giftId=0, roomowner_id=0, sender_id=0): {$candidates->count()}");
        $this->info("  -> correlated with remaining_diamonds (legitimate carryover, DO NOT purge): {$legitimate->count()}");
        $this->info("  -> uncorrelated (ProcessTargetDiamonds double-count artifact, purge candidates): {$synthetic->count()}");
        $this->info('  -> sum of purge-candidate giftPrice (diamonds double-counted): ' . $synthetic->sum('giftPrice'));

        if ($synthetic->isNotEmpty()) {
            $this->newLine();
            $this->info("Sample of up to {$limit} purge candidates:");
            $this->table(
                ['gift_log_id', 'receiver_id', 'giftPrice', 'created_at'],
                $synthetic->take($limit)
                    ->map(fn ($r) => [$r->id, $r->receiver_id, $r->giftPrice, $r->created_at])
                    ->all()
            );
        }

        return self::SUCCESS;
    }
}
