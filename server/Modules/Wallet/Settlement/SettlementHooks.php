<?php

declare(strict_types=1);

namespace Modules\Wallet\Settlement;

use App\Features\ManifestSlots;
use App\Features\RemovalChecks;

/**
 * What the wallet adds to the feature contract: the `wallet_credit_types` slot (the ledger types a feature credits through `wallet.credit_coins`) and the `ledger_accounts` slot of a feature.json (a feature that keeps
 * a pool declares it as pool.<slug>.<name>) and the removal check that refuses to detach a feature whose pool still
 * holds money (see FeatureSettlement).
 */
final class SettlementHooks
{
    public static function register(): void
    {
        ManifestSlots::register('wallet', 'ledger_accounts', 'list', fn (array $accounts, array $m): array => self::accountProblems($accounts, $m));
        ManifestSlots::register('wallet', 'wallet_credit_types', 'list', fn (array $types, array $m): array => \Modules\Wallet\Support\CoinCreditReasons::typeProblems($types));
        ManifestSlots::register('wallet', 'wallet_charge_types', 'list', fn (array $types, array $m): array => \Modules\Wallet\Support\CoinChargeReasons::typeProblems($types));
        RemovalChecks::register('wallet', function (string $slug, array $manifest): array {
            $accounts = FeatureSettlement::accountsOf($manifest);

            return [
                'blockers' => FeatureSettlement::make()->removalBlockers($slug, $manifest),
                'notes' => $accounts === [] ? [] : ['ledger accounts (settled and frozen): ' . implode(', ', $accounts)],
            ];
        });
    }

    /** @return list<array{code:string,path:string,message:string}> */
    public static function accountProblems(array $accounts, array $m): array
    {
        $v = [];
        $owner = ($m['kind'] ?? 'feature') === 'addon' && is_string($m['parent'] ?? null) ? $m['parent'] : ($m['slug'] ?? '');
        $own = [$m['slug'] ?? '', $owner];
        foreach ($accounts as $i => $a) {
            $id = is_array($a) ? ($a['id'] ?? null) : null;
            if (! is_string($id) || ! preg_match('/^pool\.([a-z][a-z0-9_]*)\.[a-z][a-z0-9_]*$/D', $id, $mm) || ! in_array($mm[1], $own, true)) {
                $v[] = ['code' => 'ledger_account_name', 'path' => "slots.ledger_accounts.{$i}.id", 'message' => 'ledger account must be pool.<slug of the feature or its parent>.<name>'];
            }
        }

        return $v;
    }
}
