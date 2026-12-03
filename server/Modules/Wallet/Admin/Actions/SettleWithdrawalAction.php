<?php

namespace Modules\Wallet\Admin\Actions;

use Encore\Admin\Actions\RowAction;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Modules\Wallet\Http\Controllers\Web\UserWithdrawalController;

/**
 * Settles a pending withdrawal request from its row: approve cuts what was reserved, reject releases it. The money logic is the
 * controller's approve()/reject() (the same two routes as before, with the same permission check inside); this only asks, then calls it.
 */
abstract class SettleWithdrawalAction extends RowAction
{
    abstract protected function approved(): bool;

    abstract protected function question(): string;

    public function handle(Model $model)
    {
        $controller = app(UserWithdrawalController::class);
        $result = $this->approved() ? $controller->doApprove($model->getKey()) : $controller->doReject($model->getKey());
        $payload = $result instanceof JsonResponse ? $result->getData(true) : [];

        if (! ($payload['success'] ?? false)) {
            return $this->response()->error($payload['message'] ?? __('An error occurred during the operation'));
        }

        return $this->response()->success($payload['message'] ?? __('Action completed successfully!'))->refresh();
    }

    public function dialog()
    {
        $this->confirm($this->question());
    }
}
