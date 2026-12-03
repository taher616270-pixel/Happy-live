<?php

namespace Modules\Wallet\Console;

use Modules\Wallet\Support\ProfitSources\ProfitSource;
use Modules\Wallet\Support\ProfitSources\ProfitSources;
use Modules\Wallet\Entities\UserCoinLog;
use Illuminate\Console\Command;

class LogAppProfitCoinsCommand extends Command
{

        protected $signature = 'log:app-profit-coins';
        protected $description = 'Log all app_profit_coins from cron-based tables every 10 minutes';

        public function handle(ProfitSources $sources)
        {
//            $this->info("Start scanning profit tables...");

            // the tables are the registered profit sources (gifts, lucky gifts, games): none registered, nothing to scan
            foreach ($sources->all() as $source) {
                $this->processSource($source);
            }

//            $this->info("Profit logs completed ✅");
        }

        protected function processSource(ProfitSource $source): void
        {
            $rows = collect($source->rows(null, null));

            if ($rows->isEmpty()) return;

            $logs = $this->buildLogs($source, $rows);

            // UserCoinLog::insert($logs);

            // DB::table($source->table())
            //     ->whereIn('id', collect($rows)->pluck('id'))
            //     ->update(['app_profit_coins' => 0]);
        }


        /** The coin-log rows of one source's profit rows; what the insert below would write once it is switched on. */
        public function buildLogs(ProfitSource $source, $rows): array
        {
            $from = $rows->min('created_at');
            $to = $rows->max('created_at');

            $now = now();
            $logs = [];

            foreach ($rows as $row) {

                $amountBefore =  (int) (\App\Models\User::query()->where('id', $row->user_id)->value('coin_balance') ?? 0);
                $logAmount = -abs($row->app_profit_coins);
                $itemName = $row->itemName;
                $amountBefore += $row->app_profit_coins;

                $logs[] = [
                    'user_id' => $row->user_id,
                    'type' => $source->type(),
                    'sub_type' => $source->subType(),
                    'amount_before' => $amountBefore,
                    'amount' => $logAmount,
                    'item_name'=>  $itemName ?? '',
                    'from_date' => $from,
                    'to_date' => $to,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            return $logs;
        }

}
