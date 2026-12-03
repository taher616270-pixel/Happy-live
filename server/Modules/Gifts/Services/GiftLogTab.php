<?php

namespace Modules\Gifts\Services;

use Modules\Gifts\Support\GiftLogColumns;
use App\Models\User;
use Modules\Gifts\Support\ProfileGiftTab;
use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * The gifts tab of the admin user profile (GX1 #1228): what the base UserController's `gift-log` case used to build, moved here
 * word for word. Every query goes through ProfileGiftTab::query(), so the tab only ever shows the profile subject's own gifts
 * on the side the request names; `agency_id` can only narrow them.
 */
final class GiftLogTab
{
    public static function render(User $user, Request $request): string
    {
        $id = $user->id;
        $giftType = ProfileGiftTab::side();
        $start = $request->input('start_at');
        $end = $request->input('end_at');
        // Only default agency_id on initial load (no date filter)
        // When user submits filter form, only filter by agency if explicitly selected
        if ($start || $end) {
            $agencyId = ProfileGiftTab::agencyId();
        } else {
            $agency_id = $giftType === 'receiver' ? $user->agency_id : null;
            $agencyId = $request->query->has('agency_id') ? ProfileGiftTab::agencyId() : $agency_id;
        }

        // Convert empty string or "0" to null
        if ($agencyId === '' || $agencyId === '0' || $agencyId === 0) {
            $agencyId = null;
        }

        // Convert dates to UTC for database query (support single date too)
        $startUtc = $start ? Carbon::parse($start)->startOfDay()->utc() : null;
        $endUtc = $end ? Carbon::parse($end)->endOfDay()->utc() : null;

        $giftBaseQuery = ProfileGiftTab::query($id, $giftType)
            ->when($startUtc && $endUtc, fn ($q) => $q->whereBetween('created_at', [$startUtc, $endUtc]))
            ->when($agencyId, fn ($q) => $q->where('agency_id', $agencyId));

        $giftSLogs = (clone $giftBaseQuery)
            ->with([
                'receiver:id,name,uid',
                'sender:id,name,uid',
                'gift:id,name,price,e_name,img,type,gift_category_id',
                'gift.category:id,title',
                ...GiftLogColumns::relations(),
                'agency:id,name',
            ])
            ->orderByDesc('id')
            ->paginate(10, ['*'], 'gift_page');

        // For receiver: just sum giftPrice
        // For sender: calculate SUM(total * giftNum)
        if ($giftType === 'receiver') {
            $totalGiftCoins = (clone $giftBaseQuery)->sum('giftPrice') ?? 0;
        } else {
            $totalGiftCoins = (clone $giftBaseQuery)
                ->selectRaw('SUM(CAST(total AS DECIMAL(20,2)) * CAST(giftNum AS DECIMAL(20,2))) as total')
                ->value('total') ?? 0;
        }

        $diamonds = (clone $giftBaseQuery)->sum('giftPrice');

        return view('gifts::profile_gift_log_tab', compact('user', 'giftType', 'giftSLogs', 'diamonds', 'totalGiftCoins'))->render();
    }
}
