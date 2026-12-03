<?php

namespace Modules\PaymentGateways\Support;

use App\Models\User;
use App\Support\UserPayload;
use Modules\PaymentGateways\Entities\ShippingAgency;

/** The charge switch of the panel's user answer: the base resource read it off the user; same value, no key without the payment gateways. */
final class UserResourceParts
{
    public static function register(): void
    {
        UserPayload::extend('show_user', 'payment_gateways', fn (User $user): array => ['charge_status' => $user->charge_status]);

        // the door of the charge agency in the app: the key exists only for the owner of one (a server with the agencies feature also sends
        // `user_types`; this one is the gateways' own and does not depend on it)
        UserPayload::extend('my_data', 'payment_gateways', function (User $user): array {
            if (! ChargingAgents::available()) {
                return [];
            }
            $agency = ShippingAgency::query()->where('app_owner_id', $user->id)->first(['id', 'name', 'img', 'is_frozen', 'status']);

            return $agency === null ? [] : ['charge_agency' => [
                'id' => (int) $agency->id,
                'name' => (string) ($agency->name ?? ''),
                'image' => (string) ($agency->img ?? ''),
                'is_frozen' => (bool) $agency->is_frozen,
            ]];
        });
    }
}
