<?php

namespace Modules\Wallet\Http\Resources;

use Modules\Wallet\Http\Resources\ProfitTypeResource;

use Illuminate\Http\Resources\Json\JsonResource;


class TransactionLogsResource extends JsonResource
{
     /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array
     */
    public function toArray($request)
    {

        $title = '';
        switch ($this->operation) {
            case 'add':
                // Profit rows store the achieved target id in related_id; targets
                // have no name column, so label them by their diamonds threshold
                // (same convention as ProfitTypeResource).
                if ($this->type === 'user') {
                    $title = __('add_user_profit', ['target' => $this->target?->diamonds ?? '']);
                } elseif ($this->type === 'agency_owner') {
                    $title = __('add_agency_profit', ['target' => $this->target?->diamonds ?? '']);
                } elseif ($this->type === 'bd') {
                    $title = __('add_bd_profit', ['admin' => $this->admin ? $this->admin->name : '']);
                } else {
                    $title = __('add', ['target' => $this->target?->diamonds ?? '']);
                }
                break;

            case 'transfer':
                // Transfer rows store the counterpart user id in related_id.
                if ($this->amount > 0) {
                    $title = __('transfer_from', ['target' => $this->relatedUser?->name ?? '']);
                } else {
                    $title = __('transfer_to', ['target' => $this->relatedUser?->name ?? '']);
                }
                break;

            case 'subtract':
                // NOT the admin relation. Nothing writes an admin id into wallet_logs.related_id: a debit row stores the
                // counterpart that was PAID (a user or a shipping agency).
                $counterpart = $this->resource->relatedFor();
                $title = $counterpart
                    ? __('transfer_to', ['target' => $counterpart->name])
                    // Rows older than related_type cannot say who was paid, and an
                    // unnamed withdrawal is better than a named stranger. Run
                    // `wallet-log:backfill-related-type` to recover them.
                    : __('withdraw', ['admin' => '']);
                break;
            case 'withdrawal_pending':
                $title = __('withdrawal pending');
                break;


            default:
                $title = '';
        }

        return [
            'title'         => $title,
            'id'            => $this->id,
            'user_id'       => $this->user_id,
            'amount'        => $this->amount,
            'operation'     => $this->operation,
            'type'          => $this->type,
            'before_amount' => $this->before_amount,
            'created_at'    => $this->created_at ? $this->created_at->format('Y-m-d H:i:s') : null,
      
       ];
    }
}
