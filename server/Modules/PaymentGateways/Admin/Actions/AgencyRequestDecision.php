<?php

namespace Modules\PaymentGateways\Admin\Actions;

use App\Http\Middleware\AuthenticateWeb;
use Encore\Admin\Actions\Response;
use Encore\Admin\Facades\Admin;
use Modules\PaymentGateways\Exceptions\AgencyRequestRefused;

/**
 * What the two decision buttons of the charging agencies' requests share: who may press them, and the verdict called through the service under the lock of the
 * request. _handle_action_ is postable on its own and never passes the screen that drew the button, so the capability is judged here again.
 */
trait AgencyRequestDecision
{
    public static function mayDecide($user, string $permission): bool
    {
        return $user !== null
            && AuthenticateWeb::panelOwnsType('admin', $user->type ?? null)
            && ($user->can($permission) || $user->can('*'));
    }

    /** @param  \Closure(): mixed  $decide the service call; a refusal of it is shown to the admin, never thrown */
    protected function verdict(string $permission, \Closure $decide, string $doneKey): Response
    {
        if (! self::mayDecide(Admin::user(), $permission)) {
            return $this->response()->error(__('you dont have permission'))->refresh();
        }

        try {
            $decide();
        } catch (AgencyRequestRefused $e) {
            return $this->response()->error($e->getMessage())->refresh();
        }

        return $this->response()->success(__($doneKey))->refresh();
    }
}
