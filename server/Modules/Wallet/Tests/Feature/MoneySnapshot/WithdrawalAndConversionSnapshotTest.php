<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests\Feature\MoneySnapshot;

use App\Models\User;
use App\Services\SettingsService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;
use Modules\PaymentGateways\Entities\ShippingAgency;
use Modules\PaymentGateways\Services\ChargeRepoService;
use Modules\Wallet\Services\Ledger\CoinLedger;
use Modules\Wallet\Services\UserWalletService;
use Modules\Wallet\Support\CoinRate;
use Modules\Wallet\Support\ConvertRates;
use Modules\Withdrawal\Entities\WithdrawalMethod;
use Modules\Withdrawal\Services\WithdrawalRefused;
use Modules\Withdrawal\Services\WithdrawalService;
use Modules\Withdrawal\Support\WithdrawerKind;
use Modules\Withdrawal\Support\WithdrawerKinds;

/**
 * THE FROZEN SNAPSHOT of the money behaviour that the cards of "dollars and withdrawal belong to the agencies" (K1, K2, K3a, K3b, K4) must not change
 * (plan of 2026-11-14, item 6.3): a JSON file, taken from the code as it was BEFORE the first card (a902326cc1), and compared byte for byte after each card.
 * It is not a diff of text: it is what the code DOES. For each of the three kinds that withdraw (host, host_agency, bd): the kind's own
 * answers, the quote, a request (the hold in the pot), a rejection (the hold given back, nothing in the ledger), an approval (the pot cut for good and the
 * legs of the ledger: the net, the fee, the coins that left), and a request above what the pot holds (refused, nothing held). And the three conversions of
 * dollars into coins (for himself, for a user, for a charge agency): the coins that arrived, the two legs of the dollars and the fee, the pot cut.
 *
 * Ids never go into the file (an id is a name here: requester, pot, request, receiver); amounts are exact strings.
 *
 * The file is rewritten only on purpose: MONEY_SNAPSHOT_WRITE=1 (it is a fixtures run, so it runs on the laptop). A card that changes the file has changed
 * the money: it does not rewrite it, it fixes the card.
 */
final class WithdrawalAndConversionSnapshotTest extends AgencyRegressionTestCase
{
    private const FILE = __DIR__ . '/../../Fixtures/money-snapshot-1114.json';

    /** the registered classes of the three kinds; only used when a kind is not registered in this process (another test flushed the registry) */
    private const KIND_CLASSES = [
        'host' => [\Modules\AgencyApp\Support\Withdrawal\HostWithdrawerKind::class, 'agencies'],
        'host_agency' => [\Modules\AgencyApp\Support\Withdrawal\HostAgencyWithdrawerKind::class, 'agencies'],
        'bd' => [\Modules\Bd\Support\BdWithdrawerKind::class, 'bd'],
    ];

    private WithdrawalService $service;

    private WithdrawalMethod $method;

    /** the second method: the smallest payout is a cent, so the odd amounts are asked for */
    private WithdrawalMethod $method2;

    /** @var array<string,array<int,string>> kind of thing => id => the name it has in the file (user 5 and agency 5 are two different things) */
    private array $names = [];

    protected function requiredTables(): array
    {
        return ['users', 'agencies', 'users_wallets', 'agency_wallets', 'wallet_logs', 'charges', 'f_withdrawal__requests', 'f_withdrawal__methods', 'bd_monthly_earnings', 'admin_users', 'user_target_earnings', CoinLedger::TABLE];
    }

    protected function setUp(): void
    {
        parent::setUp();
        foreach (self::KIND_CLASSES as [$class]) {
            if (! class_exists($class)) {
                $this->markTestSkipped("needs {$class}: the host, host agency and BD kinds, and the withdrawal add-on, installed together");
            }
        }
        config(['wallet.ledger_mode' => 'strict']);
        foreach (self::KIND_CLASSES as $key => [$class, $owner]) {
            if (WithdrawerKinds::get($key) === null) {
                WithdrawerKinds::register(new $class(), $owner);
            }
        }
        $this->service = app(WithdrawalService::class);
        $settings = app(SettingsService::class);
        $settings->set(WithdrawalService::WINDOW_FROM, 1);
        $settings->set(WithdrawalService::WINDOW_TO, 31);
        \App\Services\Settings\SensitiveKeyGuard::withGuardedKeyWrite(fn () => $settings->set('bd_stop_charge', 0));
        Cache::forget('all_settings');
        $this->method = WithdrawalMethod::create(['name' => 'Bank', 'name_en' => 'Bank transfer', 'fee_percent' => 2, 'min_amount' => 1, 'is_active' => true]);
        $this->method2 = WithdrawalMethod::create(['name' => 'Wallet', 'name_en' => 'Mobile wallet', 'fee_percent' => 2, 'min_amount' => '0.01', 'is_active' => true]);
    }

    protected function tearDown(): void
    {
        Cache::forget('all_settings');
        parent::tearDown();
    }

    private function person(string $tag, array $extra = []): User
    {
        return User::create(array_merge(['name' => 'snap-' . $tag . '-' . uniqid(), 'uid' => 'SNP' . random_int(1000000, 9999999), 'email' => uniqid('snap') . '@example.test', 'coin_balance' => 0], $extra));
    }

    private function label(int|string|null $id, string $type, string $as): int|string|null
    {
        if ($id !== null) {
            $this->names[$type][(int) $id] = $as;
        }

        return $id;
    }

    /** a value that is an id of a thing the scenario made is written as its name; anything else as it is */
    private function norm(mixed $value, string $type): mixed
    {
        if ($value === null) {
            return null;
        }
        if (is_int($value) || (is_string($value) && ctype_digit($value))) {
            return $this->names[$type][(int) $value] ?? $value;
        }

        return $value;
    }

    private function accountType(string $accountKind): string
    {
        return in_array($accountKind, ['user', 'agency', 'bd'], true) ? $accountKind : 'other';
    }

    /** @return array<string,mixed> */
    private function money(object|array|null $row, array $columns): array
    {
        $row = (array) $row;
        $out = [];
        foreach ($columns as $column) {
            $out[$column] = array_key_exists($column, $row) && $row[$column] !== null ? (string) $row[$column] : null;
        }

        return $out;
    }

    /** the legs of the ledger found by a filter, in the order they were written, with every id as a name and every amount exact */
    private function legs(callable $filter, string $keyType): array
    {
        $rows = $filter(DB::table(CoinLedger::TABLE))->orderBy('id')->get();
        $txns = [];
        $out = [];
        foreach ($rows as $r) {
            $txns[$r->txn_id] ??= count($txns) + 1;
            $key = $r->idempotency_key === null ? null : preg_replace_callback('/(?<=:)\d+(?=(:|\z))/', fn (array $m) => (string) $this->norm($m[0], $keyType), (string) $r->idempotency_key);
            $out[] = [
                'txn' => $txns[$r->txn_id], 'leg' => (int) $r->leg_no, 'unit' => $r->unit,
                'account' => $r->account_kind . ($r->account_ref === null ? '' : ':' . $this->norm($r->account_ref, $this->accountType($r->account_kind))),
                'user' => $this->norm($r->user_id, 'user'), 'amount' => (int) $r->amount, 'class' => $r->class, 'feature' => $r->feature, 'reason' => $r->reason,
                'legacy_type' => $r->legacy_type, 'counterparty' => $r->counterparty_kind . ($r->counterparty_ref === null ? '' : ':' . $this->norm($r->counterparty_ref, $this->accountType($r->counterparty_kind))),
                'ref_type' => $r->ref_type, 'ref_id' => $this->norm($r->ref_id, $keyType), 'rate_n' => $r->rate_n === null ? null : (string) $r->rate_n,
                'usd_value' => $r->usd_value === null ? null : (int) $r->usd_value, 'fee_percent' => $r->fee_percent === null ? null : (string) $r->fee_percent,
                'key' => $key, 'actor_admin' => $r->actor_admin_id === null ? null : 'admin',
            ];
        }
        $sums = [];
        foreach ($out as $leg) {
            $sums[$leg['txn'] . ':' . $leg['unit']] = ($sums[$leg['txn'] . ':' . $leg['unit']] ?? 0) + $leg['amount'];
        }

        return ['legs' => $out, 'sum_of_each_operation_by_unit' => $sums];
    }

    private function requestRow(int $id, string $sourceType): array
    {
        $r = DB::table('f_withdrawal__requests')->where('id', $id)->first();

        return [
            'kind_key' => $r->kind_key, 'source' => $this->norm($r->source_id, $sourceType), 'requester' => $this->norm($r->requester_id, 'user'), 'currency' => $r->currency,
            'gross' => (string) $r->gross, 'rate' => (string) $r->rate, 'payout' => (string) $r->payout, 'fee_percent' => (string) $r->fee_percent,
            'fee' => (string) $r->fee, 'net' => (string) $r->net, 'status' => $r->status, 'decided_by' => $r->decided_by === null ? null : 'admin',
            'reject_reason' => $r->reject_reason, 'method_name' => $r->method_name,
        ];
    }

    private function ask(User $user, string $key, string $amount, bool $smallMethod = false): \Modules\Withdrawal\Entities\WithdrawalRequest
    {
        $method = $smallMethod ? $this->method2 : $this->method;
        $quote = $this->service->quote($user, $key, $method->id, $amount)['quote_id'];

        return $this->service->request($user, $key, $method->id, $amount, [], $quote);
    }

    /** every number in a text that is an id of a thing the scenario made is written as the name of the thing (the keys and refs of the logs carry ids) */
    private function mask(?string $text): ?string
    {
        if ($text === null) {
            return null;
        }

        return preg_replace_callback('/\d+/', function (array $m): string {
            foreach (['request', 'user', 'agency', 'bd', 'charge'] as $type) {
                if (isset($this->names[$type][(int) $m[0]])) {
                    return $this->names[$type][(int) $m[0]];
                }
            }

            return $m[0];
        }, $text);
    }

    /** the lines a kind's pot writes to its own history table, in the order they were written (the operation, the type, the amount, what it held before and after) */
    private function walletLines(string $table, string $column, int $id): array
    {
        return DB::table($table)->where($column, $id)->orderBy('id')->get()->map(fn ($r) => [
            'operation' => $r->operation, 'type' => $r->type, 'amount' => (string) $r->amount, 'before' => (string) $r->before_amount, 'after' => (string) $r->after_amount,
            'related_id' => $this->mask((string) $r->related_id), 'related_type' => $r->related_type ?? null, 'operation_key' => $this->mask($r->operation_key),
        ])->all();
    }

    /** the same lines, counted: how many of each operation and type, and what they add up to */
    private function totalsOf(array $lines): array
    {
        $totals = [];
        foreach ($lines as $line) {
            $key = isset($line['operation']) ? $line['operation'] . '/' . $line['type'] : $line['kind'] . '/' . ($line['to_kind'] ?? '-') . '/' . ($line['status'] ?? '-');
            $totals[$key] = ['count' => ($totals[$key]['count'] ?? 0) + 1, 'amount' => bcadd($totals[$key]['amount'] ?? '0', $line['amount'] ?? $line['usd'], 2)];
        }
        ksort($totals);

        return $totals;
    }

    private function bdLines(int $bd): array
    {
        return DB::table('f_bd__wallet_logs')->where('bd_id', $bd)->orderBy('id')->get()->map(fn ($r) => [
            'kind' => $r->kind, 'to_kind' => $r->to_kind, 'to' => $this->norm($r->to_id, $r->to_kind === 'agency' ? 'agency' : 'user'), 'usd' => (string) $r->usd,
            'coins' => $r->coins === null ? null : (int) $r->coins, 'withdrawal_request' => $this->norm($r->withdrawal_request_id, 'request'), 'status' => $r->status,
        ])->all();
    }

    /**
     * One kind through everything: its answers, the quote, a request and its rejection, a request and its approval, the requests of odd amounts (cents that do
     * not divide, a fee that rounds, a hold spread over two rows), and a request that is too big. After each step: the pot, the history lines of the pot.
     *
     * @param  callable(): array<string,mixed>  $pot  what the pot holds now
     * @param  callable(): array<int,mixed>  $lines  the history lines the pot wrote so far
     * @param  list<array{0:string,1:string,2:bool,3?:callable}>  $extras  [label, amount, approve, tweak(request) run after the hold and before the verdict]
     */
    private function runKind(string $key, User $requester, string $sourceType, callable $pot, callable $lines, string $reject, string $approve, array $extras, string $tooMuch): array
    {
        $kind = WithdrawerKinds::require($key);
        $out = [
            'kind' => [
                'key' => $kind->key(), 'label_key' => $kind->labelKey(), 'currency' => $kind->currency(), 'currency_label_key' => $kind->currencyLabelKey(),
                'decimals' => $kind->decimals(), 'default_rate' => $kind->defaultRate(), 'priced_by_the_coin_price' => $kind instanceof \Modules\Withdrawal\Support\PricedByCoinRate,
                'unpriced_coin_kind' => WithdrawalService::isUnpricedCoinKind($kind), 'rate_in_force' => WithdrawalService::rateOf($kind),
                'the_requester_has_a_pot' => $kind->requesterSourceId($requester) !== null,
            ],
            'pot_at_start' => $pot(),
        ];
        $out['offered_kinds_of_the_requester'] = array_values(array_map(fn (array $o) => $o['kind']->key(), array_filter($this->service->offered($requester), fn (array $o) => $o['kind']->key() === $key)));

        $quote = $this->service->quote($requester, $key, $this->method->id, $reject);
        unset($quote['quote_id']);
        $out['quote'] = $quote;

        $first = $this->ask($requester, $key, $reject);
        $this->label($first->id, 'request', 'request_1');
        $out['request'] = ['row' => $this->requestRow((int) $first->id, $sourceType), 'pot_after_the_hold' => $pot(), 'available_after_the_hold' => $kind->available((int) $first->source_id), 'lines' => $lines()];

        $this->service->decide((int) $first->id, false, 1, 'frozen snapshot rejection');
        $out['reject'] = ['row' => $this->requestRow((int) $first->id, $sourceType), 'pot_after' => $pot(), 'lines' => $lines(), 'ledger' => $this->legs(fn ($q) => $q->where('ref_type', 'withdrawal')->where('ref_id', (string) $first->id), 'request')];

        $second = $this->ask($requester, $key, $approve);
        $this->label($second->id, 'request', 'request_2');
        $this->service->decide((int) $second->id, true, 1);
        $out['approve'] = ['row' => $this->requestRow((int) $second->id, $sourceType), 'pot_after' => $pot(), 'lines' => $lines(), 'ledger' => $this->legs(fn ($q) => $q->where('ref_type', 'withdrawal')->where('ref_id', (string) $second->id), 'request')];

        foreach ($extras as $i => $extra) {
            [$label, $amount, $approves] = $extra;
            $request = $this->ask($requester, $key, $amount, true);
            $this->label($request->id, 'request', 'request_' . ($i + 3));
            $held = $pot();
            if (isset($extra[3])) {
                ($extra[3])($request);
            }
            $this->service->decide((int) $request->id, $approves, 1, $approves ? null : 'frozen snapshot rejection');
            $out['extra: ' . $label] = [
                'row' => $this->requestRow((int) $request->id, $sourceType), 'pot_after_the_hold' => $held, 'pot_after' => $pot(), 'lines' => $lines(),
                'ledger' => $this->legs(fn ($q) => $q->where('ref_type', 'withdrawal')->where('ref_id', (string) $request->id), 'request'),
            ];
        }

        $before = DB::table('f_withdrawal__requests')->where('requester_id', $requester->id)->count();
        try {
            $this->ask($requester, $key, $tooMuch);
            $out['too_much'] = ['refused' => false];
        } catch (WithdrawalRefused $e) {
            $out['too_much'] = ['refused' => true, 'reason' => $e->reason, 'rows_added' => DB::table('f_withdrawal__requests')->where('requester_id', $requester->id)->count() - $before, 'pot_after' => $pot()];
        }
        $out['pot_at_end'] = $pot();
        $out['lines_at_end'] = $lines();
        $out['line_totals_at_end'] = $this->totalsOf($out['lines_at_end']);

        return $out;
    }

    private function withdrawals(): array
    {
        $out = [];

        // host: the dollar wallet of a user who is a host IN an agency (agency_id > 0)
        $this->names = [];
        $hostOwner = $this->person('host-agency-owner');
        $hostAgency = $this->insertAgency(['app_owner_id' => $hostOwner->id, 'type' => 1, 'status' => 1, 'country_id' => $this->sharedCountryId()]);
        $host = $this->person('host', ['is_host' => 1, 'agency_id' => $hostAgency]);
        $this->label($host->id, 'user', 'requester');
        $this->label($hostAgency, 'agency', 'his_agency');
        DB::table('users_wallets')->insert(['user_id' => $host->id, 'balance' => '100.00', 'cut_amount' => 0, 'pending_amount' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $out['host'] = $this->runKind(
            'host', $host, 'user',
            fn () => $this->money(DB::table('users_wallets')->where('user_id', $host->id)->first(), ['balance', 'cut_amount', 'pending_amount']),
            fn () => $this->walletLines('wallet_logs', 'user_id', (int) $host->id),
            '30.00', '20.00',
            [
                ['cents that do not divide and a fee that rounds', '33.33', true],
                ['a fee of half a cent', '0.25', true],
                ['the hold is partly gone before the verdict (min of the amount and what is held)', '10.00', true, fn ($request) => DB::table('users_wallets')->where('user_id', $host->id)->update(['pending_amount' => '4.00'])],
            ],
            '90.00',
        );

        // host agency: the wallet of the agency, asked by its owner
        $this->names = [];
        $owner = $this->person('agency-owner');
        $this->label($owner->id, 'user', 'requester');
        $agency = $this->insertAgency(['app_owner_id' => $owner->id, 'type' => 1, 'status' => 1, 'country_id' => $this->sharedCountryId()]);
        $this->label($agency, 'agency', 'pot');
        DB::table('agency_wallets')->insert(['agency_id' => $agency, 'balance' => '100.00', 'cut_amount' => 0, 'pending_amount' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $out['host_agency'] = $this->runKind(
            'host_agency', $owner, 'agency',
            fn () => $this->money(DB::table('agency_wallets')->where('agency_id', $agency)->first(), ['balance', 'cut_amount', 'pending_amount']),
            fn () => $this->walletLines('agency_wallet_logs', 'agency_id', $agency),
            '30.00', '20.00',
            [
                ['cents that do not divide and a fee that rounds', '33.33', true],
                ['a fee of half a cent', '0.25', true],
                ['the hold is partly gone before the verdict (min of the amount and what is held)', '10.00', true, fn ($request) => DB::table('agency_wallets')->where('agency_id', $agency)->update(['pending_amount' => '4.00'])],
            ],
            '90.00',
        );

        // bd: the monthly earnings of the BD, two rows (60 and 40): a request of 70 is held, and settled, across both
        $this->names = [];
        $bdUser = $this->person('bd');
        $this->label($bdUser->id, 'user', 'requester');
        $bd = (int) DB::table('admin_users')->insertGetId(['email' => 'snap-bd-' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'name' => 'SNAP', 'type' => 'bd', 'app_id' => $bdUser->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->label($bd, 'bd', 'pot');
        foreach ([[10, '60.00'], [11, '40.00']] as [$month, $usd]) {
            DB::table('bd_monthly_earnings')->insert(['bd_id' => $bd, 'earning_usd' => $usd, 'cut_amount' => 0, 'pending_amount' => 0, 'month' => $month, 'year' => 2026, 'created_at' => now(), 'updated_at' => now()]);
        }
        $out['bd'] = $this->runKind(
            'bd', $bdUser, 'bd',
            function () use ($bd): array {
                $rows = DB::table('bd_monthly_earnings')->where('bd_id', $bd)->orderBy('month')->get(['month', 'earning_usd', 'cut_amount', 'pending_amount']);

                return $rows->map(fn ($r) => $this->money($r, ['month', 'earning_usd', 'cut_amount', 'pending_amount']))->all();
            },
            fn () => $this->bdLines($bd),
            '30.00', '20.00',
            [
                ['a request that needs both months (70 of 40 and 40 left)', '70.00', true],
                ['cents that do not divide', '3.33', false],
            ],
            '90.00',
        );

        return $out;
    }

    /**
     * The conversions of dollars into coins of the two payers that pay from a pot: the host (kind user, his wallet and his earnings) and the BD (kind bd, his
     * monthly earnings by the pot registry). For himself, for a user and for a charge agency; at three amounts under a coin price that does not divide (7777), so
     * the coins and the value of the coins round the way the code rounds them.
     */
    private function conversions(): array
    {
        (new CoinRate())->change(7777, '7777', 1);
        ConvertRates::set(ConvertRates::SELF, 9000);
        ConvertRates::set(ConvertRates::USER, 8000);
        ConvertRates::set(ConvertRates::AGENT, 5000);
        $this->names = [];
        $charges = app(ChargeRepoService::class);

        $hostOwner = $this->makeUser();
        $hostAgency = $this->insertAgency(['app_owner_id' => $hostOwner->id, 'type' => 1, 'status' => 1, 'country_id' => $this->sharedCountryId()]);
        $host = $this->makeUser(['coin_balance' => 0, 'is_host' => 1, 'agency_id' => $hostAgency]);
        $this->label($host->id, 'user', 'host');
        $this->label($hostAgency, 'agency', 'his_agency');
        UserWalletService::storeTransaction($host->id, 'add', 100.0, 'user_transaction', 'qa_fixture_fund', [], 'qa_seed');
        DB::table('user_target_earnings')->insert([
            'user_id' => $host->id, 'earning_usd' => '100', 'agency_earning_usd' => '0', 'app_profit' => '0', 'cut_amount' => '0',
            'month' => (int) date('m'), 'year' => (int) date('Y'), 'is_paid' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $bdUser = $this->makeUser(['coin_balance' => 0]);
        $this->label($bdUser->id, 'user', 'bd_user');
        $bd = (int) DB::table('admin_users')->insertGetId(['email' => 'snap-bdc-' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'name' => 'SNAPC', 'type' => 'bd', 'app_id' => $bdUser->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->label($bd, 'bd', 'bd');
        foreach ([[10, '60.00'], [11, '40.00']] as [$month, $usd]) {
            DB::table('bd_monthly_earnings')->insert(['bd_id' => $bd, 'earning_usd' => $usd, 'cut_amount' => 0, 'pending_amount' => 0, 'month' => $month, 'year' => 2026, 'created_at' => now(), 'updated_at' => now()]);
        }

        $other = $this->makeUser(['coin_balance' => 0]);
        $this->label($other->id, 'user', 'receiver');
        $agencyOwner = $this->makeUser();
        $this->label($agencyOwner->id, 'user', 'receiving_agency_owner');
        $agency = $this->insertAgency(['app_owner_id' => $agencyOwner->id, 'type' => 2, 'coins' => 0, 'country_id' => $this->sharedCountryId()]);
        $this->label($agency, 'agency', 'receiving_agency');

        $hostPot = fn (): array => [
            'wallet' => $this->money(DB::table('users_wallets')->where('user_id', $host->id)->first(), ['balance', 'cut_amount', 'pending_amount']),
            'earnings_cut' => (string) DB::table('user_target_earnings')->where('user_id', $host->id)->value('cut_amount'),
        ];
        $bdPot = fn (): array => DB::table('bd_monthly_earnings')->where('bd_id', $bd)->orderBy('month')->get()->map(fn ($r) => $this->money($r, ['month', 'earning_usd', 'cut_amount', 'pending_amount']))->all();

        // what the charge made: the row of the charge, the coins that arrived, every leg of every operation of it, and the pot after
        $afterCharge = function (User $actor, string $payerKind, string $receiverCoinsBefore, callable $receiverCoins, callable $pot): array {
            $charge = DB::table('charges')->where('charger_id', $actor->id)->orderByDesc('id')->first();
            $this->label((int) $charge->id, 'charge', 'charge');
            $row = (array) $charge;

            return [
                'charge' => $this->money($row, ['amount', 'amount_type', 'charger_type', 'user_charger_type', 'user_type', 'usd', 'rate_n', 'fee_percent', 'convert_bp', 'balance_before', 'balance_after'])
                    + ['receiver' => $this->norm($row['user_id'] ?? null, str_contains((string) $row['user_type'], 'gency') ? 'agency' : 'user'), 'agency' => $this->norm($row['agency_id'] ?? null, 'agency')],
                'receiver_coins_arrived' => (string) ((int) $receiverCoins() - (int) $receiverCoinsBefore),
                // every leg of every operation the charge made: the dollars (named by the reference of the charge) and the coins (named by their key)
                'ledger' => $this->legs(fn ($q) => $q->whereIn('txn_id', fn ($sub) => $sub->select('txn_id')->from(CoinLedger::TABLE)
                    ->where('idempotency_key', 'like', 'usd_to_coin:' . $payerKind . ':charge:' . $charge->id . '%')
                    ->orWhere(fn ($ref) => $ref->where('ref_type', 'charge')->where('ref_id', (string) $charge->id))), 'charge'),
                'pot_after' => $pot(),
            ];
        };

        $out = ['host_pot_at_start' => $hostPot(), 'bd_pot_at_start' => $bdPot()];
        foreach (['3.33', '0.07', '10.00'] as $usd) {
            // the host (kind user)
            Auth::login($host);
            foreach (['to_himself' => $host, 'to_a_user' => $other] as $face => $to) {
                $before = (string) DB::table('users')->where('id', $to->id)->value('coin_balance');
                DB::beginTransaction();
                $priced = $charges->chargeTo($host->fresh(), $to->fresh(), $usd);
                DB::commit();
                $out['host']["{$face} {$usd}"] = ['answer' => $priced] + $afterCharge($host, 'user', $before, fn () => DB::table('users')->where('id', $to->id)->value('coin_balance'), $hostPot);
            }
            $before = (string) DB::table('agencies')->where('id', $agency)->value('coins');
            DB::beginTransaction();
            $priced = $charges->chargeToAgency($host->fresh(), ShippingAgency::find($agency), $usd);
            DB::commit();
            $out['host']["to_a_charge_agency {$usd}"] = ['answer' => $priced] + $afterCharge($host, 'user', $before, fn () => DB::table('agencies')->where('id', $agency)->value('coins'), $hostPot);

            // the BD (kind bd, cut from his pot by the registry)
            Auth::login($bdUser);
            foreach (['to_himself' => $bdUser, 'to_a_user' => $other] as $face => $to) {
                $before = (string) DB::table('users')->where('id', $to->id)->value('coin_balance');
                DB::beginTransaction();
                $priced = $charges->chargeFor('bd', $bd, $bdUser->fresh(), $to->fresh(), $usd);
                \Modules\Bd\Services\BdWalletLog::charge($bd, $face === 'to_himself' ? 'self' : 'user', (int) $to->id, $usd, (int) $priced['coins']);
                DB::commit();
                $out['bd']["{$face} {$usd}"] = ['answer' => $priced] + $afterCharge($bdUser, 'bd', $before, fn () => DB::table('users')->where('id', $to->id)->value('coin_balance'), $bdPot);
            }
            $before = (string) DB::table('agencies')->where('id', $agency)->value('coins');
            DB::beginTransaction();
            $priced = $charges->chargeToAgencyFor('bd', $bd, $bdUser->fresh(), ShippingAgency::find($agency), $usd);
            \Modules\Bd\Services\BdWalletLog::charge($bd, 'agency', $agency, (string) $priced['cost'], (int) $priced['coins']);
            DB::commit();
            $out['bd']["to_a_charge_agency {$usd}"] = ['answer' => $priced] + $afterCharge($bdUser, 'bd', $before, fn () => DB::table('agencies')->where('id', $agency)->value('coins'), $bdPot);
        }
        $out['bd_history_lines_at_end'] = $this->bdLines($bd);

        return $out;
    }

    public function test_the_money_of_the_three_kinds_and_the_conversions_of_the_host_and_the_bd_is_what_was_frozen(): void
    {
        $snapshot = [
            'frozen_at' => 'a902326cc1 (before K1, 2026-11-14)',
            'withdrawal' => $this->withdrawals(),
            'conversion' => $this->conversions(),
        ];
        $json = json_encode($snapshot, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n";

        if (getenv('MONEY_SNAPSHOT_WRITE') === '1') {
            file_put_contents(self::FILE, $json);
            $this->markTestSkipped('the snapshot was written to ' . self::FILE);
        }
        $this->assertFileExists(self::FILE, 'the frozen snapshot is missing');
        $this->assertSame(file_get_contents(self::FILE), $json, 'the money changed: the frozen snapshot (Modules/Wallet/Tests/Fixtures/money-snapshot-1114.json) is not what the code does now');
    }

    public function test_every_operation_in_the_snapshot_sums_to_zero_and_each_kind_is_in_it(): void
    {
        $snapshot = json_decode((string) file_get_contents(self::FILE), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(['host', 'host_agency', 'bd'], array_keys($snapshot['withdrawal']));
        $this->assertSame(['host', 'bd'], array_keys(array_diff_key($snapshot['conversion'], ['host_pot_at_start' => 1, 'bd_pot_at_start' => 1, 'bd_history_lines_at_end' => 1])));
        $this->assertCount(9, $snapshot['conversion']['host']);
        $this->assertCount(9, $snapshot['conversion']['bd']);

        $checked = 0;
        foreach ($snapshot['withdrawal'] as $kind => $one) {
            $this->assertSame([], $one['reject']['ledger']['legs'], "{$kind}: a rejection writes nothing");
            foreach ($one as $step => $detail) {
                if (is_array($detail) && isset($detail['ledger']['sum_of_each_operation_by_unit'])) {
                    foreach ($detail['ledger']['sum_of_each_operation_by_unit'] as $sum) {
                        $this->assertSame(0, $sum, "{$kind} / {$step}: every operation sums to zero");
                        $checked++;
                    }
                }
            }
        }
        foreach (['host', 'bd'] as $payer) {
            foreach ($snapshot['conversion'][$payer] as $step => $detail) {
                foreach ($detail['ledger']['sum_of_each_operation_by_unit'] as $sum) {
                    $this->assertSame(0, $sum, "{$payer} / {$step}: every operation sums to zero");
                    $checked++;
                }
            }
        }
        $this->assertGreaterThan(30, $checked);
    }
}
