<?php

namespace Modules\PaymentGateways\Support;

use Modules\PaymentGateways\Entities\PaymentWithdrawType;

/** The withdraw methods, as plain arrays, for the features that pay out (FeatureCalls withdraw_methods.list / withdraw_methods.find). */
final class WithdrawMethodsAnswer
{
    /** @return list<array<string,mixed>> */
    public static function all(): array
    {
        return PaymentWithdrawType::with('withdrawFields')->get()->map(fn (PaymentWithdrawType $t) => self::shape($t))->all();
    }

    /** @return array<string,mixed>|null */
    public static function find(int $id): ?array
    {
        $type = PaymentWithdrawType::with('withdrawFields')->find($id);

        return $type ? self::shape($type) : null;
    }

    /** @return array<string,mixed> */
    private static function shape(PaymentWithdrawType $t): array
    {
        return [
            'id' => (int) $t->id,
            'name' => $t->name,
            'name_en' => $t->name_en,
            'image' => $t->image,
            'min_value' => $t->min_value,
            'fields' => $t->withdrawFields->map(fn ($f) => [
                'id' => (int) $f->id,
                'name' => $f->name,
                'name_en' => $f->name_en,
                'type' => $f->type,
                'validate' => $f->validate,
            ])->values()->all(),
        ];
    }
}
