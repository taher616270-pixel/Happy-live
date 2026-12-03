<?php

namespace Modules\Mall\Services;

use Modules\Mall\Repositories\PackRepository;
use Modules\Mall\Repositories\WareRepository;
use App\Helpers\Common;
use Modules\Mall\Models\Pack;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Hands an unused pack over to another user (POST send_pack). */
class PackSender
{
    public function send(User $user, Request $request)
    {
        // Owner 2026-11-05: the receiver is picked by the number shown on his name, but what runs goes by his small id (users.id), which never
        // changes and never repeats; a number shown on a name is not accepted here.
        $toUserId = \App\Support\Ids::one($request->to_user_id);
        if ($toUserId === null) return Common::apiResponse(0, 'invalid receiver id', null, 422);
        $pack = app(PackRepository::class)->UnusedPack($request->pack_id, $user->id);
        if (!$pack) return Common::apiResponse(0, 'item not found or expired', null, 404);
        $ware = app(WareRepository::class)->findOrFail($pack->target_id);
        if (!$ware) return Common::apiResponse(0, 'product not found', null, 404);
        $to = User::query()->find($toUserId);
        if (!$to) return Common::apiResponse(0, 'user not found', null, 404);
        // Owner 2026-10-16: a pack is sent, but only while it is unopened (the clock has not started).
        // The sender's row is locked, as the wear locks it, and the pack is read again under that lock, so a wear or a second
        // send racing this one cannot move a pack that was just put on or just given away. Moving the row hands the item over:
        // it keeps its one holder (an unworn pack is not on anybody).
        // The level a product is locked to is the RECEIVER's to hold, as in a purchase and in mall/send: the item ends up on him.
        if ($refusal = WareLevelGate::refusal((int) $to->id, $ware)) return $refusal;

        $moved = DB::transaction(function () use ($user, $request, $to) {
            // both users' rows, lowest id first, so two sends in opposite directions take the locks in the same order
            DB::table('users')->whereIn('id', [(int) $user->id, (int) $to->id])->orderBy('id')->lockForUpdate()->pluck('id');
            $pack = Pack::query()->where('id', $request->pack_id)->where('user_id', $user->id)
                ->sendable()->lockForUpdate()->first();
            if (! $pack) return null;

            // a receiver who holds the product already keeps one row of it: a second row would be read by first() only
            $held = Pack::query()->where('user_id', $to->id)->where('target_id', $pack->target_id)->whereNull('vip_user_id')->lockForUpdate()->get();
            foreach ($held as $row) {
                if ($row->expire === null || (int) $row->expire === 0 || (int) $row->expire >= time()) return false;
            }
            // what he held of it has run out: that row goes, as a purchase replaces an expired one
            foreach ($held as $row) {
                $row->delete();
            }

            $pack->user_id   = $to->id;
            $pack->sender_id = $user->id;
            $pack->receive_type = 'send-ware';
            $pack->save();

            return $pack;
        });
        if ($moved === false) return Common::apiResponse(0, 'you have this item in your pack no need to buy it', null, 405);
        if (! $moved) return Common::apiResponse(0, 'item not found or expired', null, 404);
        app(\Modules\Mall\Services\PackNotifier::class)->mallSend($user, $to, $moved->type, $ware->show_img);
        return Common::apiResponse(1, 'sent successfully');
    }
}
