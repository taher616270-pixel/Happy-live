{{-- Settings > Games studio: the second games studio. Its title is its number, given when it is first switched
     on. The switch saves the form when it changes, and the keys are never printed. --}}
@php
    $studio = \Modules\GamesUtd\Support\Studios\StudioRegistry::get(\Modules\GamesUtd\Support\Wave\WaveSettings::CODE);
    $status = \Modules\GamesUtd\Support\Wave\WaveSettings::status();
    $title = \Modules\GamesUtd\Support\Studios\StudioRegistry::title(\Modules\GamesUtd\Support\Wave\WaveSettings::CODE);
    $open = \Modules\GamesUtd\Support\Studios\StudioNumbers::enabled(\Modules\GamesUtd\Support\Wave\WaveSettings::CODE);
    $limits = [
        'max_single_win' => __('Largest single win'),
        'max_net_win_per_day' => __('Largest net win in a day'),
        'rate_per_minute' => __('Calls a player may make in a minute'),
        'win_without_bet_minutes' => __('Minutes a win may follow a bet'),
        'studio_hold_hour' => __('Studio total, last hour: hold wins above'),
        'studio_block_hour' => __('Studio total, last hour: hold every win above'),
        'studio_hold_day' => __('Studio total, today: hold wins above'),
        'studio_block_day' => __('Studio total, today: hold every win above'),
    ];
    $source = $status['source'];
@endphp
<x-panel.page-head :title="$title" :description="__('Configure game providers and gaming settings')" />

@if ($open && ! \Modules\GamesUtd\Support\Wave\WaveSourceGuard::isSet())
    <x-panel.alert tone="warning">{{ __('The studio is switched on but its games are stopped: no check of its calls is set below.') }}</x-panel.alert>
@endif

<form action="{{ url('admin/game-studio-setting') }}" method="POST">
    @csrf
    <input type="hidden" name="redirect_to" value="{{ request()->fullUrl() }}">
    <x-panel.card :title="$title" :subtitle="__('Game provider')" icon="fas fa-dice">
        <x-slot:actions>
            <input type="hidden" name="active" value="0">
            <label class="pnl-switch"><input type="checkbox" name="active" value="1" data-autosubmit @checked($open)><i aria-hidden="true"></i></label>
        </x-slot:actions>

        @if ($status['internal_test'])
            <input type="hidden" name="env" value="test">
            <small class="pnl-hint">{{ __('This server plays the test environment only; the production key is not accepted here.') }}</small>
        @else
            <x-panel.field :label="__('Environment')" for="studio_env">
                <select id="studio_env" name="env" class="pnl-input">
                    <option value="test" @selected($status['env'] === 'test')>{{ __('Test') }}</option>
                    <option value="prod" @selected($status['env'] === 'prod')>{{ __('Production') }}</option>
                </select>
            </x-panel.field>
        @endif

        <x-panel.field :label="__('Test app key')" for="test_app_key" :hint="__('The key of the test environment, from the studio. Leave empty to keep the saved one.')">
            <x-panel.secret-input name="test_app_key" col="" :saved="$status['test_key_saved']" />
        </x-panel.field>
        @unless ($status['internal_test'])
            <x-panel.field :label="__('Production app key')" for="prod_app_key" :hint="__('The key of the production environment, from the studio. It must differ from the test key. Leave empty to keep the saved one.')">
                <x-panel.secret-input name="prod_app_key" col="" :saved="$status['prod_key_saved']" />
            </x-panel.field>
        @endunless

        @if (! $status['internal_test'] && ! $open)
            <x-panel.field :label="__('Confirm the environment')" for="confirm_env" :hint="__('This server plays the :env environment. Confirm it before opening the studio.', ['env' => $status['env']])">
                <input type="checkbox" id="confirm_env" name="confirm_env" value="{{ $status['env'] }}">
            </x-panel.field>
        @endif

        <x-panel.copy-field :label="__('Give THIS to the studio')" id="studio_base_url" :value="rtrim(url('/'), '/')"
            :hint="__('Paste this one line as the base address of this server. Nothing else from this page goes there.')" />
    </x-panel.card>
    <x-panel.form-section :title="__('Protection limits')" icon="fas fa-shield-halved" :description="__('The most a player can win through this studio. A win above a limit is held for the admin, not paid. Empty keeps the saved limit.')">
        @foreach ($limits as $name => $label)
            <x-panel.field :label="$label" :for="'cap_' . $name" :hint="__('Now') . ': ' . number_format($status['caps'][$name]) . ' · ' . __('Default') . ': ' . number_format(\Modules\GamesUtd\Support\Wave\WaveSettings::DEFAULT_CAPS[$name])">
                <input type="number" min="1" step="1" id="cap_{{ $name }}" name="caps[{{ $name }}]" class="pnl-input" dir="ltr" value="">
            </x-panel.field>
        @endforeach
    </x-panel.form-section>
    <x-panel.form-section :title="__('Where the calls may come from')" icon="fas fa-network-wired" :description="__('The studio opens only with one of these checks: its addresses, or a signature of its calls. Ask the studio for them. Without one, every call is refused.')">
        <input type="hidden" name="enforce_source" value="0">
        <x-panel.field :label="__('Accept calls only from the saved addresses')" for="enforce_source">
            <label class="pnl-switch"><input type="checkbox" id="enforce_source" name="enforce_source" value="1" @checked($source['enforce'])><i aria-hidden="true"></i></label>
        </x-panel.field>
        <x-panel.field :label="__('Allowed addresses')" for="allowed_ips" :hint="__('One address or range (for example 203.0.113.0/24) on each line: the servers of the studio only, not your own address and not a proxy of this server.')">
            <textarea id="allowed_ips" name="allowed_ips" rows="4" class="pnl-input" dir="ltr">{{ implode(PHP_EOL, $source['allowed_ips']) }}</textarea>
        </x-panel.field>
        <x-panel.field :label="__('Header of the body signature')" for="body_header" :hint="__('Only when the studio signs its calls: the name of the header the signature comes in. Leave empty if it does not sign.')">
            <input type="text" id="body_header" name="body_header" class="pnl-input" dir="ltr" maxlength="64" value="{{ $source['body_header'] }}">
        </x-panel.field>
        <x-panel.field :label="__('Signing secret')" for="body_secret" :hint="__('Saved, it makes every call carry the signature. Empty keeps the saved one.')">
            <x-panel.secret-input name="body_secret" col="" :saved="$source['body_signed']" />
        </x-panel.field>
        @if ($source['body_signed'])
            <input type="hidden" name="body_secret_clear" value="0">
            <label><input type="checkbox" name="body_secret_clear" value="1"> {{ __('Remove the saved signing secret') }}</label>
        @endif
    </x-panel.form-section>
    <x-panel.save-bar attached :more="false" />
</form>
