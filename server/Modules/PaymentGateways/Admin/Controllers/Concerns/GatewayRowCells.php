<?php

namespace Modules\PaymentGateways\Admin\Controllers\Concerns;

use App\Admin\Grid\KitCell;
use Encore\Admin\Facades\Admin;
use Illuminate\Support\Facades\Blade;
use Modules\PaymentGateways\Admin\Support\GridCells;
use Modules\PaymentGateways\Entities\PaymentCoin;
use Modules\PaymentGateways\Support\GatewayActivation;

/** The two cells of the recharge-gateways grid, drawn with the kit: what a closed gateway still lacks, and the row's actions. */
final class GatewayRowCells
{
    /** A complete gateway says so; a closed one that lacks something lists the steps still to do, in order, each with its own link, and carries the "complete the data" button (the first step). */
    public static function readiness(PaymentCoin $row): string
    {
        $steps = GatewayActivation::steps($row);

        if ($steps === []) {
            return KitCell::badge(__('paymentgateways::admin.ready'), 'success');
        }

        return Blade::render(
            '<div><x-panel.alert tone="warning"><strong>{{ $prefix }}</strong><ol>@foreach ($steps as $step)<li><a href="{{ $step["url"] }}">{{ $step["label"] }}</a></li>@endforeach</ol></x-panel.alert><x-panel.button variant="primary" size="sm" :href="$url">{{ $label }}</x-panel.button></div>',
            [
                'prefix' => __('paymentgateways::admin.missing_prefix'),
                'steps' => $steps,
                'url' => $steps[0]['url'],
                'label' => __('paymentgateways::admin.complete_data'),
            ]
        );
    }

    /** The open/closed switch of a row (the kit toggle: it sends status=1|0 to the row's own resource and says the reply as a toast; a refusal puts it back). */
    public static function state(PaymentCoin $row, string $permission): string
    {
        $user = Admin::user();
        $may = $user->can('*') || $user->can('edit-' . $permission) || $user->can('update-' . $permission);

        return \App\Admin\Grid\KitCell::toggle((int) $row->status === 1, GatewayActivation::rowUrl($row), __('paymentgateways::admin.gateway_switch'), 'status', 'PUT', ! $may);
    }

    /** One actions cell: the gateway's edit form (keys, settings, switch) and, for the users' gateways, its coin packages. */
    public static function actions(PaymentCoin $row, string $permission, bool $sellsPackages): string
    {
        $user = Admin::user();
        $links = [];

        if ($user->can('*') || $user->can('edit-' . $permission) || $user->can('update-' . $permission)) {
            $links[] = GridCells::button(GatewayActivation::editUrl($row), __('paymentgateways::admin.edit_gateway'));
        }
        if ($sellsPackages && ($user->can('*') || $user->can('browse-coins'))) {
            $links[] = GridCells::button(GatewayActivation::packagesUrl($row), __('paymentgateways::admin.coin_packages'), null, 'primary');
        }

        return '<div class="pnl-row-c pnl-row-c--tight">' . implode(' ', $links) . '</div>';
    }
}
