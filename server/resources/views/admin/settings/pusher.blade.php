{{-- Third Party Settings > Pusher (kit, one card closed by its save bar): the keys of the hosted realtime service the app connects to.
     App ID, key and cluster are plain identifiers; the secret is never echoed back into the page - an empty box means "unchanged". The app is given
     the key and the cluster only (/config/settings), never the secret or the app ID. --}}
@php
    $secretSaved = (string) \App\Helpers\Common::getSettingValue('pusher_secret') !== '';
    $encryptionKeySaved = (string) \App\Helpers\Common::getSettingValue('pusher_encryption_master_key') !== '';
    $waiting ??= \App\Support\ExternalServices::waiting('pusher');
@endphp
<div id="tpPusher">
    @if ($waiting !== [])
        <x-panel.alert tone="warning">{{ __('These features need Pusher, and its keys are not complete yet: :features.', ['features' => implode(', ', $waiting)]) }}</x-panel.alert>
    @endif
    <x-panel.card :title="__('Set up Pusher')" :subtitle="__('Do these steps once; the app and the realtime features need them.')" icon="fa fa-list-ol">
        <x-slot:actions>
            <x-panel.button href="https://dashboard.pusher.com" target="_blank" rel="noopener" icon="fa fa-external-link" size="sm">{{ __('Open Pusher') }}</x-panel.button>
        </x-slot:actions>
        <x-panel.steps stacked :current="0" :label="__('Set up Pusher')" :steps="[
            [__('Create a Pusher account and an app'), __('Sign up at pusher.com, create an app of type Channels and choose the cluster closest to your users.')],
            [__('Copy the app keys'), __('From App Keys at Pusher copy App ID, Key, Secret and Cluster into the boxes below, then save.')],
            [__('Set the App Settings'), __('In App Settings at Pusher set each option as the table below says.')],
            [__('Test the connection'), __('Under the boxes, press Test connection: it tells you whether Pusher accepts the keys.')],
        ]" />
    </x-panel.card>
    <x-panel.table :title="__('App Settings at Pusher')" density="compact">
        <table class="pnl-table">
            <thead><tr>
                <th scope="col">{{ __('Setting at Pusher') }}</th>
                <th scope="col">{{ __('Set it to') }}</th>
                <th scope="col">{{ __('Why') }}</th>
            </tr></thead>
            <tbody>
                @foreach (\App\Support\PusherSetup::requirements() as $row)
                    <tr>
                        <td data-label="{{ __('Setting at Pusher') }}"><b dir="ltr">{{ $row['setting'] }}</b></td>
                        <td data-label="{{ __('Set it to') }}"><x-panel.badge :tone="$row['enable'] ? 'success' : 'neutral'">{{ $row['enable'] ? __('Turn on') : __('Leave off') }}</x-panel.badge></td>
                        <td data-label="{{ __('Why') }}">{{ __($row['why']) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </x-panel.table>
    <form action="{{ route('admin.update-third-party-settings') }}" method="POST">
        @csrf
        <input type="hidden" name="redirect_to" value="{{ admin_url('third-party-settings') . '?svc=tpPusher' }}">
        <x-panel.form-section :title="__('Pusher')" icon="fa fa-bolt" :description="__('The hosted realtime service the app listens on for account events and the public ticker. Copy the values from your Pusher Channels app (App Keys).')">
            <x-panel.field :label="__('App ID')" for="pusher_app_id">
                <input type="text" id="pusher_app_id" name="pusher_app_id" value="{{ $settings['pusher_app_id'] ?? '' }}" class="pnl-input" dir="ltr" autocomplete="off">
            </x-panel.field>
            <x-panel.field :label="__('Key')" for="pusher_key">
                <input type="text" id="pusher_key" name="pusher_key" value="{{ $settings['pusher_key'] ?? '' }}" class="pnl-input" dir="ltr" autocomplete="off">
            </x-panel.field>
            <x-panel.secret-input name="pusher_secret" :label="__('Secret')" :saved="$secretSaved" :hint="__('Never shown again once saved. Leave empty to keep the saved one.')" />
            <x-panel.field :label="__('Cluster')" for="pusher_cluster" :hint="__('For example eu or mt1.')">
                <input type="text" id="pusher_cluster" name="pusher_cluster" value="{{ $settings['pusher_cluster'] ?? '' }}" class="pnl-input" dir="ltr" autocomplete="off">
            </x-panel.field>
            <x-panel.secret-input name="pusher_encryption_master_key" :label="__('Encryption master key')" :saved="$encryptionKeySaved" span :hint="__('You make this value yourself, Pusher does not give it: base64 of 32 random bytes that encrypts the private channels end to end. Press Generate, then save. Never shown again once saved. Leave empty to keep the saved one.')">
                <x-slot:actions>
                    <x-panel.button icon="fa fa-key" data-generate-key="32" data-into="pusher_encryption_master_key" :data-warn="$encryptionKeySaved ? __('A key is already saved. A new one makes the encrypted messages still on their way unreadable. Generate a new key anyway?') : null" :data-done="__('A new key is in the box. Save to use it.')">{{ __('Generate') }}</x-panel.button>
                </x-slot:actions>
            </x-panel.secret-input>
        </x-panel.form-section>
        <x-panel.save-bar attached :more="false" />
    </form>
    <form action="{{ admin_url('pusher-settings/test') }}" method="POST">
        @csrf
        <x-panel.form-section :title="__('Pusher connection')" icon="fa fa-plug" :description="__('Asks Pusher, with the saved keys, whether they work. It sends no message.')" :columns="1">
            <div class="pnl-actions"><x-panel.button type="submit" icon="fa fa-plug" data-busy>{{ __('Test connection') }}</x-panel.button></div>
        </x-panel.form-section>
    </form>
</div>
