{{-- Settings > Games: the card of the first games studio, with its own app_key. The switch saves the form when it
     changes. --}}
<x-panel.page-head :title="__('Games')" :description="__('Configure game providers and gaming settings')" />

<form action="{{ url('admin/game-provider-setting') }}" method="POST">
    @csrf
    <input type="hidden" name="redirect_to" value="{{ request()->fullUrl() }}">
    <input type="hidden" name="provider_code" value="utd">
    <input type="hidden" name="provider_name" value="UTD Game">
    <x-panel.card :title="\Modules\GamesUtd\Support\Studios\StudioRegistry::title('utd')" :subtitle="__('Game provider')" icon="fas fa-dice">
        <x-slot:actions>
            <input type="hidden" name="active" value="0">
            <label class="pnl-switch"><input type="checkbox" id="utdRadio" name="active" value="1" data-autosubmit @checked($utdSettings['is_active'] ?? false)><i aria-hidden="true"></i></label>
        </x-slot:actions>

        <x-panel.field :label="__('app key (signature secret)')" for="app_key" :hint="__('The APP_KEY from UTD (Callback test step). Used for md5(orderedValues + APP_KEY) callback signatures.')">
            <x-panel.secret-input name="app_key" col="" :saved="($utdSettings['app_key_saved'] ?? false)" />
        </x-panel.field>

        {{-- The one value handed to the provider. It is the BASE address only: a full endpoint pasted into the
             provider's form gives a doubled path. --}}
        <x-panel.copy-field :label="__('Give THIS to UTD')" id="utd_base_url" :value="rtrim(url('/'), '/')"
            :hint="__('Paste this one line into the Callback base URL field on the UTD project wizard. Nothing else from this page goes there.')" />

        <x-panel.field :label="__('Addresses of the studio')" for="studio_addresses" :hint="__('Optional. One address or range (for example 203.0.113.0/24) on each line. With a list, the admins get an alert when a signed call comes from another address. No call is refused and no win is stopped. Empty means no check.')">
            <textarea id="studio_addresses" name="studio_addresses" rows="4" class="pnl-input" dir="ltr">{{ old('studio_addresses', implode(PHP_EOL, \Modules\GamesUtd\Support\ProviderWatch::addresses())) }}</textarea>
        </x-panel.field>
    </x-panel.card>
    <x-panel.save-bar attached :more="false" />
</form>
