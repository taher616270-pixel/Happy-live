{{-- The chat works only over Pusher: without its keys every chat call stops. Shown at the top of every chat page and in the dashboard section. --}}
@unless (\App\Services\RealtimeGate::configured())
    <x-panel.alert tone="warning">
        <b>{{ __('The chat feature needs Pusher') }}</b>
        {{ __('Add the Pusher Channels keys, then the chat starts working in the app. Until then the chat stays unavailable.') }}
        <x-panel.button size="sm" variant="secondary" icon="fa fa-cog" :href="admin_url('third-party-settings') . '?svc=tpPusher'">{{ __('Open the Pusher settings') }}</x-panel.button>
    </x-panel.alert>
@endunless
