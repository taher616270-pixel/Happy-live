<?php

namespace Modules\GamesUtd\Services\Studio;

use App\Exceptions\NotInfMoneyException;
use App\Models\User;
use App\Services\Notifications\Notifier;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\GamesUtd\Entities\StudioFlow;
use Modules\Wallet\Enum\UserCoinLogType;
use Modules\Wallet\Services\Ledger\CoinCredit;
use Modules\Wallet\Services\Ledger\CoinDebit;
use Modules\Wallet\Services\Ledger\LedgerKey;

/**
 * The wallet of a studio that calls with a player token and sends no order id. The caller has already proved the
 * token and passes the studio's number, the player, the session line and the limits. Every call, answered or refused,
 * leaves a line in f_games_utd__wave_flows.
 *
 * - Bet (type 1): the player's row is locked and the balance must cover the bet.
 * - Win (type 2): only after a bet of the same session within `win_without_bet_minutes`, and it uses that bet up. More
 *   wins of the same bet (free spins) are paid while their amounts differ, up to WINS_PER_BET. An equal win with no new
 *   bet can be a second call for the first one, so it is HELD for an admin, not paid and not lost; inside
 *   DEDUPE_SECONDS with no bet left for it, it is a repeat: answered like the first, adding nothing.
 * - A win above `max_single_win`, over the player's `max_net_win_per_day` (from 00:00 GMT) or over the studio's limit is
 *   HELD too. A held win is recorded and answered with success, so the provider does not retry.
 * - The whole studio: the net is what all its players won (paid or held) minus what they bet, over the last hour and
 *   over the day. Past `studio_hold_*` new wins are held. Past `studio_block_*` the outcome carries `block` and the
 *   studio goes into FULL HOLD: every new win is held and play goes on, until an admin lifts it. The block counts
 *   again from that moment (`full_hold_lifted_at`). One player adds at most his own day limit to the net.
 * - A player may make `rate_per_minute` calls a minute.
 *
 * Locks are always taken in the same order: the player's row, then the studio's. A refusal is written after its
 * transaction ends, or it would roll back with it.
 */
class StudioWallet
{
    public const DEDUPE_SECONDS = 3;

    /** How many wins one bet may have. */
    public const WINS_PER_BET = 100;

    /** Why a win is held when its bet is used up. */
    public const NO_BET_LEFT = 'no_bet_left';

    public const OK = 'ok';
    public const HELD = 'held';
    public const DUPLICATE = 'duplicate';
    public const INVALID_AMOUNT = 'invalid_amount';
    public const INVALID_TYPE = 'invalid_type';
    public const INSUFFICIENT = 'insufficient';
    public const WIN_WITHOUT_BET = 'win_without_bet';
    public const RATE_LIMITED = 'rate_limited';
    public const USER_MISSING = 'user_missing';

    /** The reasons a win is held for the whole studio, and the ones that put it in full hold. */
    public const STUDIO_HOUR_CAP = 'studio_hour_cap';
    public const STUDIO_DAY_CAP = 'studio_day_cap';
    public const STUDIO_FULL_HOLD = 'studio_full_hold';
    public const STUDIO_HOUR_BLOCK = 'studio_hour_block';
    public const STUDIO_DAY_BLOCK = 'studio_day_block';

    /**
     * @param array{max_single_win:int,max_net_win_per_day:int,rate_per_minute:int,win_without_bet_minutes:int,studio_hold_hour:int,studio_block_hour:int,studio_hold_day:int,studio_block_day:int} $caps
     */
    public function submit(int $studio, int $userId, int $sessionId, mixed $betAmount, mixed $type, array $caps, ?string $ip = null): StudioOutcome
    {
        $kind = self::asType($type);
        $amount = self::asAmount($betAmount);

        if ($this->tooMany($userId, $caps)) {
            return $this->refuse($studio, $userId, $sessionId, $kind, $amount, $betAmount, self::RATE_LIMITED, $ip);
        }
        if ($kind === null) {
            return $this->refuse($studio, $userId, $sessionId, null, $amount, $betAmount, self::INVALID_TYPE, $ip);
        }
        if ($amount === null) {
            return $this->refuse($studio, $userId, $sessionId, $kind, null, $betAmount, self::INVALID_AMOUNT, $ip);
        }

        $result = DB::transaction(fn () => $kind === 1
            ? $this->bet($studio, $userId, $sessionId, $amount, $caps, $ip)
            : $this->win($studio, $userId, $sessionId, $amount, $caps, $ip));

        if (is_string($result)) {
            return $this->refuse($studio, $userId, $sessionId, $kind, $amount, $betAmount, $result, $ip);
        }

        return $result;
    }

    /**
     * Whether the player reached his calls per minute. Counted again under his row's lock, so parallel calls cannot
     * all pass.
     */
    private function tooMany(int $uid, array $caps): bool
    {
        return StudioFlow::where('user_id', $uid)->where('created_at', '>=', now()->subMinute())->count() >= $caps['rate_per_minute'];
    }

    /** @return StudioOutcome|string a refusal comes back as its reason and is written after the transaction */
    private function bet(int $studio, int $uid, int $sessionId, int $amount, array $caps, ?string $ip): StudioOutcome|string
    {
        $balance = DB::table('users')->where('id', $uid)->lockForUpdate()->value('coin_balance');
        if ($balance === null) {
            return self::USER_MISSING;
        }
        if ($this->tooMany($uid, $caps)) {
            return self::RATE_LIMITED;
        }
        if ($amount > LedgerKey::MAX_COINS_PER_CALL || (int) $balance < $amount || ! \App\Services\AppFeatureService::isEnable('games')) {
            return self::INSUFFICIENT;
        }

        $user = User::withoutProfileAppends()->find($uid);
        try {
            $after = (int) CoinDebit::chargeMerged($user, $amount, UserCoinLogType::COIN_GAME);
        } catch (NotInfMoneyException) {
            return self::INSUFFICIENT;
        }

        $this->line($studio, $uid, $sessionId, 1, $amount, $amount, $amount, 0, StudioFlow::APPLIED, null, $after, null, $ip);

        return new StudioOutcome(true, self::OK, $after);
    }

    /**
     * The studio's row is locked right after the player's and before any plain read. Every win of the studio waits
     * there, and the first plain read fixes what this transaction sees, so the totals include all earlier wins.
     */
    private function win(int $studio, int $uid, int $sessionId, int $amount, array $caps, ?string $ip): StudioOutcome|string
    {
        $balance = DB::table('users')->where('id', $uid)->lockForUpdate()->value('coin_balance');
        if ($balance === null) {
            return self::USER_MISSING;
        }
        DB::table('f_games_utd__studios')->where('number', $studio)->lockForUpdate()->value('id');
        if ($this->tooMany($uid, $caps)) {
            return self::RATE_LIMITED;
        }
        $balance = (int) $balance;

        $betsFrom = now()->subMinutes($caps['win_without_bet_minutes']);
        $bets = fn () => StudioFlow::where('session_id', $sessionId)->where('type', 1)->where('status', StudioFlow::APPLIED);
        $wins = fn () => StudioFlow::where('session_id', $sessionId)->where('type', 2)->whereIn('status', StudioFlow::COUNTED);

        $equal = $wins()->where('amount', $amount)->where('created_at', '>=', now()->subSeconds(self::DEDUPE_SECONDS))->orderBy('id')->get(['id', 'balance_after']);
        $repeat = $equal->last();
        if ($repeat !== null && $bets()->where('created_at', '>=', $betsFrom)->where('id', '>', (int) $wins()->where('id', '<', $equal->first()->id)->max('id'))->count() <= $equal->count()) {
            $this->line($studio, $uid, $sessionId, 2, $amount, $amount, 0, 0, StudioFlow::DUPLICATE, 'repeat', $balance, null, $ip);

            return new StudioOutcome(true, self::DUPLICATE, (int) ($repeat->balance_after ?? $balance));
        }

        $lastBet = $bets()->orderByDesc('id')->first(['id', 'created_at']);
        if ($lastBet === null || Carbon::parse($lastBet->created_at)->lt($betsFrom)) {
            return self::WIN_WITHOUT_BET;
        }
        // No provider id tells two equal wins from one win sent twice, so a person decides.
        $noBetLeft = $repeat !== null
            || $wins()->where('id', '>', $lastBet->id)->where('amount', $amount)->exists()
            || $wins()->where('id', '>', $lastBet->id)->count() >= self::WINS_PER_BET;

        $dayStart = now()->startOfDay();
        $hourStart = now()->subHour();
        // Read after the lock, so a change that committed while this call waited is seen. The caller may pass a
        // function or plain values.
        $state = isset($caps['full_hold_state']) && is_callable($caps['full_hold_state']) ? ($caps['full_hold_state'])() : $caps;
        $latched = ($state['full_hold'] ?? false) === true;
        $lifted = isset($state['full_hold_lifted_at']) ? Carbon::createFromTimestamp((int) $state['full_hold_lifted_at']) : null;
        $mine = $this->totals($studio, ['day' => $dayStart], $uid)['day'];
        // The block counts from the moment an admin lifted the full hold; the hold limits count the whole window.
        ['day' => $studioDay, 'hour' => $studioHour, 'block_day' => $blockDay, 'block_hour' => $blockHour] = $this->totals($studio, [
            'day' => $dayStart, 'hour' => $hourStart,
            'block_day' => $lifted !== null && $lifted->gt($dayStart) ? $lifted : $dayStart,
            'block_hour' => $lifted !== null && $lifted->gt($hourStart) ? $lifted : $hourStart,
        ], null, $caps['max_net_win_per_day']);

        $single = $caps['max_single_win'];
        $space = [
            'day_cap' => max(0, $caps['max_net_win_per_day'] - ($mine['paid'] - $mine['bets'])),
            self::STUDIO_HOUR_CAP => max(0, $caps['studio_hold_hour'] - ($studioHour['asked'] - $studioHour['bets'])),
            self::STUDIO_DAY_CAP => max(0, $caps['studio_hold_day'] - ($studioDay['asked'] - $studioDay['bets'])),
        ];
        if ($latched) {
            $space = [self::STUDIO_FULL_HOLD => 0] + $space;
        }
        asort($space);
        $credit = $amount > $single || $noBetLeft ? 0 : min($amount, reset($space));
        $held = $amount - $credit;

        $after = $balance;
        if ($credit > 0) {
            $after = (int) CoinCredit::credit(User::withoutProfileAppends()->find($uid), $credit, UserCoinLogType::COIN_GAME);
        }

        $reason = match (true) {
            $held === 0 => null,
            $amount > $single => 'single_cap',
            $noBetLeft => self::NO_BET_LEFT,
            default => (string) array_key_first($space),
        };
        $key = $noBetLeft ? null : hash('sha256', $sessionId . '|' . $amount . '|' . intdiv(now()->timestamp, self::DEDUPE_SECONDS));
        $this->line($studio, $uid, $sessionId, 2, $amount, $amount, $credit, $held, $held > 0 ? StudioFlow::HELD : StudioFlow::APPLIED, $reason, $after, $key, $ip);
        if ($held > 0) {
            $this->alert($studio, $uid, $reason, $held);
        }

        // What this win adds to the studio's net: nothing when it is above the single-win limit or has no bet left,
        // else at most the player's day limit.
        $asks = $amount > $single || $noBetLeft ? 0 : min($amount, $caps['max_net_win_per_day']);
        $block = null;
        if (! $latched) {
            if ($blockHour['asked'] + $asks - $blockHour['bets'] > $caps['studio_block_hour']) {
                $block = self::STUDIO_HOUR_BLOCK;
            } elseif ($blockDay['asked'] + $asks - $blockDay['bets'] > $caps['studio_block_day']) {
                $block = self::STUDIO_DAY_BLOCK;
            }
        }

        return new StudioOutcome(true, $held > 0 ? self::HELD : self::OK, $after, $block);
    }

    /**
     * The totals of a studio, or of one player in it, since each given moment, in one query: `paid` = coins paid on
     * wins, `asked` = what the wins asked for (paid + held, without wins held for the single-win limit or with no bet
     * left), `bets` = coins taken. With `$askedCap`, one player adds at most that to `asked`.
     *
     * @param array<string,Carbon> $since window name => its start
     * @return array<string,array{paid:int,asked:int,bets:int}>
     */
    private function totals(int $studio, array $since, ?int $uid, ?int $askedCap = null): array
    {
        $select = ['user_id', 'type'];
        $bindings = [];
        foreach ($since as $name => $from) {
            $select[] = "SUM(CASE WHEN created_at >= ? THEN credited ELSE 0 END) as paid_{$name}";
            $select[] = "SUM(CASE WHEN created_at >= ? AND (reason IS NULL OR reason NOT IN ('single_cap', 'no_bet_left')) THEN held ELSE 0 END) as held_{$name}";
            $bindings[] = $bindings[] = $from->toDateTimeString();
        }
        $rows = StudioFlow::where('studio', $studio)->where('created_at', '>=', min($since))->whereIn('status', StudioFlow::COUNTED)
            ->when($uid !== null, fn ($q) => $q->where('user_id', $uid))
            ->groupBy('user_id', 'type')->selectRaw(implode(', ', $select), $bindings)->get();

        $out = [];
        foreach (array_keys($since) as $name) {
            $out[$name] = ['paid' => 0, 'asked' => 0, 'bets' => 0];
            foreach ($rows as $row) {
                $paid = (int) $row->{'paid_' . $name};
                if ((int) $row->type === 1) {
                    $out[$name]['bets'] += $paid;
                } else {
                    $asked = $paid + (int) $row->{'held_' . $name};
                    $out[$name]['paid'] += $paid;
                    $out[$name]['asked'] += $askedCap === null ? $asked : min($asked, $askedCap);
                }
            }
        }

        return $out;
    }

    private function line(int $studio, int $uid, ?int $sessionId, ?int $type, mixed $raw, ?int $amount, int $credited, int $held, string $status, ?string $reason, ?int $balanceAfter, ?string $key, ?string $ip): StudioFlow
    {
        return StudioFlow::create([
            'studio' => $studio, 'user_id' => $uid, 'session_id' => $sessionId, 'type' => $type,
            'raw_amount' => $raw === null ? null : mb_substr(is_scalar($raw) ? (string) $raw : gettype($raw), 0, 64),
            'amount' => $amount, 'credited' => $credited, 'held' => $held, 'status' => $status, 'reason' => $reason,
            'balance_after' => $balanceAfter, 'dedupe_key' => $key, 'ip' => $ip === null ? null : mb_substr($ip, 0, 45), 'created_at' => now(),
        ]);
    }

    private function refuse(int $studio, int $uid, ?int $sessionId, ?int $type, ?int $amount, mixed $raw, string $reason, ?string $ip): StudioOutcome
    {
        $balance = DB::table('users')->where('id', $uid)->value('coin_balance');
        try {
            $this->line($studio, $uid, $sessionId, $type, $raw, $amount, 0, 0, StudioFlow::REJECTED, $reason, $balance === null ? null : (int) $balance, null, $ip);
            $this->alert($studio, $uid, $reason, 0);
        } catch (\Throwable $e) {
            Log::error('Studio flow line failed', \App\Support\FailureForLog::of($e));
        }

        return new StudioOutcome(false, $reason, (int) ($balance ?? 0));
    }

    /**
     * Records a call turned away before the wallet (an address or signature the studio does not accept, a banned
     * account): one line a minute per player and reason, with the address. Nothing moves.
     */
    public function refusedAtTheDoor(int $studio, int $uid, int $sessionId, string $reason, ?string $ip): void
    {
        if (! Cache::add('games_utd:studio_door:' . $studio . ':' . $uid . ':' . $reason, 1, 60)) {
            return;
        }
        $this->refuse($studio, $uid, $sessionId, null, null, null, $reason, $ip);
    }

    /** Tells the staff about the studio as a whole: it went into full hold, or it has no source check. */
    public function announceBlock(int $studio, string $reason): void
    {
        DB::afterCommit(fn () => $this->tellTheStaff(['studio' => $studio, 'reason' => $reason]));
    }

    /**
     * One notice per studio, player and reason in ten minutes, sent once the win's transaction is committed: the notice
     * writes a row, and a failed query inside the transaction would abort it on PostgreSQL and take the win back.
     */
    private function alert(int $studio, int $uid, string $reason, int $held): void
    {
        DB::afterCommit(function () use ($studio, $uid, $reason, $held): void {
            $who = str_starts_with($reason, 'studio_') ? 0 : $uid;
            if (Cache::add('games_utd:studio_alert:' . $studio . ':' . $who . ':' . $reason, 1, 600)) {
                $this->tellTheStaff(['studio' => $studio, 'user_id' => $uid, 'reason' => $reason, 'held' => $held]);
            }
        });
    }

    /** @param array{studio:int,reason:string,user_id?:int,held?:int} $about */
    private function tellTheStaff(array $about): void
    {
        $words = ['studio' => $about['studio'], 'user' => $about['user_id'] ?? '', 'held' => $about['held'] ?? 0];
        Notifier::sendSafely('games_utd.admin_studio_alert', 'admins', [
            'studio' => (string) $about['studio'],
            'reason' => fn (string $language): string => __('games_utd::studio.alert_' . $about['reason'], $words, $language),
        ], ['data' => $about]);
    }

    /** 1 or 2, as a number or a digit; anything else is not a type. */
    public static function asType(mixed $type): ?int
    {
        if (is_int($type) || (is_string($type) && preg_match('/^[12]$/D', $type) === 1)) {
            return in_array((int) $type, [1, 2], true) ? (int) $type : null;
        }

        return null;
    }

    /** A whole positive number written as such: "-5", "1e3", "0", 12.5, true and an array are not amounts. */
    public static function asAmount(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value > 0 ? $value : null;
        }
        if (is_float($value) && $value == floor($value) && $value > 0 && $value < 1e15) {
            return (int) $value;
        }
        if (is_string($value) && preg_match('/^[1-9][0-9]{0,17}$/D', $value) === 1) {
            return (int) $value;
        }

        return null;
    }
}
