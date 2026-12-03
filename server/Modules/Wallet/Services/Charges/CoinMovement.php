<?php

namespace Modules\Wallet\Services\Charges;

use Modules\Wallet\Enum\UserTypeEnum;
use App\Helpers\Common;
use Modules\Wallet\Entities\Charge;
use Carbon\Carbon;

/**
 * One row of the unified coin-movement feed. Read-only projection —
 * never write this back.
 */
final class CoinMovement
{
    public function __construct(
        public readonly string $source,
        public readonly int $sourceId,
        public readonly string $type,
        public readonly string $fromLabel,
        public readonly string $toLabel,
        public readonly int $amount,
        public readonly Carbon $occurredAt,
    ) {
    }

    /**
     * Null for the entity-ledger's self-referential debit leg
     * (EntityWalletService::transferRegionToCountry's first ledger() call,
     * charger_type === user_type, e.g. REGION -> REGION): that row records
     * the sender's own post-transfer balance, it is not a movement between
     * two different parties, and showing it would duplicate the credit leg
     * that follows it in the same transaction.
     */
    public static function fromCharge(Charge $charge): ?self
    {
        $isEntityLedger = (int) $charge->amount_type === \Modules\Wallet\Entities\Charge::ENTITY_LEDGER;

        if ($isEntityLedger && $charge->charger_type === $charge->user_type) {
            return null;
        }

        $from = \Modules\Wallet\Services\Charges\ChargePartyPresenter::getChargerInfo($charge);
        $to = \Modules\Wallet\Services\Charges\ChargePartyPresenter::getReceiverInfo($charge);

        return new self(
            source: 'charge',
            sourceId: (int) $charge->id,
            type: self::chargeType($charge, $isEntityLedger),
            fromLabel: self::label($from, $charge->charger_type, $charge->charger_id),
            toLabel: self::label($to, $charge->user_type, $charge->user_id),
            amount: (int) abs($charge->amount),
            occurredAt: $charge->created_at instanceof Carbon ? $charge->created_at : Carbon::parse($charge->created_at),
        );
    }


    private static function label(array $info, ?string $type, $id): string
    {
        $name = $info['name'] ?? '';

        return $name !== '' ? $name : trim(($type ?? 'unknown') . ' #' . $id);
    }

    private static function chargeType(Charge $charge, bool $isEntityLedger): string
    {
        if ($isEntityLedger) {
            if ($charge->charger_type === 'dash') {
                return match ($charge->user_type) {
                    UserTypeEnum::REGION => 'admin_to_region',
                    UserTypeEnum::COUNTRY => 'admin_to_country',
                    'agency' => 'admin_to_agency',
                    default => 'admin_topup',
                };
            }

            if ($charge->charger_type === UserTypeEnum::REGION && $charge->user_type === UserTypeEnum::COUNTRY) {
                return 'region_to_country';
            }

            return 'entity_ledger_other';
        }

        return match (true) {
            $charge->charger_type === 'agency' && $charge->user_type === 'user' => 'agency_to_user',
            $charge->charger_type === 'agency' && $charge->user_type === 'agency' => 'agency_to_agency',
            $charge->charger_type === 'host_agency' => 'host_agency_to_agency',
            $charge->charger_type === 'user' && $charge->user_type === 'user' && (int) $charge->charger_id === (int) $charge->user_id => 'host_self_charge',
            $charge->charger_type === 'user' && $charge->user_type === 'user' => 'host_to_user',
            $charge->charger_type === 'user' && $charge->user_type === 'agency' => 'user_to_agency',
            $charge->charger_type === 'bd' => 'bd_to_agency',
            $charge->charger_type === 'dash' => 'admin_charge',
            default => 'charge_other',
        };
    }
}
