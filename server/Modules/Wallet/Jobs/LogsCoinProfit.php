<?php

namespace Modules\Wallet\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;

abstract class LogsCoinProfit implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected $userId;
    protected $amountBefore;
    protected $amount;
    protected $helperAmount;
    protected $type;
    protected $subType;
    protected $itemName;
    protected $createdAt;

    protected $dispatchKey;

    public function __construct(
        int $userId,
        float $amountBefore,
        float $amount,
        float $helperAmount,
        string $type,
        string $subType,
        ?string $itemName = '',
        $createdAt = null,
        ?string $dispatchKey = null
    ) {
        $this->userId = $userId;
        $this->amountBefore = $amountBefore;
        $this->amount = $amount;
        $this->helperAmount = $helperAmount;
        $this->type = $type;
        $this->subType = $subType;
        $this->itemName = $itemName;
        $this->createdAt = $createdAt ?? now();
        $this->dispatchKey = $dispatchKey;
    }

    public function handle()
    {
        if ($this->dispatchKey === null) {
            $this->writeLog();

            return;
        }

        try {
            DB::transaction(function () {
                DB::table('coin_log_dispatch_claims')->insert([
                    'dispatch_key' => $this->dispatchKey,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $this->writeLog();
            });
        } catch (UniqueConstraintViolationException $e) {
        }
    }

    abstract protected function writeLog(): void;
}
