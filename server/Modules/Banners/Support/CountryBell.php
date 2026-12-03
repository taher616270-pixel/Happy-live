<?php

declare(strict_types=1);

namespace Modules\Banners\Support;

use App\Support\FeatureCalls;
use Modules\Banners\Events\BannerRequestApproved;
use Modules\Banners\Events\BannerRequestRejected;

/**
 * The bell of the account that filed a banner request: when a request is approved or rejected the banners feature rings it through the feature call
 * `country.notify`, owned by the feature that draws that bell (the positions feature). The call takes ONE array, with these keys:
 *
 *   account  int     the account to ring (the one that filed the request)
 *   type     string  `banner_request_approved` | `banner_request_rejected`
 *   title    string  a translation key of this feature (JSON strings), translated when the bell is read
 *   message  string  the same, with the params :name (who decided) :id (their id) :coins (what the request paid)
 *   link     string  the path, in the portal of the account, of the screen that lists the banner: `/home-carousel?itemNotification=<banner id>`
 *   data     array   requested_by, requested_by_id, item_id (the banner), coins_deducted, hours
 *
 * Nobody owns the call (the positions feature is not installed): nothing rings and the decision is untouched. A call that throws never undoes the decision
 * (BannerRequestDecisions logs it). The rejection gives no coin back, and nothing here moves one.
 */
final class CountryBell
{
    public const CALL = 'country.notify';

    public static function tell(BannerRequestApproved|BannerRequestRejected $event): void
    {
        $approved = $event instanceof BannerRequestApproved;

        FeatureCalls::call(self::CALL, null, [
            'account' => $event->requesterId,
            'type' => $approved ? 'banner_request_approved' : 'banner_request_rejected',
            'title' => $approved ? 'Banner request approved' : 'Banner request rejected',
            'message' => $approved ? 'Admin :name (ID: :id) approved the banner request and :coins coins were deducted.' : 'Admin :name (ID: :id) rejected the banner request.',
            'link' => '/home-carousel?itemNotification=' . $event->bannerId,
            'data' => [
                'requested_by' => $event->decidedByName,
                'requested_by_id' => $event->decidedById,
                'item_id' => $event->bannerId,
                'coins_deducted' => $event->coinsPaid,
                'hours' => $event->hours,
            ],
        ]);
    }
}
