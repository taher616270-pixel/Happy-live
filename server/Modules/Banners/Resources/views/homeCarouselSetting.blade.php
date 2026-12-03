@php
    $mode = \Modules\Banners\Support\CountryBannerMode::mode();
@endphp
<div class="pnl-settings">
    <form action="{{ route('admin.app.settings.update') }}" method="POST" enctype="multipart/form-data" class="pnl-form">
        @csrf
        @if ($errors->any())
            <x-panel.error-summary :items="collect($errors->all())->map(fn ($message) => ['message' => $message, 'target' => ''])->all()" />
        @endif
        <x-panel.form-section :title="__('banner Settings')" icon="fa fa-sliders">
            @php $places = \Modules\Banners\Support\Placements::labels(); @endphp
            <x-panel.alert>{{ $places === [] ? __('Banner places none') : __('Banner places hint', ['places' => implode(__('Banner places separator'), $places)]) }}</x-panel.alert>
            @if ($countries)
                <x-panel.field :label="__('Country manager banners')" for="banner_country_approval" :hint="__('Country manager banners hint')">
                    <div class="pnl-selectwrap">
                        <select name="banner_country_approval" id="banner_country_approval" class="pnl-select">
                            <option value="auto" @selected($mode === 'auto')>{{ __('Automatic') }}</option>
                            <option value="approve" @selected($mode === 'approve')>{{ __('Needs approval') }}</option>
                        </select>
                    </div>
                </x-panel.field>
            @else
                <x-panel.alert>{{ __('Banner settings nothing to set') }}</x-panel.alert>
            @endif
        </x-panel.form-section>
        <x-panel.save-bar attached />
    </form>
</div>
