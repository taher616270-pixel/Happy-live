<?php

namespace Modules\PaymentGateways\Entities\Concerns;

/**
 * Owner decision 2026-09-18 (meow-live-backend#100):
 * agencies.agency_manger_id belongs to the agency's OWNER and to nobody else.
 *
 * That column used to be a free-form users.id: whoever it named was handed the
 * agency's money by AuthorizesAgencyAccess::managesAgency() - salaries, the USD
 * wallet, per-member gift totals, the ranking scores. #136 (b68ab8bf) closed
 * the request side: no admin form declares the field, so no POST can set it.
 * This closes the model side, which was still open to a seeder, a console
 * command, the Admin "reassign to the system default manager"
 * delete hooks, or the next form somebody adds.
 *
 * The column stays because panel screens read it as "the agencies of this admin
 * account" (AdminUsersController::agencies():229, AdminUsersService:25 and :53,
 * Admin::agencies()), but it is no longer a value anyone chooses: every save of
 * either model bound to the agencies table - Agency and ShippingAgency - writes
 * it from app_owner_id, which is where ownership actually lives (AgencyObserver,
 * Agency::owner(), the panel transfer path in Admin\AgencyController). A vacant
 * owner seat is NULL, never 0 (2026-09-01 directive), so no user id can ever
 * match an empty seat.
 *
 * The database refuses the rest: chk_agencies_manager_is_owner, added by
 * 2026_09_18_030000_agency_manager_id_mirrors_the_agency_owner.
 */
trait AgencyManagerMirrorsOwner
{
    public static function bootAgencyManagerMirrorsOwner(): void
    {
        static::saving(function ($model) {
            // A partially selected row (select('id', ...)) has no app_owner_id
            // attribute to mirror; writing NULL from an absent attribute would
            // erase the mirror on an agency whose owner never moved. Such a save
            // cannot change either column, so the row stays consistent and the
            // CHECK constraint stays satisfied.
            if ($model->exists && ! array_key_exists('app_owner_id', $model->getAttributes())) {
                return;
            }

            $owner = (int) ($model->app_owner_id ?? 0);

            $model->agency_manger_id = $owner > 0 ? $owner : null;
        });
    }
}
