<?php

declare(strict_types=1);

namespace Modules\Wallet\Support;

use App\Admin\Support\PanelSlots;
use Modules\Wallet\Enum\CoinLogType;
use Modules\Wallet\Enum\UserCoinLogType;

/**
 * The reasons a feature may take coins under (`wallet.charge_coins`), besides the three the wallet itself keeps (packs, special_id_purchase, vip).
 * The wallet names none of them: a feature registers its own at boot,
 *
 *   PanelSlots::register('wallet.charge_reason', '<reason>', '<feature slug>', ['type' => '<its own ledger type>', 'title' => '<translation key>',
 *       'sub_type' => '<optional>', 'item_name' => '<optional>']);
 *
 * and lists the type in its signed feature.json: `"slots": {"wallet_charge_types": [{"type": "my_feature_price"}]}`. The type is the feature's own (never a
 * case of the wallet's enum); a reason is accepted only when registered by the one feature that lists its type as a charge type, and a type is
 * either a credit type or a charge type, never both. A feature that is off registers nothing, so its reason is refused.
 */
final class CoinChargeReasons
{
    public const PLACE = 'wallet.charge_reason';

    /** the manifest slot a feature lists its charge types in */
    public const SLOT = 'wallet_charge_types';

    /** @return CoinLogType|null the ledger type of a registered charge reason; null = not accepted */
    public static function typeOf(mixed $reason): ?CoinLogType
    {
        if (! is_string($reason) || $reason === '') {
            return null;
        }
        $slot = PanelSlots::get(self::PLACE, $reason);
        $owner = PanelSlots::ownerOf(self::PLACE, $reason);
        $value = is_string($slot['type'] ?? null) ? $slot['type'] : '';
        if ($slot === null || $owner === null || ! RegisteredCoinLogType::validValue($value) || UserCoinLogType::tryFrom($value) !== null) {
            return null;
        }

        return CoinCreditReasons::listers($value, self::SLOT) === [$owner] && CoinCreditReasons::listers($value, CoinCreditReasons::SLOT) === []
            ? RegisteredCoinLogType::fromSlot($value, $slot)
            : null;
    }

    /** @return list<string> the reasons accepted now */
    public static function accepted(): array
    {
        return array_values(array_filter(array_keys(PanelSlots::all(self::PLACE)), fn (string $r): bool => self::typeOf($r) !== null));
    }

    /** the translated name a feature gave to a charge type, null when none did */
    public static function titleOf(string $type): ?string
    {
        foreach (PanelSlots::all(self::PLACE) as $reason => $data) {
            if (($data['type'] ?? null) === $type && is_string($data['title'] ?? null) && self::typeOf($reason) !== null) {
                return __($data['title']);
            }
        }

        return null;
    }

    /**
     * The rule of the manifest slot `slots.wallet_charge_types` (SettlementHooks): a list of objects `{"type": "<the feature's own ledger type>"}`.
     *
     * @param array<mixed> $items
     * @return list<array{code:string,path:string,message:string}>
     */
    public static function typeProblems(array $items): array
    {
        $v = [];
        foreach ($items as $i => $item) {
            $type = is_array($item) && array_keys($item) === ['type'] && is_string($item['type']) ? $item['type'] : null;
            if ($type === null || ! RegisteredCoinLogType::validValue($type) || UserCoinLogType::tryFrom($type) !== null) {
                $v[] = ['code' => 'wallet_charge_type', 'path' => "slots.wallet_charge_types.{$i}", 'message' => 'each wallet_charge_types item is {"type": "<the feature\'s own ledger type>"} (e.g. my_feature_price); a type of the wallet itself cannot be listed'];
            }
        }

        return $v;
    }
}
