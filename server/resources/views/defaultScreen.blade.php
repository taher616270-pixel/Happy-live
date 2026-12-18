{{-- Settings > Default App Screen (kit, a settings page: one centered column, one card closed by its save bar): the screen the app opens on, one of the
     home pages the installed features register (App\Support\HomeScreens); a base without any shows the kit empty state in a normal card. --}}
<div class="pnl-settings">
    @if ($screenOptions === [])
        <x-panel.card>
            <x-panel.empty :title="__('No first screen to choose yet')" icon="fa fa-mobile">{{ __('No installed feature offers a first screen for the app yet.') }}</x-panel.empty>
        </x-panel.card>
    @else
        <form method="POST" action="{{ $saveUrl }}">
            @csrf
            <x-panel.form-section :title="__('Default App Screen Settings')" icon="fa fa-mobile" :columns="1">
                <x-panel.field :label="__('Default App Screen')" for="screen">
                    <div class="pnl-selectwrap"><select name="screen" id="screen" class="pnl-select">
                        @foreach ($screenOptions as $value => $label)
                            <option value="{{ $value }}" @selected($screen == $value)>{{ $label }}</option>
                        @endforeach
                    </select></div>
                </x-panel.field>
            </x-panel.form-section>
            <x-panel.save-bar attached :more="false" />
        </form>
    @endif
</div>
