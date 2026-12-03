{{-- The tab of a social sign-in add-on (Facebook, TikTok, X, Snapchat) in the Third Party settings page (kit). The add-on's own view includes this with:
     slot (the tab id), title, icon, type (the login type), idKey/idLabel, secretKey/secretLabel. The steps, the console link, the Redirect URI to copy and the test are
     the method's HasSetupGuide, drawn above by advanced_login::settings.method_guide.
     The redirect URI is the relay of THIS server, the one the person must register at the platform. The secret is never echoed: an empty box keeps the saved one. --}}
@php
    $provider = app(\App\Support\Auth\AuthMethodRegistry::class)->registered();
    $method = collect($provider)->first(fn ($m) => $m->type() === $type);
    $idValue = \App\Helpers\Common::getSettingValue($idKey) ?: '';
    $secretSet = ! empty(\App\Helpers\Common::getSettingValue($secretKey));
@endphp
<form action="{{ route('admin.update-third-party-settings') }}" method="POST">
    @csrf
    <input type="hidden" name="redirect_to" value="{{ admin_url('third-party-settings') . '?svc=tp-' . $slot }}">
    <x-panel.form-section :title="$title" :icon="$icon" :description="__('Sign in with this account. The server exchanges the one-time code with the secret below and trusts only what the platform answers.')">
        <x-panel.field :label="$idLabel" :for="$idKey" :hint="__('Public identifier of your app at the platform. Copy it from the platform page, do not retype it.')">
            <input type="text" id="{{ $idKey }}" name="{{ $idKey }}" class="pnl-input" dir="ltr" autocomplete="off" value="{{ $idValue }}">
        </x-panel.field>
        <x-panel.field :label="$secretLabel . ($secretSet ? ' (' . __('Configured') . ')' : '')" :for="$secretKey" :hint="__('Stored in the database and never shown again. Leave blank to keep the current value.')">
            <input type="password" id="{{ $secretKey }}" name="{{ $secretKey }}" autocomplete="new-password" class="pnl-input" dir="ltr" placeholder="••••••••••••••••" value="">
        </x-panel.field>
        @unless ($method?->provider()->configured())
            <x-panel.alert tone="warning" class="span-2">{{ __('Not configured yet: the sign-in button stays hidden until both values are saved.') }}</x-panel.alert>
        @endunless
    </x-panel.form-section>
    <x-panel.save-bar attached :more="false" />
</form>
