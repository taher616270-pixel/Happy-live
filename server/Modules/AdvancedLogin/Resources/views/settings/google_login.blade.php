{{-- The google_login tab of the Third Party settings page (kit). Drawn through the 'settings.third_party' slot (key google_login, kit => true).
     The guide (steps, values to copy, test of the connection) is the shared advanced_login::settings.method_guide; the key below is a plain
     identifier stored in the SETTINGS table (google_client_id) and read DB-first when a sign-in token's audience is checked. --}}
@php
    $google_client_id = App\Helpers\Common::getSettingValue('google_client_id') ?: '';
    $google_login_enabled = \Modules\AdvancedLogin\Services\GoogleLoginMethod::enabled();
    $guide = app(\Modules\AdvancedLogin\Services\GoogleLoginMethod::class)->setupGuide();
@endphp
<div id="tp-google_login">
    @include('advanced_login::settings.method_guide', ['guide' => $guide, 'type' => 'google'])
    <form action="{{ route('admin.update-third-party-settings') }}" method="POST">
        @csrf
        <input type="hidden" name="redirect_to" value="{{ admin_url('third-party-settings') . '?svc=tp-google_login' }}">
        <x-panel.form-section :title="__('Google Login')" icon="fab fa-google" :description="__('Login with Google — the backend verifies Google tokens against this OAuth client id.')">
            <x-panel.field :label="__('Show Google sign-in')" for="google_login_enabled" span :hint="__('When No, the Google button leaves the sign-in screens and the server refuses Google sign-in. The other sign-in methods are not touched.')">
                <div class="pnl-selectwrap"><select id="google_login_enabled" name="google_login_enabled" class="pnl-select">
                    <option value="1" @selected($google_login_enabled)>{{ __('Yes') }}</option>
                    <option value="0" @selected(! $google_login_enabled)>{{ __('No') }}</option>
                </select></div>
            </x-panel.field>
            <x-panel.field :label="__('Google OAuth Client ID')" for="google_client_id" span :hint="__('The WEB OAuth client id from Google Cloud Console → APIs & Services → Credentials (the same client_type 3 entry inside google-services.json). The backend checks that Google sign-in tokens were issued for this id. Leave blank to use the server .env value.')">
                <input type="text" id="google_client_id" name="google_client_id" class="pnl-input" dir="ltr" value="{{ $google_client_id }}" placeholder="000000000000-xxxxxxxxxxxxxxxx.apps.googleusercontent.com">
            </x-panel.field>
        </x-panel.form-section>
        <x-panel.save-bar attached :more="false" />
    </form>
</div>
