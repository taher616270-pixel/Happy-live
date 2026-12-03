@php $admin = \Encore\Admin\Facades\Admin::user(); @endphp
<x-panel.card :title="__('Payment Gateways')" icon="fa fa-credit-card">
    <x-slot:actions>
        @if ($admin->can('*') || $admin->can('create-Payment-methods-for-shipping-agencies'))
            <x-panel.button variant="primary" size="sm" icon="fa fa-plus" :href="route('admin.create-payment-gateway')">{{ __('Add') }}</x-panel.button>
        @endif
    </x-slot:actions>
    <div class="pnl-statgrid pnl-statgrid--md">
        @foreach ($payment_gateways as $gateway)
            <x-panel.card :title="$gateway->title" variant="muted">
                <x-slot:actions><x-panel.badge tone="neutral"><bdi dir="ltr">#{{ $gateway->id }}</bdi></x-panel.badge></x-slot:actions>
                {!! \App\Admin\Support\GridImage::product(getImagePath($gateway->photo), $gateway->id, \App\Admin\Support\GridImage::KIND_IMAGE, \App\Admin\Support\GridImage::SIZE_LG) !!}
                <x-slot:foot>
                    @if ($admin->can('*') || $admin->can('edit-Payment-methods-for-shipping-agencies'))
                        <x-panel.button size="sm" icon="fa fa-pencil" :href="route('admin.edit-payment-gateway', $gateway->id)">{{ __('Edit') }}</x-panel.button>
                    @endif
                    @if ($admin->can('*') || $admin->can('delete-Payment-methods-for-shipping-agencies'))
                        <form method="POST" action="{{ route('admin.delete-payment-gateway', $gateway->id) }}" data-confirm="{{ __('Are you sure?') }}" data-confirm-tone="danger">
                            @csrf
                            <x-panel.button type="submit" variant="danger" size="sm" icon="fa fa-trash">{{ __('Delete') }}</x-panel.button>
                        </form>
                    @endif
                </x-slot:foot>
            </x-panel.card>
        @endforeach
    </div>
</x-panel.card>
