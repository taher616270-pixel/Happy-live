<?php

namespace Modules\AgencyApp\Console;

use Modules\AgencyApp\Console\UpdateUserSalaries;
use Modules\AgencyApp\Services\Earnings\TargetEarningCloseLedger;
use Modules\AgencyApp\Traits\Earnings\UserEarningsTrait;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class ResetUserMonthlyDiamond extends Command
{
    use UserEarningsTrait;
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'users:reset-monthly-diamond';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'reset monthly diamond after 30 day';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     *
     * @return mixed
     */
    public function handle()
    {
        try {
            // The salary engine lock (UpdateUserSalaries::LOCK, #210): at 00:00
            // on the 1st this, users:update-salaries and agencies:close-target-window
            // all fire over the same hosts. Waited for, never skipped - this
            // runs once a month - and bounded below the scheduler's own
            // 30-minute mutex; a timeout lands in the catch below as CRITICAL.
            $lock = Cache::lock(UpdateUserSalaries::LOCK, 1800);
            $lock->block(1500);

            try {
                $dt       = Carbon::now();
                if ($dt->format('j') == 1){
                    $carbon = $dt->subDay();

                    // Every host, marked closed when done (#210 review). If a
                    // sweep got the engine first it has already closed the
                    // month itself - settlePendingMonthClose() - and running it
                    // twice buys nothing. If THIS run times out or dies, the
                    // missing mark is what makes the next sweep close it.
                    if (TargetEarningCloseLedger::isMonthClosed((int) $carbon->month, (int) $carbon->year)) {
                        $this->info(sprintf('users:reset-monthly-diamond: %04d-%02d is already closed.', $carbon->year, $carbon->month));

                        return Command::SUCCESS;
                    }

                    $this->closeMonth((int) $carbon->month, (int) $carbon->year);
                }else{

                    $this->calculateUserSalary();
                }
            } finally {
                $lock->release();
            }

            // Same rule as users:update-salaries: hosts the sweep could not
            // calculate are hosts whose month was not closed. Saying
            // 'Run Successfully' over them is what made the loss invisible.
            if ($this->salaryFailures !== []) {
                Log::critical('users:reset-monthly-diamond closed the month with uncalculated hosts', [
                    'failed'   => count($this->salaryFailures),
                    'user_ids' => array_keys($this->salaryFailures),
                    'errors'   => $this->salaryFailures,
                ]);

                return Command::FAILURE;
            }

            $this->info('users:ResetUserMonthlyDiamond Command Run Successfully !');

            return Command::SUCCESS;

        // \Throwable, not \Exception: a TypeError or an Error anywhere in the
        // month-close path is not an Exception, so it used to escape this
        // handler and kill the command with no line of its own. And a swallowed
        // failure used to fall out of handle() returning null, which artisan
        // reads as exit code 0 — the whole monthly close could die and still
        // report success.
        }catch (\Throwable $exception){
            Log::critical('users:reset-monthly-diamond failed', [
                'error'     => get_class($exception) . ': ' . $exception->getMessage(),
                'at'        => $exception->getFile() . ':' . $exception->getLine(),
                'exception' => $exception,
            ]);

            $this->error('reset monthly diamond failed: '.$exception->getMessage());

            return Command::FAILURE;
        }
      }
}
