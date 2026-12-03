<?php

declare(strict_types=1);

namespace Modules\Wallet\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Wallet\Exceptions\CoinRateNotSet;

/**
 * THE price of the coin: N = how many coins are 1 USD, a whole number from 1 up. Bound to the base port App\Contracts\CoinRate by the wallet.
 *
 * The source is f_wallet__coin_rate_history (append-only, the database refuses an UPDATE or DELETE): the newest row is the price now, every
 * earlier row is when and by whom it changed. No default lives in code: a database with no row has no price (CoinRateNotSet) until the
 * install seeds one (10,000 on a new server; a server that already had `configs.one_usd_value_in_coins` keeps that value as its first row).
 * There is no cap on lowering it (owner decision): lowering only comes back as `lowered => true` so the panel can warn in text.
 *
 * `configs.one_usd_value_in_coins` is kept equal to the newest row on every change: the readers that still read it by name
 * (Common::getConfig) see the same number until each is moved onto the port.
 */
class CoinRate implements \App\Contracts\CoinRate
{
    public const TABLE = 'f_wallet__coin_rate_history';

    public const CONFIG_KEY = 'one_usd_value_in_coins';

    /** the database lock that serialises changes of the price */
    private const LOCK = 'wallet:coin_rate_change';

    /** the price a NEW server is seeded with */
    public const SEED = 10000;

    /** the largest price accepted: a typing mistake (an extra zero, a pasted number) is refused rather than priced */
    public const MAX = 1_000_000_000;

    protected function table(): string
    {
        return self::TABLE;
    }

    public function current(): int
    {
        $rate = DB::table($this->table())->orderByDesc('id')->value('rate');
        if ($rate === null) {
            throw new CoinRateNotSet('The coin price is not set: the wallet has no row in ' . $this->table() . '.');
        }

        return (int) $rate;
    }

    /** below this a held price is not a price: the old fresh-install seeder wrote 10, and seeding 10 (or 10,000 over it) would re-price every coin on the server */
    public const MIN_PLAUSIBLE = 100;

    /**
     * The first row of a new history: the whole number the server already holds in `configs.one_usd_value_in_coins` (it is never overwritten), or SEED when
     * it holds NO price at all (null). A held value that is not a plausible price (not a number, below MIN_PLAUSIBLE, above MAX) is NOT replaced by a default
     * and not carried: it throws, so the deploy stops and a person decides the price.
     *
     * @throws \RuntimeException a held value that is no plausible price
     */
    public static function firstRate(mixed $held): int
    {
        if ($held === null) {
            return self::SEED;
        }
        // a stored number is read as a number: "7000.00", "7,000", " 7000 ", "1e4" are 7000 / 7000 / 7000 / 10000; a fraction is cut ("7000.5" = 7000)
        $text = is_string($held) || is_int($held) || is_float($held) ? str_replace([',', ' '], '', trim((string) $held)) : '';
        $number = is_numeric($text) && is_finite((float) $text) ? floor((float) $text) : null;
        // the range is checked on the number before it becomes an integer ("1e20" would wrap or saturate there)
        if ($number === null || $number < self::MIN_PLAUSIBLE || $number > self::MAX) {
            throw new \RuntimeException(
                'configs.one_usd_value_in_coins holds ' . (is_scalar($held) ? "'" . $held . "'" : gettype($held)) . ', which is not a plausible coin price (a whole number from '
                . self::MIN_PLAUSIBLE . ' to ' . self::MAX . '): refusing to seed the price history from it or to replace it. Decide the price, set the config to it (or remove the row to seed '
                . self::SEED . '), then run this migration again.'
            );
        }

        return (int) $number;
    }

    public static function isValid(mixed $value): bool
    {
        return (is_int($value) || (is_string($value) && preg_match('/^[0-9]{1,10}\z/', $value) === 1))
            && (int) $value >= 1 && (int) $value <= self::MAX;
    }

    /**
     * Set a new price. The administrator types the new number a second time (`$confirm`, exactly the same digits): a typed price is money.
     *
     * @return array{from: ?int, to: int, lowered: bool}
     *
     * @throws \InvalidArgumentException a price that is not a whole number in range, or a confirmation that is not the same number
     */
    public function change(int|string $to, string $confirm, int $adminId, ?string $note = null): array
    {
        if (! self::isValid($to)) {
            throw new \InvalidArgumentException('the coin price is a whole number from 1 to ' . self::MAX);
        }
        $to = (int) $to;
        if (trim($confirm) !== (string) $to) {
            throw new \InvalidArgumentException('the confirmation is not the same number');
        }

        // One change at a time, by a named lock of the database (not by row locks: two changes inserting after the same newest row deadlock under them),
        // and the transaction itself is retried if the database still picks it as a deadlock victim.
        // the lock name carries the database name: two installs sharing one database server never wait for each other
        $got = (int) DB::selectOne("SELECT GET_LOCK(CONCAT(DATABASE(), ':', ?), 10) AS got", [self::LOCK])->got;
        if ($got !== 1) {
            throw new \RuntimeException('the coin price is being changed by someone else: try again');
        }
        try {
            $result = $this->changeLocked($to, $adminId, $note);
        } finally {
            DB::select("SELECT RELEASE_LOCK(CONCAT(DATABASE(), ':', ?))", [self::LOCK]);
        }
        Cache::forget('all_configs');

        return ['from' => $result['from'], 'to' => $result['to'], 'lowered' => $result['lowered']];
    }

    /** @return array{from: ?int, to: int, lowered: bool, changed: bool} */
    private function changeLocked(int $to, int $adminId, ?string $note): array
    {
        return DB::transaction(function () use ($to, $adminId, $note) {
            $from = DB::table($this->table())->orderByDesc('id')->lockForUpdate()->value('rate');
            $from = $from === null ? null : (int) $from;
            if ($from === $to) {
                // the same price again adds no history row, but it still brings the config row to it: an administrator can mend a config that drifted by typing the price again
                $this->mirrorToConfig($to);

                return ['from' => $from, 'to' => $to, 'lowered' => false, 'changed' => false];
            }
            DB::table($this->table())->insert([
                'rate' => $to, 'previous_rate' => $from, 'changed_by' => $adminId, 'note' => $note === null ? null : mb_substr($note, 0, 191),
            ]);
            $this->mirrorToConfig($to);

            return ['from' => $from, 'to' => $to, 'lowered' => $from !== null && $to < $from, 'changed' => true];
        }, 3);
    }

    private function mirrorToConfig(int $rate): void
    {
        $updated = DB::table('configs')->where('name', self::CONFIG_KEY)->update(['value' => (string) $rate, 'updated_at' => now()]);
        if ($updated === 0 && ! DB::table('configs')->where('name', self::CONFIG_KEY)->exists()) {
            DB::table('configs')->insert(['name' => self::CONFIG_KEY, 'value' => (string) $rate, 'desc' => null, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    /** @return list<object> newest first: when, who, from, to */
    public static function history(int $limit = 20): array
    {
        return DB::table(self::TABLE)->orderByDesc('id')->limit($limit)->get()->all();
    }
}
