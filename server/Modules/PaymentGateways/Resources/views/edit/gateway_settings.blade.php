{{-- The settings of one gateway, on the edit page of its row in the recharge centre (kit): the switch, the fields the gateway's add-on draws
     through the 'payment_gateways.edit_form' slot (its secret keys, its mode, its rate, its links) and one save. It posts to the settings route
     (admin.app.settings.update), so every guard of that route holds: a blank secret box keeps the stored key, a gateway is opened only when its
     keys, its settings and one open coin package are complete. The page names no gateway: the add-on's own view draws its fields. --}}
@php
    $type = (string) $row->type;
    $field = 'is_' . $type . '_active';
    $refused = $errors->first($field);
    $packagesMissing = $missing['packages'];
@endphp
<form action="{{ route('admin.app.settings.update') }}" method="POST" id="gatewayEditForm" autocomplete="off">
    @csrf
    <input type="hidden" name="payment_getaway_id" value="{{ $row->id }}">
    <x-panel.card :title="__('paymentgateways::admin.gateway_settings')" :subtitle="__('paymentgateways::admin.' . $row->title)">
        <div class="pnl-row-c">
            <x-panel.product-image :url="$row->photo ? getImagePath($row->photo) : asset('images/dollar.jpg')" kind="image" size="md" />
        </div>
        <input type="hidden" name="{{ $field }}" value="0">
        <x-panel.switch-item :id="$type . 'Radio'" :label="__('paymentgateways::admin.gateway_switch')" :name="$field" :checked="(int) $row->status === 1" />

        @if ($refused !== '')
            <x-panel.alert tone="danger">
                {{ $refused }}
                @if ($packagesMissing)
                    <x-panel.button href="{{ \Modules\PaymentGateways\Support\GatewayActivation::addPackageUrl($row) }}" variant="primary" size="sm" icon="fas fa-plus">{{ __('paymentgateways::admin.add_package') }}</x-panel.button>
                @endif
            </x-panel.alert>
        @elseif ((int) $row->status !== 1 && ($missing['secrets'] !== [] || $missing['settings'] !== [] || $packagesMissing))
            <x-panel.alert tone="warning">
                {{ __('paymentgateways::admin.closed_missing') }}
                <ul>
                    @if ($missing['secrets'] !== [])<li>{{ __('paymentgateways::admin.missing_secrets') }}</li>@endif
                    @if ($missing['settings'] !== [])<li>{{ __('paymentgateways::admin.missing_settings') }}</li>@endif
                    @if ($packagesMissing)<li>{{ __('paymentgateways::admin.missing_packages') }}</li>@endif
                </ul>
                @if ($packagesMissing)
                    <x-panel.button href="{{ \Modules\PaymentGateways\Support\GatewayActivation::addPackageUrl($row) }}" variant="primary" size="sm" icon="fas fa-plus">{{ __('paymentgateways::admin.add_package') }}</x-panel.button>
                @endif
            </x-panel.alert>
        @endif

        <div class="pnl-fgrid">
            @if ($formView !== null)
                @include($formView, ['settings' => $settings, 'row' => $row])
            @endif
            <x-panel.alert tone="info" class="span-2">{{ __('paymentgateways::admin.gateway_switch_hint') }}</x-panel.alert>
        </div>

    </x-panel.card>
    <x-panel.save-bar attached :more="false" />
</form>
