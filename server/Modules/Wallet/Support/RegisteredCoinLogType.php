<?php

declare(strict_types=1);

namespace Modules\Wallet\Support;

use Modules\Wallet\Enum\CoinLogType;

/**
 * A ledger type a feature brings with its reason (`PanelSlots::register('wallet.credit_reason' | 'wallet.charge_reason', <reason>, <slug>, [...])`),
 * not a case of UserCoinLogType: the wallet names no feature, so a feature's own types (a prize, a price) are its own.
 * It is never a recharge and never a merged (queued) type.
 */
final class RegisteredCoinLogType implements CoinLogType
{
    public function __construct(
        private readonly string $value,
        private readonly string $subType,
        private readonly string $itemName,
        private readonly ?string $titleKey,
    ) {
    }

    public function typeValue(): string
    {
        return $this->value;
    }

    public function meta(): array
    {
        return ['sub_type' => $this->subType, 'item_name' => $this->itemName, 'queue_job' => null];
    }

    public function rechargeSource(): ?string
    {
        return null;
    }

    public function title(): string
    {
        return $this->titleKey === null ? __('wallet::wallet.general_title') : __($this->titleKey);
    }

    /** the shape of a type value: lowercase letters, digits, `_` and `-` (the column is a string of 255) */
    public static function validValue(mixed $value): bool
    {
        return is_string($value) && strlen($value) <= 64 && preg_match('/^[a-z][a-z0-9_-]*$/D', $value) === 1;
    }

    /** @param array<string,mixed> $slot the data a feature registered with its reason */
    public static function fromSlot(string $value, array $slot): self
    {
        $sub = is_string($slot['sub_type'] ?? null) && $slot['sub_type'] !== '' ? mb_strcut($slot['sub_type'], 0, 100, 'UTF-8') : $value;
        $item = is_string($slot['item_name'] ?? null) && $slot['item_name'] !== '' ? mb_strcut($slot['item_name'], 0, 100, 'UTF-8') : $value;
        $title = is_string($slot['title'] ?? null) && $slot['title'] !== '' ? $slot['title'] : null;

        return new self($value, $sub, $item, $title);
    }
}
