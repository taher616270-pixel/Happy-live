{{-- Settings > Default Screen Settings (kit, a settings page: one centered column, one card closed by its save bar): the screen the app opens on
     and, when it is Home, the Home section first. The options are the tabs the installed features declare (PanelSlots 'default_screen.option');
     a base without any shows the kit empty state at the top of the content, in a normal card. --}}
<div class="pnl-settings">
    @if ($screenOptions === [])
        <x-panel.card>
            <x-panel.empty :title="__('No first screen to choose yet')" icon="fa fa-mobile">{{ __('No installed feature offers a first screen for the app yet.') }}</x-panel.empty>
        </x-panel.card>
    @else
        <form method="POST" action="{{ $saveUrl }}" data-default-screen>
            @csrf
            <x-panel.form-section :title="__('Default App Screen Settings')" icon="fa fa-mobile" :columns="1">
                <x-panel.field :label="__('Default App Screen')" for="screen">
                    <div class="pnl-selectwrap"><select name="screen" id="screen" class="pnl-select">
                        @unless (array_key_exists($screen, $screenOptions))
                            <option value="" selected>{{ __('Select Default App Screen') }}</option>
                        @endunless
                        @foreach ($screenOptions as $value => $label)
                            <option value="{{ $value }}" @selected($screen == $value)>{{ $label }}</option>
                        @endforeach
                    </select></div>
                </x-panel.field>
                <x-panel.field :label="__('Default Home Section')" for="home_section" data-home-section :hidden="$screen !== 'home'">
                    <div class="pnl-selectwrap"><select name="home_section" id="home_section" class="pnl-select">
                        @foreach ($sectionOptions as $value => $label)
                            <option value="{{ $value }}" @selected($homeSection == $value)>{{ $label }}</option>
                        @endforeach
                    </select></div>
                </x-panel.field>
            </x-panel.form-section>
            <x-panel.save-bar attached :more="false" />
        </form>
        <script>
            (function () {
                // the Home section is asked only when the first screen is Home
                var form = document.querySelector('[data-default-screen]');
                if (!form || form.hasAttribute('data-ready')) return;
                form.setAttribute('data-ready', '');
                var screen = form.querySelector('#screen'), section = form.querySelector('[data-home-section]');
                screen.addEventListener('change', function () { section.hidden = screen.value !== 'home'; });
            })();
        </script>
    @endif
</div>
