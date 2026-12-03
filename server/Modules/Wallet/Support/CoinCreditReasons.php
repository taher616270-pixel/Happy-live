<?php

declare(strict_types=1);

namespace Modules\Wallet\Support;

use App\Admin\Support\PanelSlots;
use App\Features\FirstPartyCatalogue;
use App\Support\FeatureSwitch;
use Modules\Wallet\Enum\CoinLogType;
use Modules\Wallet\Enum\UserCoinLogType;

/**
 * The reasons a feature may credit coins under (`wallet.credit_coins`). The wallet names none of them: a feature registers its own at boot,
 *
 *   PanelSlots::register('wallet.credit_reason', '<reason>', '<feature slug>', ['type' => '<ledger type value>', 'title' => '<translation key>']);
 *
 *  - the key is the reason the feature passes to the call (any spelling it likes: 'charge-event');
 *  - type is the value of the ledger type the line is written under: a case of UserCoinLogType (e.g. 'charge_event': it fixes the line's type and sub type; the optional 'item_name' of the slot sets the item name, else the type's own) or a type of the feature's own (any other value like 'my_feature_prize', with optional 'sub_type' and 'item_name', default the value);
 *  - title is the translation key of the name the user's coin log shows for that type (optional: the type's own title is used without it).
 *
 * A feature that is off registers nothing, so its reason is refused. A recharge type, an operator adjustment, a transfer and a merged
 * (queue-backed) type are never reachable through a registered reason.
 *
 * A ledger type has an owner: the feature whose signed feature.json lists it, `"slots": {"wallet_credit_types": [{"type": "weekly_cp"}]}`. A reason is accepted only
 * when registered by the one feature that lists its type, so a feature that registers a type it does not list (or one that two features list)
 * gets nothing, whoever boots first; a spend type and an operator type are never creditable, listed or not.
 */
final class CoinCreditReasons
{
    public const PLACE = 'wallet.credit_reason';

    /** the manifest slot a feature lists its credit types in */
    public const SLOT = 'wallet_credit_types';

    /** TEMPORARY: the two reasons whose features have not listed their type yet (type => owner slug); each owner lists its type in its feature.json and the line goes */
    public const UNLISTED = ['gift-ranking' => 'ranking_rewards', 'level_interval' => 'levels'];

    /** @return CoinLogType|null the ledger type of a registered reason: a wallet type (creditable) or a type of the feature's own; null = not accepted */
    public static function typeOf(mixed $reason): ?CoinLogType
    {
        if (! is_string($reason) || $reason === '') {
            return null;
        }
        $slot = PanelSlots::get(self::PLACE, $reason);
        $owner = PanelSlots::ownerOf(self::PLACE, $reason);
        if ($slot === null || $owner === null) {
            return null;
        }
        $value = is_string($slot['type'] ?? null) ? $slot['type'] : '';
        $case = UserCoinLogType::tryFrom($value);
        if ($case !== null) {
            return self::creditable($case) && self::ownersOf($value) === [$owner] && self::listers($value, CoinChargeReasons::SLOT) === [] ? $case : null;
        }

        // a type that is no case of the wallet's enum is the feature's own: its feature.json lists it (as a credit type, and only that)
        return RegisteredCoinLogType::validValue($value) && self::ownersOf($value) === [$owner] && self::listers($value, CoinChargeReasons::SLOT) === []
            ? RegisteredCoinLogType::fromSlot($value, $slot)
            : null;
    }

    /** the item name the feature fixed in the slot of its reason (a case of the wallet's enum has its own default; the slot overrides it, e.g. CP's level reward is 'cps'), null = none */
    public static function itemNameOf(mixed $reason): ?string
    {
        if (! is_string($reason) || $reason === '') {
            return null;
        }
        $item = PanelSlots::get(self::PLACE, $reason)['item_name'] ?? null;

        return is_string($item) && $item !== '' ? mb_strcut($item, 0, 100, 'UTF-8') : null;
    }

    /** @return list<string> the reasons accepted now */
    public static function accepted(): array
    {
        return array_values(array_filter(array_keys(PanelSlots::all(self::PLACE)), fn (string $r): bool => self::typeOf($r) !== null));
    }

    /** the translated name a feature gave to a ledger type, null when none did */
    public static function titleOf(string $type): ?string
    {
        foreach (PanelSlots::all(self::PLACE) as $reason => $data) {
            if (($data['type'] ?? null) === $type && is_string($data['title'] ?? null) && self::typeOf($reason) !== null) {
                return __($data['title']);
            }
        }

        return null;
    }

    /** @return list<string> the features that list this ledger type, or the temporary owner while nobody lists it */
    public static function ownersOf(UserCoinLogType|string $type): array
    {
        $value = $type instanceof UserCoinLogType ? $type->value : $type;
        $owners = self::listers($value, self::SLOT);
        if ($owners === [] && isset(self::UNLISTED[$value])) {
            return [self::UNLISTED[$value]];
        }

        return $owners;
    }

    /** @return list<string> the signed features whose feature.json lists this type in the manifest slot `$slot` */
    public static function listers(string $value, string $slot): array
    {
        $owners = [];
        $signed = FirstPartyCatalogue::default();
        foreach (FeatureSwitch::manifests() as $slug => $manifest) {
            // only a signed (first-party) manifest owns a type: a module nobody signed neither takes one nor makes a type ambiguous
            if ($signed->has((string) $slug) && in_array($value, self::typesOf($manifest, $slot), true)) {
                $owners[] = (string) $slug;
            }
        }

        return $owners;
    }

    /** @return list<string> the ledger type values a manifest lists in slots.wallet_credit_types (objects: {"type": "<value>"}) */
    public static function typesOf(array $manifest, string $slot = self::SLOT): array
    {
        $out = [];
        foreach ((array) ($manifest['slots'][$slot] ?? []) as $item) {
            if (is_array($item) && is_string($item['type'] ?? null)) {
                $out[] = $item['type'];
            }
        }

        return $out;
    }

    /**
     * The rule of the manifest slot `slots.wallet_credit_types` (SettlementHooks): a list of objects `{"type": "<ledger type value>"}`.
     *
     * @param array<mixed> $items
     * @return list<array{code:string,path:string,message:string}>
     */
    public static function typeProblems(array $items): array
    {
        $v = [];
        foreach ($items as $i => $item) {
            $type = is_array($item) && array_keys($item) === ['type'] && is_string($item['type']) ? $item['type'] : null;
            $case = $type === null ? null : UserCoinLogType::tryFrom($type);
            // a wallet type must be one a feature may credit; any other value is a type of the feature's own
            $ok = $type !== null && ($case !== null ? self::creditable($case) : RegisteredCoinLogType::validValue($type));
            if (! $ok) {
                $v[] = ['code' => 'wallet_credit_type', 'path' => "slots.wallet_credit_types.{$i}", 'message' => 'each wallet_credit_types item is {"type": "<ledger type value a feature may credit>"} (e.g. weekly_cp); a spend, recharge or operator type cannot be listed'];
            }
        }

        return $v;
    }

    public static function creditable(UserCoinLogType $type): bool
    {
        return $type->rechargeSource() === null
            && $type->meta()['queue_job'] === null
            && ! in_array($type, [UserCoinLogType::ADMIN_ADJUSTMENT, UserCoinLogType::TRANSFER_OUT, UserCoinLogType::TEST_PURCHASE, UserCoinLogType::PRIVATE_COMMENT, UserCoinLogType::ADMIN_REWARD, UserCoinLogType::RETURN_CHAGE, UserCoinLogType::FAMILY, UserCoinLogType::BACKGROUND_IMAGES, UserCoinLogType::SPECIAL_MESSAGE], true)
            && ! in_array($type->value, \Modules\Wallet\Services\Ledger\ChargeCoinsCall::REASONS, true);
    }
}
