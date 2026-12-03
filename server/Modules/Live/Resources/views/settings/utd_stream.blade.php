{{-- Settings > Third Party > the broadcast's engine (UTD Stream). The panel kit only. The Base URL is shown with the address the server uses (the saved one, or the default), and the Webhook URL is the kit's copy field: the admin copies it into the UTD Stream console. The labels App ID, Server Secret, App Key, Callback Secret,
     Base URL and Webhook URL are deliberately not translated: they are the names UTD Stream prints beside these values in its own console,
     and whoever fills this form copies field by field. The hints stay translated. A stored secret is never sent back: a blank box keeps it. --}}
@php
    $saved = fn (string $key) => \Modules\Live\Services\LiveStreamSettings::get($key) ? __('Saved - leave blank to keep') : '';
@endphp
<form method="POST" action="{{ route('admin.live-engine-settings.save') }}" class="pnl-form">
    @csrf
    <x-panel.form-section :title="__('UTD Stream')" icon="fa fa-video" :description="__('Real-time audio/video engine — credentials, settings & webhooks')">
        <x-panel.field label="App ID" for="live_app_id">
            <input type="text" id="live_app_id" name="app_id" class="pnl-input" autocomplete="off" value="{{ \Modules\Live\Services\LiveStreamSettings::get('app_id') }}">
        </x-panel.field>
        <x-panel.field label="Server Secret" for="live_server_secret">
            <input type="password" id="live_server_secret" name="server_secret" class="pnl-input" autocomplete="new-password" placeholder="{{ $saved('server_secret') }}">
        </x-panel.field>
        <x-panel.field label="App Key" for="live_app_key">
            <input type="password" id="live_app_key" name="app_key" class="pnl-input" autocomplete="new-password" placeholder="{{ $saved('app_key') }}">
        </x-panel.field>
        <x-panel.field label="Callback Secret" for="live_callback_secret" :hint="__('Used to verify webhook signatures')">
            <input type="password" id="live_callback_secret" name="callback_secret" class="pnl-input" autocomplete="new-password" placeholder="{{ $saved('callback_secret') }}">
        </x-panel.field>
        <x-panel.field label="Base URL" for="live_base_url" :hint="__('The address of the UTD Stream API, filled in for you. Change it only if UTD Stream gives you another.')" span>
            <input type="text" id="live_base_url" name="base_url" class="pnl-input" dir="ltr" value="{{ \Modules\Live\Services\LiveStreamSettings::get('base_url') ?: config('live.stream.base_url') }}">
        </x-panel.field>
        <x-panel.copy-field label="Webhook URL" id="live_webhook_url" :value="url('/api/live-utd-stream-webhook')" :hint="__('Copy this URL and put it in the UTD Stream console to receive the events')" span />
        <input type="hidden" name="identity_attributes_send" value="0">
        <x-panel.switch-item id="live_identity_attributes_send" name="identity_attributes_send" :label="__('Send the identity of each user to the broadcast')" :checked="\Modules\Live\Services\LiveStreamSettings::identitySendEnabled()"
            :description="__('When on, the levels, badges and frame of a user are written into the broadcast token and pushed when they change. It works only while the general switch under App Versions is on too. Off by default.')" />
    </x-panel.form-section>
    <x-panel.form-section :title="__('Live page')" icon="fa fa-list" :description="__('What the broadcast page lists')">
        <input type="hidden" name="show_voice_rooms" value="0">
        <x-panel.switch-item id="live_show_voice_rooms" name="show_voice_rooms" :label="__('Show the live voice rooms on the broadcast page')" :checked="\Modules\Live\Services\LiveStreamSettings::showVoiceRooms()"
            :description="__('When on, the broadcast page lists the voice rooms that are on now beside the streams, each on a card like a stream card, and a tap opens the room. The voice rooms page is not changed. Off by default.')" />
    </x-panel.form-section>
    <x-panel.save-bar :more="false" />
</form>
