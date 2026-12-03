<?php

namespace App\Console\Commands;

use App\Models\Ban;
use App\Services\Notifications\Notifier;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

/**
 * Tells a user their suspension ended on its own (account_ban_expired). A lifted ban is the panel's and is announced there (BanLifter);
 * this is only the ones whose time ran out. Each ban is claimed with one atomic UPDATE before anything is sent, so two overlapping runs
 * tell the user once, and a user who still has another full ban is not told they can sign in.
 */
class NotifyExpiredBans extends Command
{
    protected $signature = 'bans:notify-expired';

    protected $description = 'Tell users whose full suspension has ended by itself (account_ban_expired)';

    private const FULL_TYPES = ['normal', 'device'];

    public function handle(): int
    {
        if (! Schema::hasColumn('bans', 'expiry_notified_at')) {
            return self::SUCCESS;
        }

        $told = 0;
        Ban::query()
            ->whereIn('type', self::FULL_TYPES)->whereNull('lifted_at')->whereNull('expiry_notified_at')
            ->whereNotNull('expires_at')->where('expires_at', '<=', now())->whereNotNull('user_id')
            ->orderBy('id')
            ->chunkById(200, function ($bans) use (&$told) {
                foreach ($bans as $ban) {
                    $claimed = Ban::query()->whereKey($ban->id)->whereNull('expiry_notified_at')->update(['expiry_notified_at' => now()]);
                    if ($claimed !== 1) {
                        continue;
                    }
                    if (Ban::query()->where('user_id', $ban->user_id)->whereIn('type', self::FULL_TYPES)->active()->exists()) {
                        continue;
                    }
                    Notifier::sendSafely('account_ban_expired', (int) $ban->user_id);
                    $told++;
                }
            });

        $this->info("Told {$told} user(s) their suspension ended.");

        return self::SUCCESS;
    }
}
