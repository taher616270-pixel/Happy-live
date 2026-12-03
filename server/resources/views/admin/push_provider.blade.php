{{-- Settings > Third Party > Notification Settings (kit, item 4): one form card - the company the app sends push notifications
     through (Firebase only for now; another one appears when its add-on is installed) and Firebase's credentials - closed by its save bar,
     then the test. The service account is a secret: a password box that is never filled (empty keeps the stored one); only its project and
     client email are shown. A provider other than Firebase brings its own settings view, drawn under the card. --}}
@php
    $pushProviders = app(\App\Services\Notifications\PushProviders::class);
    $selectedPush = $pushProviders->selectedKey();
    $isFirebase = $selectedPush === \App\Services\Notifications\FirebasePushProvider::KEY;
@endphp
<form method="POST" action="{{ admin_url('notification-settings/save') }}" autocomplete="off">
    @csrf
    <x-panel.form-section :title="__('Notification Settings')" icon="fa fa-bell" :description="__('The company the app sends push notifications through, and its credentials.')">
        <x-panel.field :label="__('Notification provider')" for="push_provider" :hint="__('Firebase for now; another company appears here when its add-on is installed.')">
            <div class="pnl-selectwrap"><select name="push_provider" id="push_provider" class="pnl-select">
                @foreach ($pushProviders->all() as $provider)
                    <option value="{{ $provider->key() }}" @selected($provider->key() === $selectedPush)>{{ $provider->label() }}@unless ($provider->configured()) - {{ __('not configured') }}@endunless</option>
                @endforeach
            </select></div>
        </x-panel.field>
        @if ($isFirebase)
            @include('admin.notification_settings')
        @endif
    </x-panel.form-section>
    <x-panel.save-bar attached :more="false" />
</form>
@if (! $isFirebase && ($settingsView = $pushProviders->active()->settingsView()))
    @include($settingsView)
@endif
@if ($isFirebase)
    <form method="POST" action="{{ admin_url('notification-settings/test') }}">
        @csrf
        <x-panel.form-section :title="__('Test notification')" icon="fa fa-paper-plane" :description="__('Sends a real notification to the phone of one user. Leave the number empty to use the phone that was seen last.')">
            <x-panel.field :label="__('User ID')" for="push-test-target" span>
                <input type="text" id="push-test-target" name="target" class="pnl-input" dir="ltr" maxlength="40" inputmode="numeric" autocomplete="off">
            </x-panel.field>
            <div class="pnl-actions span-2"><button type="submit" class="pnl-btn pnl-btn--secondary"><i class="fa fa-paper-plane" aria-hidden="true"></i><span>{{ __('Send test notification') }}</span></button></div>
        </x-panel.form-section>
    </form>
@endif
