<?php

namespace Modules\Gifts\Services;

use Modules\Gifts\Entities\Gift;
use Modules\Wallet\Support\ProfitSources\ProfitSource;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * A gift profit table for the base's profit log: gift_logs (the sender's gifts) here; the lucky gifts add-on builds the same source
 * over its own rounds table (the profit is the column it names; the app_profit_coins of gift_logs by default). itemName is the gift's name, read the way the log always read it.
 */
final class GiftProfitSources implements ProfitSource
{
    public function __construct(
        private readonly string $table,
        private readonly string $userColumn,
        private readonly string $giftColumn,
        private readonly string $type,
        private readonly string $profitColumn = 'app_profit_coins',
    ) {
    }

    public static function giftLogs(): self
    {
        return new self('gift_logs', 'sender_id', 'giftId', 'gift');
    }

    public function table(): string
    {
        return $this->table;
    }

    public function connection(): ?string
    {
        return null;
    }

    public function userColumn(): string
    {
        return $this->userColumn;
    }

    public function type(): string
    {
        return $this->type;
    }

    public function subType(): string
    {
        return $this->table;
    }

    public function rows(?CarbonInterface $from, ?CarbonInterface $to): iterable
    {
        $rows = DB::table($this->table)
            ->select('id', $this->userColumn, $this->giftColumn, $this->profitColumn . ' as app_profit_coins', 'created_at')
            ->where($this->profitColumn, '!=', 0)
            ->when($from, fn ($q) => $q->where('created_at', '>=', $from))
            ->when($to, fn ($q) => $q->where('created_at', '<=', $to))
            ->get();

        $names = Gift::whereIn('id', $rows->pluck($this->giftColumn)->filter()->unique()->all())->pluck('name', 'id');

        return $rows->map(fn ($row) => (object) [
            'id' => $row->id,
            'user_id' => $row->{$this->userColumn},
            'app_profit_coins' => $row->app_profit_coins,
            'created_at' => $row->created_at,
            'itemName' => $names[$row->{$this->giftColumn}] ?? '',
        ]);
    }
}
