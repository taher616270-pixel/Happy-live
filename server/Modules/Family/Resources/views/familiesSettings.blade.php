@php
    // Unset renders EMPTY, never 0, and the field cannot be saved empty: a saved 0 closes the feature without the
    // admin asking for it.
    $familyPrice = $config['family_price'] ?? null;
    $familyPriceIsSet = is_numeric($familyPrice) && (float) $familyPrice > 0;
@endphp
<div class="pnl-settings">
    @unless ($familyPriceIsSet)
        {{-- with no price saved the feature is closed for everyone, so the page that owns the price says it --}}
        <x-panel.alert tone="danger" id="family-price-not-set">
            <strong>{{ __('The family price is not set.') }}</strong>
            {{ __('Creating a family is closed for every user until a price is saved here. It is not free - the app answers "Not available now".') }}
        </x-panel.alert>
    @endunless
    <form action="{{ route('admin.update-configs') }}" method="POST" class="pnl-form">
        @csrf
        <x-panel.form-section :title="__('family settings')" icon="fa fa-users" columns="1">
            <x-panel.field :label="__('price family')" for="family_price" :hint="__('The price for creating a family.')" required>
                <input type="number" id="family_price" name="family_price" class="pnl-input" value="{{ $familyPriceIsSet ? $familyPrice : '' }}" min="1" step="1" required>
            </x-panel.field>
        </x-panel.form-section>
        <x-panel.save-bar attached />
    </form>
</div>
