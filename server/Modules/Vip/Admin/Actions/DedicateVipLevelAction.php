<?php

namespace Modules\Vip\Admin\Actions;

use App\Admin\Actions\Concerns\AnnouncesAfterCommit;
use App\Helpers\Common;
use App\Models\User;
use Encore\Admin\Actions\RowAction;
use Encore\Admin\Facades\Admin;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Vip\Entities\UserVip;
use Modules\Vip\Helpers\VipCommon;

/**
 * The VIP-level branch of the bag's dedicate action, moved here unchanged so the bag names no VIP class: the bag's DedicateAction
 * asks `vip.dedicate_level` and this answers for a VIP level model (the same response objects the bag action returns).
 */
class DedicateVipLevelAction extends RowAction
{
    use AnnouncesAfterCommit;

    public function handle(Model $model, Request $request, User $user)
    {
            $vip = $model;
            // #425/#424: typed days (1 or more) or the VIP level's own duration; a VIP
            // never has none.
            try {
                $vipDays = \App\Support\DayCount::adminDays($request->days, (\App\Support\DayCount::isValidDays($vip->expire) ? (int) $vip->expire : null));
            } catch (\App\Exceptions\InvalidDurationException $e) {
                return $this->response()->error(__(\App\Support\DayCount::isBlank($request->days) ? 'vip::dashboard.vipHasNoDuration' : 'vip::dashboard.adminDaysInvalid'))->refresh();
            }
            // admin only put to user vip greater than 30 days
            if (!Admin::user()->can('*') && $vipDays > 30){
                return $this->response()->error(__('vip::dashboard.addAchivement'))->refresh();
            }
            $levelBefore = DB::transactionLevel();
            DB::beginTransaction();


            $is_used = 0;

            try {
                $uniqueAttributes = [
                    'sender_id' => 0,
                    'user_id'   => $user->id,
                    'vip_id'    => $vip->id,
                    'level'     => $vip->level,
                ];
                $userVip = UserVip::query()->where($uniqueAttributes)->first();
                if (!$userVip) {

                    // sendNotification: 0 — CustomNotification::vips() below is
                    // the one message for this grant. Leaving it at the default
                    // made createUserVip() register a second push of its own,
                    // and that one renders in the ADMIN's locale, not the
                    // recipient's, so the user could be told in a language they
                    // do not read. Same fix as VipDedicateAction (3e0dd13).
                    if (! VipCommon::createUserVip($vip ,$user ,$vipDays , auth()->id() ,'',1,0,0,'dash-dedicate', sendNotification: 0)) {
                        throw new \RuntimeException('vip not granted');
                    }

                } else {
                    $userVip->qty++;
                    if($userVip->expire > now()->timestamp){
                        $userVip->expire = min($userVip->expire + ($vipDays * 86400), \App\Support\DayCount::horizon());
                        $userVip->is_used += $is_used;
                    }else{
                        $userVip->expire = min(now()->timestamp + ($vipDays * 86400), \App\Support\DayCount::horizon());
                        $userVip->is_used += $is_used;

                    }
                    $userVip->save();
                }
                // VipCommon::handelVip($vip, $user, expire: $request->days ?? 1, userVip: $userVip);
            } catch (\Exception $exception) {
                // echo() removed: it wrote the exception message into the JSON
                // body laravel-admin was about to return, so the operator was
                // shown internals ahead of the toast.
                DB::rollBack();
                return $this->response()->error(__('vip::dashboard.error'))->refresh();
            }

            try {
                DB::commit();
            } catch (\Throwable $exception) {
                // commit() is on its own because a throw out of it has two very
                // different meanings. Connection::commit() writes the
                // transaction FIRST and only then runs the DB::afterCommit()
                // callbacks -- one of which is the Firebase push
                // VipCommon::createUserVip() registers (VipCommon.php:52). Back
                // at the level we started from means the write went through and
                // only its push failed; still above it means the commit itself
                // failed and there is no VIP.
                if (DB::transactionLevel() > $levelBefore) {
                    DB::rollBack();
                    return $this->response()->error(__('vip::dashboard.error'))->refresh();
                }

                $this->logTheCommitPushFailure($user->id, $vip->id, $exception);
            }

            $userId = $user->id;
            $days = $request->days;
            $img = $vip->img;

            $this->announceAfterCommit('vip grant', ['user_id' => $userId, 'vip_id' => $vip->id], function () use ($userId, $days, $img) {
                $user = User::find($userId);

                if ($user) {
                    \App\Support\FeatureCalls::call('vip.announce_grant', null, $user, $days, $img);
                }
            });

            return $this->response()->success(__('vip::dashboard.successful'));
    }

    /** the write went through and only its push failed: the exception goes to the log, whoever dedicated the level reads the success */
    private function logTheCommitPushFailure(int $userId, int $vipId, \Throwable $exception): void
    {
        Log::error('vip grant: the commit-time push failed', ['user_id' => $userId, 'vip_id' => $vipId, 'exception' => $exception]);
    }
}
