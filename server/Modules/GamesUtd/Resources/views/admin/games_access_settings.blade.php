{{-- Games > Game Visibility Conditions: one row per condition an installed feature registered. --}}
<form action="{{ route('admin.games-access-settings.store') }}" method="POST">
    @csrf
    <x-panel.form-section :title="__('Game Visibility Conditions')" :description="__('The games are hidden by default. They appear for a user as soon as he meets any one of the conditions below, and they stay visible after that, even if the condition is gone (for example a VIP level that ended). A switch on each user page can always show or always hide them for that user.')" icon="fas fa-gamepad" :columns="1">
        @forelse ($conditions as $c)
            <div>
                <x-panel.switch-item :id="'unlock_' . $c['key']" :name="'enabled[' . $c['key'] . ']'" :label="__($c['label'])" :description="$c['hint'] !== '' ? __($c['hint']) : null" :checked="$c['enabled']" />
                @if ($c['threshold'] !== null)
                    <x-panel.field :label="__($c['threshold']['label'])" :for="'threshold_' . $c['key']" :hint="$c['threshold']['hint'] !== '' ? __($c['threshold']['hint']) : null">
                        <input type="text" inputmode="numeric" pattern="[0-9]*" data-min="{{ $c['threshold']['min'] }}" id="threshold_{{ $c['key'] }}" name="threshold[{{ $c['key'] }}]" class="pnl-input" dir="ltr" value="{{ $c['value'] }}">
                    </x-panel.field>
                @endif
            </div>
        @empty
            <x-panel.empty :title="__('No unlock condition is registered')">{{ __('A feature that gives a user the games registers its condition here when it is installed. Until one is installed, only the per-user switch opens the games.') }}</x-panel.empty>
        @endforelse
    </x-panel.form-section>
    <x-panel.save-bar attached :more="false" />
</form>
