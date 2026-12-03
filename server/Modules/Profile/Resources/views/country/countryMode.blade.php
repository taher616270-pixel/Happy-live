{{-- How a user gets a country (kit): the body of the Country tab of Account Settings, one form card closed by its save bar. --}}
@php($mode = \Modules\Profile\PersonalData\Services\CountryMode::current())
@php($optional = \Modules\Profile\PersonalData\Services\CountryMode::optional())
<form action="{{ admin_url('profile/country-settings') }}" method="POST">
    @csrf
    <x-panel.form-section :title="__('Country settings')" icon="fa fa-globe">
        <x-panel.field :label="__('How the country is set')" for="country_mode" :hint="__('Country mode hint')" :error="$errors->first('country_mode')">
            <select id="country_mode" name="country_mode" class="pnl-input">
                <option value="user" @selected($mode === 'user')>{{ __('The user picks the country') }}</option>
                <option value="auto" @selected($mode === 'auto')>{{ __('Taken from the IP, not editable') }}</option>
            </select>
        </x-panel.field>
        <x-panel.field :label="__('Country at sign-up')" for="country_optional" :hint="__('Country at sign-up hint')" :error="$errors->first('country_optional')">
            <select id="country_optional" name="country_optional" class="pnl-input">
                <option value="0" @selected(! $optional)>{{ __('Required') }}</option>
                <option value="1" @selected($optional)>{{ __('Optional') }}</option>
            </select>
        </x-panel.field>
    </x-panel.form-section>
    <x-panel.save-bar attached :more="false" />
</form>
